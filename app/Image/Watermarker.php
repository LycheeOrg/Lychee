<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Image;

use App\Assets\WatermarkGroupedWithRandomSuffixNamingStrategy;
use App\Contracts\Image\ImageHandlerInterface;
use App\DTO\CreateSizeVariantFlags;
use App\DTO\ImageDimension;
use App\Enum\SizeVariantType;
use App\Enum\WatermarkTone;
use App\Exceptions\Internal\LycheeLogicException;
use App\Exceptions\MediaFileOperationException;
use App\Image\Files\FlysystemFile;
use App\Image\Handlers\ImagickHandler;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use App\Services\SiteImages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Watermarker
{
	private string $watermark_photo_id = '';
	/** Feature 146 (FR-146-06): the light watermark and the setting value it was found for. */
	private ?FlysystemFile $watermark_file = null;
	private string $watermark_file_value = '';
	/** Feature 146 (FR-146-06): the dark watermark and the setting value it was found for. */
	private ?FlysystemFile $watermark_dark_file = null;
	private string $watermark_dark_file_value = '';
	/** Feature 140 (FR-140-11): photo id and version of the kept measurement. */
	private ?string $luma_key = null;
	/** Feature 140 (FR-140-11): the kept measurement; null when it failed. */
	private ?float $luma = null;
	private readonly WatermarkGroupedWithRandomSuffixNamingStrategy $naming_strategy;
	private readonly ConfigManager $config_manager;
	private readonly SiteImages $site_images;

	/**
	 * Create a watermarker.
	 */
	public function __construct()
	{
		$this->naming_strategy = new WatermarkGroupedWithRandomSuffixNamingStrategy();
		$this->config_manager = resolve(ConfigManager::class);
		$this->site_images = resolve(SiteImages::class);

		try {
			if (!$this->is_watermark_enabled()) {
				return;
			}

			if (!$this->check_watermark_image()) {
				return;
			}
		} catch (\Throwable $t) {
			Log::error('Failed to initialize Watermarker', [$t]);
		}
	}

	/**
	 * Check if the watermarker module is enabled and technically usable (config toggle
	 * and Imagick both on), regardless of whether a watermark photo has been picked yet.
	 */
	public function is_module_enabled(): bool
	{
		return $this->config_manager->getValueAsBool('watermark_enabled') &&
			$this->config_manager->getValueAsBool('imagick') &&
			extension_loaded('imagick');
	}

	/**
	 * Feature 140 (FR-140-09): the light/dark choice is active: the module is
	 * enabled, auto colour is on and a dark watermark id is set. Config reads
	 * only, no query.
	 */
	public function is_tone_choice_enabled(): bool
	{
		return $this->is_module_enabled() &&
			$this->config_manager->getValueAsBool('watermark_auto_color') &&
			$this->config_manager->getValueAsString('watermark_photo_id_dark') !== '';
	}

	/**
	 * Feature 140 (FR-140-12, S-140-31, S-140-32): another size variant, of
	 * any version, uses the same file (as photos of older Lychee versions
	 * can), so the copy derived from it would be shared too.
	 */
	public static function shares_short_path(SizeVariant $size_variant): bool
	{
		return SizeVariant::allVersions()
			->where('short_path', '=', $size_variant->short_path)
			->where('storage_disk', '=', $size_variant->storage_disk)
			->where('id', '!=', $size_variant->id)
			->exists();
	}

	/**
	 * Check if configuration is set to allow watermark.
	 */
	private function is_watermark_enabled(): bool
	{
		if (!$this->is_module_enabled()) {
			// If watermarking is not enabled or Imagick is not available, we cannot watermark
			// Exit now.
			return false;
		}

		$this->watermark_photo_id = $this->config_manager->getValueAsString('watermark_photo_id');
		if ($this->watermark_photo_id === '') {
			// Watermark photo ID is not set, we cannot watermark
			Log::error('Watermark is enabled but photo id is not set.');

			return false;
		}

		return true;
	}

	/**
	 * Check and load the watermark image.
	 *
	 * @return bool true if watermark image is loaded, false if it is not usable
	 */
	private function check_watermark_image(): bool
	{
		if ($this->watermark_file !== null && $this->watermark_file_value === $this->watermark_photo_id) {
			return true;
		}

		// If the id is different or the image is null, we fetch the image.
		$this->watermark_file = $this->find_watermark_file($this->watermark_photo_id);
		$this->watermark_file_value = $this->watermark_photo_id;

		if ($this->watermark_file === null) {
			// If no watermark is found, we cannot watermark
			Log::error('Watermark original size_variant not found for id:' . $this->watermark_photo_id);

			return false;
		}

		return true;
	}

	/**
	 * Feature 146 (FR-146-06): the file of a site image marker when it exists, else the original of the photo.
	 */
	private function find_watermark_file(string $value): ?FlysystemFile
	{
		if (str_starts_with($value, SiteImages::MARKER_PREFIX)) {
			$file = $this->site_images->file($value);

			return $file?->exists() === true ? $file : null;
		}

		return SizeVariant::query()
			->where('photo_id', '=', $value)
			->where('type', '=', SizeVariantType::ORIGINAL->value)
			// A watermark photo waiting in the trash counts as missing (Feature 119, FR-119-03).
			->whereHas('photo')
			->first()
			?->getFile();
	}

	/**
	 * Check if we can watermark images.
	 *
	 * @return bool true if watermarking is possible
	 */
	public function can_watermark(): bool
	{
		return $this->is_watermark_enabled() && $this->check_watermark_image();
	}

	/**
	 * Return the path to the watermarked image if enabled and available.
	 * Returns the appropriate path to the image, either watermarked or original,
	 * based on configuration settings and user authentication status.
	 *
	 * @param SizeVariant $size_variant The size variant to get the path for
	 *
	 * @return string The appropriate path to the image
	 *
	 * @throws LycheeLogicException If trying to get a watermark path for a placeholder
	 */
	public function get_path(SizeVariant $size_variant): string
	{
		// Guard against placeholders and RAW files which cannot be watermarked
		if ($size_variant->type === SizeVariantType::PLACEHOLDER) {
			throw new LycheeLogicException('Cannot get watermark path for placeholder.');
		}

		if ($size_variant->type === SizeVariantType::RAW) {
			throw new LycheeLogicException('Cannot get watermark path for raw file.');
		}

		// The live video is never watermarked (Feature 137, N3).
		if ($size_variant->type === SizeVariantType::LIVE) {
			return $size_variant->short_path;
		}

		// Early return conditions where we should use the original path
		if (!self::should_use_watermarked_path($size_variant)) {
			return $size_variant->short_path;
		}

		// Apply watermark for public users if enabled
		if ($this->config_manager->getValueAsBool('watermark_public') && Auth::guest()) {
			return $size_variant->short_path_watermarked;
		}

		// Apply watermark for authenticated users if enabled
		if ($this->config_manager->getValueAsBool('watermark_logged_in_users_enabled') && Auth::check()) {
			return $size_variant->short_path_watermarked;
		}

		// Fallback to original path if no condition matches
		return $size_variant->short_path;
	}

	/**
	 * Determines if a watermarked path should be used based on configuration
	 * and the properties of the size variant.
	 *
	 * @param SizeVariant $size_variant The size variant to check
	 *
	 * @return bool True if watermarked path could be used, false otherwise
	 */
	private function should_use_watermarked_path(SizeVariant $size_variant): bool
	{
		// Watermarking must be enabled globally
		if (!$this->config_manager->getValueAsBool('watermark_enabled')) {
			return false;
		}

		// Watermarked path must exist
		if ($size_variant->short_path_watermarked === null) {
			return false;
		}

		// Special case for original size variants
		return $size_variant->type !== SizeVariantType::ORIGINAL || $this->config_manager->getValueAsBool('watermark_original');
	}

	/**
	 * Stamps `$size_variant` and saves the path of its copy (Feature 140, FR-140-12 **Paths of `do()`**).
	 *
	 * @param SizeVariant $size_variant unencoded placeholder size variant
	 *
	 * @return bool true when the copy was written and the row saved
	 */
	public function do(SizeVariant $size_variant): bool
	{
		if (!$this->is_watermark_enabled()) {
			return false;
		}

		if (!$this->check_watermark_image()) {
			return false;
		}

		if (in_array($size_variant->type, [SizeVariantType::PLACEHOLDER, SizeVariantType::RAW, SizeVariantType::LIVE], true) ||
			($size_variant->type === SizeVariantType::ORIGINAL && !$this->config_manager->getValueAsBool('watermark_original'))) {
			return false;
		}

		try {
			$size_variant_handler = app(ImagickHandler::class);
			$size_variant_handler->load($size_variant->getFile());

			$watermark_handler = app(ImagickHandler::class);
			$watermark_handler->load($this->watermark_file);

			/** @var ImageDimension $sv_dimentions */
			$sv_dimentions = $size_variant_handler->getDimensions();

			$calculator = new CoordinateCalculator();
			// resize the watermark: the light one, or the dark one for a photo whose tone is dark (Feature 140)
			$scaled_dimentions = $calculator->apply_scaling($sv_dimentions);
			$tone = $this->tone($size_variant, $size_variant_handler, $watermark_handler, $calculator);
			$watermark_handler = $this->scaled_watermark($tone, $size_variant, $watermark_handler, $scaled_dimentions);
			$watermark_dimentions = $watermark_handler->getDimensions();

			$watermark_handler = $watermark_handler->cloneAndChangeOpacity($calculator->get_opacity());

			// calculate the position
			$position = $calculator->get_coordinates($sv_dimentions, $watermark_dimentions);

			// apply shift
			$position = $calculator->apply_shift($sv_dimentions, $position);

			$size_variant_handler = $size_variant_handler->cloneAndCompose($watermark_handler, $position->width, $position->height);
			// A re-stamp never writes onto the file its row names, nor, while the choice is active, onto a copy another photo shares (FR-140-12).
			$this->naming_strategy->setFromSizeVariant($size_variant, $size_variant->short_path_watermarked !== null || (
				!$this->config_manager->getValueAsBool('watermark_random_path') && $this->is_tone_choice_enabled() && self::shares_short_path($size_variant)
			));

			$watermarked_file = $this->naming_strategy->createFile($size_variant->type, new CreateSizeVariantFlags(
				is_backup: false,
				is_watermark: true,
				disk: $size_variant->storage_disk,
			));
			$size_variant_handler->save($watermarked_file);

			$size_variant->short_path_watermarked = $watermarked_file->getRelativePath();
			$size_variant->save();

			return true;
		} catch (MediaFileOperationException $e) {
			// Log the error, skip to next size variant
			Log::error($e->getMessage(), [$e]);

			return false;
		} catch (\ErrorException $e) {
			throw new MediaFileOperationException('Failed to generate the watermarked image', $e);
		}
	}

	/**
	 * Feature 140 (FR-140-02 … FR-140-06, FR-140-11): the tone of the photo of
	 * `$size_variant`, the same for each of its sizes.
	 *
	 * Light unless auto colour is on and the dark watermark resolves; then the
	 * photo's field, and for an `auto` photo the brightness under the light
	 * watermark on the reference variant, the
	 * largest size this Watermarker stamps in the stamped variant's own
	 * version (a pending set too, Feature 134), decides. The measurement is
	 * kept for the photo version; the image already loaded is measured when
	 * the stamped variant is the reference.
	 */
	private function tone(SizeVariant $size_variant, ImagickHandler $variant_handler, ImagickHandler $light_handler, CoordinateCalculator $calculator): WatermarkTone
	{
		$auto_color = $this->config_manager->getValueAsBool('watermark_auto_color');
		$key = $size_variant->photo_id . ':' . $size_variant->version;

		$measure_luma = function () use ($size_variant, $variant_handler, $light_handler, $calculator, $key): ?float {
			if ($this->luma_key === $key) {
				return $this->luma;
			}

			$largest = $this->config_manager->getValueAsBool('watermark_original') ? SizeVariantType::ORIGINAL : SizeVariantType::MEDIUM2X;
			$reference = SizeVariant::allVersions()
				->where('photo_id', '=', $size_variant->photo_id)
				->where('version', '=', $size_variant->version)
				->whereBetween('type', [$largest->value, SizeVariantType::THUMB->value])
				->orderBy('type')
				->first();

			// A failed measurement is kept too.
			$this->luma_key = $key;
			$this->luma = null;
			if ($reference === null) {
				$this->warn_light($size_variant, 'reference variant missing');

				return null;
			}
			$this->luma = $this->luma_under_watermark($reference, $size_variant, $variant_handler, $light_handler, $calculator);

			return $this->luma;
		};

		$has_dark_watermark = $auto_color && $this->check_dark_watermark_image($size_variant);
		// The photo's own field (FR-140-09), read on every call once the dark watermark resolved; never through the relation.
		$photo_tone = $has_dark_watermark
			? WatermarkTone::tryFrom((string) DB::table('photos')->where('id', '=', $size_variant->photo_id)->value('watermark_tone')) ?? WatermarkTone::AUTO
			: WatermarkTone::AUTO;

		return WatermarkTone::choose(
			$photo_tone,
			$auto_color,
			$has_dark_watermark,
			$this->config_manager->getValueAsInt('watermark_dark_threshold'),
			$measure_luma,
		);
	}

	/**
	 * Feature 140 (FR-140-03): mean luma of `$reference` under the light
	 * watermark, scaled and placed as on that size; null when it cannot be measured.
	 */
	private function luma_under_watermark(SizeVariant $reference, SizeVariant $size_variant, ImagickHandler $variant_handler, ImagickHandler $light_handler, CoordinateCalculator $calculator): ?float
	{
		try {
			$reference_handler = $variant_handler;
			if ($reference->id !== $size_variant->id) {
				$reference_handler = app(ImagickHandler::class);
				$reference_handler->load($reference->getFile());
			}

			$dimensions = $reference_handler->getDimensions();
			$area = $light_handler->cloneAndScale($calculator->apply_scaling($dimensions))->getDimensions();
			$position = $calculator->apply_shift($dimensions, $calculator->get_coordinates($dimensions, $area));

			return $reference_handler->meanLuma($area, $position->width, $position->height);
		} catch (\Throwable) {
			$this->warn_light($size_variant, 'measurement failed');

			return null;
		}
	}

	/**
	 * Feature 140 (FR-140-02): the original of the dark watermark, looked up
	 * like the light one; false when its id is empty or resolves to nothing.
	 */
	private function check_dark_watermark_image(SizeVariant $size_variant): bool
	{
		$dark_photo_id = $this->config_manager->getValueAsString('watermark_photo_id_dark');
		if ($dark_photo_id === '') {
			return false;
		}

		if ($this->watermark_dark_file === null || $this->watermark_dark_file_value !== $dark_photo_id) {
			$this->watermark_dark_file = $this->find_watermark_file($dark_photo_id);
			$this->watermark_dark_file_value = $dark_photo_id;
		}

		if ($this->watermark_dark_file === null) {
			$this->warn_light($size_variant, 'dark photo not found');

			return false;
		}

		return true;
	}

	/**
	 * Feature 140 (FR-140-04, FR-140-05): the watermark of `$tone` scaled into
	 * `$box`; the light one when the dark image cannot be loaded or scaled.
	 */
	private function scaled_watermark(WatermarkTone $tone, SizeVariant $size_variant, ImagickHandler $light_handler, ImageDimension $box): ImageHandlerInterface
	{
		if ($tone === WatermarkTone::DARK) {
			try {
				$dark_handler = app(ImagickHandler::class);
				$dark_handler->load($this->watermark_dark_file);

				return $dark_handler->cloneAndScale($box);
			} catch (\Throwable) {
				$this->warn_light($size_variant, 'dark image unusable');
			}
		}

		return $light_handler->cloneAndScale($box);
	}

	/**
	 * Feature 140 (TE-140-01): why a size gets the light watermark although the choice is on.
	 */
	private function warn_light(SizeVariant $size_variant, string $reason): void
	{
		Log::warning('Watermark light/dark: using the light watermark', [
			'photo_id' => $size_variant->photo_id,
			'variant_id' => $size_variant->id,
			'reason' => $reason,
		]);
	}
}
