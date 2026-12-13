<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Lightroom;

use Illuminate\Support\Str;
use PHPExif\LightroomEdit;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A Lightroom develop edit, for display (Feature 132, FR-132-10, DO-132-04).
 *
 * The values of the Basic panel are typed; every other group of settings
 * is the php-exif value object turned into an array with snake_case keys
 * (`null` when the edit has none of its settings). The raw and normalised
 * setting dumps of php-exif are not exposed.
 */
#[TypeScript()]
class LightroomEditResource extends Data
{
	public ?string $camera_raw_version;
	public ?string $process_version;
	public ?string $camera_profile;
	public bool $is_monochrome;
	public ?string $white_balance;
	public ?int $temperature;
	public ?int $tint;
	public ?int $incremental_temperature;
	public ?int $incremental_tint;
	public ?float $exposure;
	public ?int $contrast;
	public ?int $highlights;
	public ?int $shadows;
	public ?int $whites;
	public ?int $blacks;
	public ?int $texture;
	public ?int $clarity;
	public ?float $dehaze;
	public ?int $vibrance;
	public ?int $saturation;
	public ?string $tone_curve_name;
	public bool $has_local_adjustments;

	/** @var array<string,mixed>|null name, amount */
	#[LiteralTypeScriptType('{ name: string; amount: number } | null')]
	public ?array $look;
	/** @var array<string,mixed>|null master, red, green, blue: lists of {input, output} */
	#[LiteralTypeScriptType('{ master: { input: number; output: number }[] | null; red: { input: number; output: number }[] | null; green: { input: number; output: number }[] | null; blue: { input: number; output: number }[] | null } | null')]
	public ?array $tone_curves;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | null> | null')]
	public ?array $parametric_curve;
	/** @var array<string,mixed>|null red … magenta: {hue, saturation, luminance} */
	#[LiteralTypeScriptType('Record<string, { hue: number | null; saturation: number | null; luminance: number | null } | null> | null')]
	public ?array $hsl;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | null> | null')]
	public ?array $gray_mixer;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | null> | null')]
	public ?array $color_grading;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | null> | null')]
	public ?array $sharpening;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | null> | null')]
	public ?array $noise_reduction;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | null> | null')]
	public ?array $vignette;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | null> | null')]
	public ?array $grain;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | string | boolean | null> | null')]
	public ?array $lens_corrections;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | null> | null')]
	public ?array $transform;
	/** @var array<string,mixed>|null */
	#[LiteralTypeScriptType('Record<string, number | null> | null')]
	public ?array $calibration;
	/** @var array<string,mixed>|null top, left, bottom, right, angle */
	#[LiteralTypeScriptType('{ top: number; left: number; bottom: number; right: number; angle: number } | null')]
	public ?array $crop;
	/** @var array<string,mixed>|null mask_groups, brushes, linear_gradients, radial_gradients, spots */
	#[LiteralTypeScriptType('{ mask_groups: Record<string, unknown>[]; brushes: Record<string, unknown>[]; linear_gradients: Record<string, unknown>[]; radial_gradients: Record<string, unknown>[]; spots: Record<string, unknown>[] } | null')]
	public ?array $local_adjustments;

	public function __construct(LightroomEdit $edit)
	{
		$this->camera_raw_version = $edit->cameraRawVersion;
		$this->process_version = $edit->processVersion;
		$this->camera_profile = $edit->cameraProfile;
		$this->is_monochrome = $edit->isMonochrome;
		$this->white_balance = $edit->whiteBalance;
		$this->temperature = $edit->temperature;
		$this->tint = $edit->tint;
		$this->incremental_temperature = $edit->incrementalTemperature;
		$this->incremental_tint = $edit->incrementalTint;
		$this->exposure = $edit->exposure;
		$this->contrast = $edit->contrast;
		$this->highlights = $edit->highlights;
		$this->shadows = $edit->shadows;
		$this->whites = $edit->whites;
		$this->blacks = $edit->blacks;
		$this->texture = $edit->texture;
		$this->clarity = $edit->clarity;
		$this->dehaze = $edit->dehaze;
		$this->vibrance = $edit->vibrance;
		$this->saturation = $edit->saturation;
		$this->tone_curve_name = $edit->toneCurveName;
		$this->has_local_adjustments = $edit->hasLocalAdjustments;

		$this->look = self::group($edit->look);
		$this->tone_curves = self::group($edit->toneCurves);
		$this->parametric_curve = self::group($edit->parametricCurve);
		$this->hsl = self::group($edit->hsl);
		$this->gray_mixer = self::group($edit->grayMixer);
		$this->color_grading = self::group($edit->colorGrading);
		$this->sharpening = self::group($edit->sharpening);
		$this->noise_reduction = self::group($edit->noiseReduction);
		$this->vignette = self::group($edit->vignette);
		$this->grain = self::group($edit->grain);
		$this->lens_corrections = self::group($edit->lensCorrections);
		$this->transform = self::group($edit->transform);
		$this->calibration = self::group($edit->calibration);
		$this->crop = self::group($edit->crop);
		$this->local_adjustments = self::group($edit->localAdjustments);
	}

	/**
	 * Rebuilds the edit from the raw settings stored in `photo_lightroom_edits` (D1).
	 *
	 * @param array<string,mixed>|null $raw_settings
	 */
	public static function fromRawSettings(?array $raw_settings): ?self
	{
		return $raw_settings === null || $raw_settings === [] ? null : new self(new LightroomEdit($raw_settings));
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function group(?object $value): ?array
	{
		if ($value === null) {
			return null;
		}

		/** @var array<string,mixed> */
		return self::snake($value);
	}

	/**
	 * Value objects become arrays with snake_case keys, recursively; lists stay lists.
	 */
	private static function snake(mixed $value): mixed
	{
		if (is_object($value)) {
			$out = [];
			foreach (get_object_vars($value) as $key => $item) {
				$out[Str::snake($key)] = self::snake($item);
			}

			return $out;
		}

		if (is_array($value)) {
			return array_map(self::snake(...), $value);
		}

		return $value;
	}
}
