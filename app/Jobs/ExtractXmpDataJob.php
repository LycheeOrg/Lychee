<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Photo\XmpData\ApplyXmpMapping;
use App\Actions\Photo\XmpData\SaveLightroomEdit;
use App\Constants\PhotoAlbum as PA;
use App\Enum\XmpReadFailure;
use App\Events\PhotoSaved;
use App\Image\Files\FlysystemFile;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\TemporaryLocalFile;
use App\Models\Photo;
use App\Repositories\ConfigManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPExif\Xmp;
use PHPExif\Xmp\XmpReader;

/**
 * Reads the XMP data of a photo imported before Feature 131 (FR-131-12).
 *
 * The RAW size variant is read when there is one, else the ORIGINAL;
 * embedded XMP only (Lychee keeps no sidecar). The photo always gets its
 * `photo_lightroom_edits` row, so the maintenance count shrinks; when the
 * file could not be read, the row says why (`failure`, Q-131-11 A), nothing
 * is applied, and the maintenance page can retry it. The colour label goes on every `photo_album`
 * row of the photo (`xmp_import_colour_label`), the rating and reject only
 * with `xmp_backfill_rating`; both only fill (D6). Never throws.
 */
class ExtractXmpDataJob implements ShouldQueue
{
	use Dispatchable;
	use InteractsWithQueue;
	use Queueable;
	use SerializesModels;

	public function __construct(
		public string $photo_id,
	) {
	}

	public function handle(SaveLightroomEdit $save_lightroom_edit, ApplyXmpMapping $apply_xmp_mapping, ConfigManager $config_manager): void
	{
		$photo = Photo::query()->with(['size_variants'])->find($this->photo_id);
		if ($photo === null) {
			return;
		}

		$xmp = $this->readXmp($photo);
		if ($xmp instanceof XmpReadFailure) {
			$this->recordFailure($save_lightroom_edit, $photo, $xmp);

			return;
		}

		$settings = $xmp?->lightroomEdit?->rawSettings;

		try {
			$save_lightroom_edit->do($photo, $settings);
		} catch (\Throwable $e) {
			self::warn($photo, 'edit', $e);

			return;
		}

		/** @var string[] $album_ids */
		$album_ids = DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->pluck(PA::ALBUM_ID)->all();
		$apply_xmp_mapping->do(
			$photo,
			$xmp?->rating,
			$xmp?->label,
			$album_ids,
			map_rating: $config_manager->getValueAsBool('xmp_backfill_rating'),
			map_label: $config_manager->getValueAsBool('xmp_import_colour_label'),
		);

		// The cached photo tiers carry `has_lightroom_edits` (FR-131-18).
		PhotoSaved::dispatchIf($settings !== null, [$photo->id]);
	}

	/**
	 * The XMP of the photo's file, `null` when it has none, or why the file
	 * could not be read.
	 */
	private function readXmp(Photo $photo): Xmp|XmpReadFailure|null
	{
		$local = null;
		try {
			$file = ($photo->size_variants->getRaw() ?? $photo->size_variants->getOriginal())?->getFile();
			if ($file === null || !$file->exists()) {
				return self::failed($photo, XmpReadFailure::MISSING_FILE);
			}

			$local = $this->toLocalFile($file, $photo);
			$path = $local->getRealPath();
			if (!is_readable($path)) {
				return self::failed($photo, XmpReadFailure::UNREADABLE);
			}

			return XmpReader::fromFile($path, logger: Log::channel());
		} catch (\Throwable $e) {
			return self::failed($photo, XmpReadFailure::UNREADABLE, $e);
		} finally {
			if ($local instanceof TemporaryLocalFile) {
				$local->delete();
			}
		}
	}

	/**
	 * The file itself when it is on a local disk, a temporary copy otherwise.
	 */
	private function toLocalFile(FlysystemFile $file, Photo $photo): NativeLocalFile
	{
		if ($file->isLocalFile()) {
			return $file->toLocalFile();
		}

		// @codeCoverageIgnoreStart
		$local = new TemporaryLocalFile($file->getOriginalExtension(), $photo->title);
		$local->write($file->read(), false, $photo->mime_type);

		return $local;
		// @codeCoverageIgnoreEnd
	}

	private function recordFailure(SaveLightroomEdit $save_lightroom_edit, Photo $photo, XmpReadFailure $failure): void
	{
		try {
			$save_lightroom_edit->do($photo, null, $failure);
		} catch (\Throwable $e) {
			self::warn($photo, 'edit', $e);
		}
	}

	private static function failed(Photo $photo, XmpReadFailure $failure, ?\Throwable $e = null): XmpReadFailure
	{
		Log::warning('XMP data could not be imported', [
			'photo_id' => $photo->id,
			'step' => 'read',
			'failure' => $failure->value,
			'exception' => $e === null ? null : $e::class,
			'message' => $e?->getMessage(),
		]);

		return $failure;
	}

	private static function warn(Photo $photo, string $step, \Throwable $e): void
	{
		Log::warning('XMP data could not be imported', [
			'photo_id' => $photo->id,
			'step' => $step,
			'exception' => $e::class,
			'message' => $e->getMessage(),
		]);
	}
}
