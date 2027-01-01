<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Services;

use App\Assets\Features;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Enum\ConfigType;
use App\Enum\StorageDiskType;
use App\Exceptions\FileOperationException;
use App\Exceptions\MediaFileOperationException;
use App\Exceptions\MediaFileUnsupportedException;
use App\Image\Files\FlysystemFile;
use App\Image\Files\UploadedFile as MediaUploadedFile;
use App\Image\Handlers\ImageHandler;
use App\Models\Configs;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use function Safe\preg_match;

/**
 * Images of the site (watermarks, logos, landing backgrounds) stored outside the gallery (Feature 146).
 *
 * A site image key holds a photo ID, a URL or a marker `site:<name>` for the file `site/<name>`
 * on the active upload disk.
 */
class SiteImages
{
	public const MARKER_PREFIX = 'site:';
	public const MARKER_PATTERN = '/\Asite:[A-Za-z0-9_-]{24}\.(png|jpg|webp)\z/';
	public const FOLDER = 'site';

	private const array EXTENSIONS = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

	private readonly string $disk_name;

	public function __construct(
		protected readonly UrlGenerator $url_generator,
	) {
		$this->disk_name = Features::active('use-s3') ? StorageDiskType::S3->value : StorageDiskType::LOCAL->value;
	}

	/**
	 * Decodes the image, then stores it under a random name.
	 *
	 * @return string the marker of the stored file
	 *
	 * @throws MediaFileUnsupportedException the pixel data does not decode
	 * @throws FileOperationException        the disk write fails
	 */
	public function store(UploadedFile $file): string
	{
		$this->decode($file);
		$mime_type = $file->getMimeType();
		$name = strtr(base64_encode(random_bytes(18)), '+/', '-_') . '.' . self::EXTENSIONS[$mime_type];

		// The `images` disk returns false instead of throwing.
		if (Storage::disk($this->disk_name)->putFileAs(self::FOLDER, $file, $name, ['ContentType' => $mime_type]) === false) {
			throw new FileOperationException('Could not store the site image ' . $name);
		}

		return self::MARKER_PREFIX . $name;
	}

	/**
	 * Whether the value names a site image (valid or not), not a photo ID or a URL.
	 */
	public static function isMarker(string $value): bool
	{
		return str_starts_with($value, self::MARKER_PREFIX);
	}

	/**
	 * The file URL for a valid marker, '' for an invalid one, the value itself otherwise.
	 */
	public function url(string $value): string
	{
		if (!self::isMarker($value)) {
			return $value;
		}

		$path = $this->path($value);
		if ($path === null) {
			return '';
		}

		return $this->disk_name === StorageDiskType::S3->value
			? $this->url_generator->getAwsUrl($path, $this->disk_name)
			: Storage::disk($this->disk_name)->url($path);
	}

	/**
	 * The file of a valid marker, else null. Does not check that the file exists.
	 */
	public function file(string $value): ?FlysystemFile
	{
		$path = $this->path($value);

		return $path === null ? null : new FlysystemFile(Storage::disk($this->disk_name), $path);
	}

	/**
	 * Locks the rows of the site image keys until the surrounding transaction ends (FR-146-11, FR-146-12).
	 *
	 * @return array<string,string> key => value
	 */
	public function lock(): array
	{
		return Configs::query()
			->where('type_range', '=', ConfigType::SITE_IMAGE->value)
			->lockForUpdate()
			->pluck('value', 'key')
			->map(fn (?string $value): string => $value ?? '')
			->all();
	}

	/**
	 * Rejects a save that changes a site image key to a marker whose file is gone,
	 * deleted by another save or by Ghostbuster (FR-146-11). Call it under lock().
	 *
	 * @param array<string,string|null> $new_values key => value of the save
	 * @param array<string,string>      $old_values key => value from lock()
	 *
	 * @throws ValidationException
	 */
	public function rejectMissingFiles(array $new_values, array $old_values): void
	{
		foreach (array_intersect_key($new_values, $old_values) as $key => $value) {
			if (($value ?? '') !== $old_values[$key] && $this->file($value ?? '')?->exists() === false) {
				throw ValidationException::withMessages([RequestAttribute::CONFIGS_ATTRIBUTE => 'The selected site image no longer exists.']);
			}
		}
	}

	/**
	 * Deletes the files of the old markers which no site image key holds any more,
	 * rechecked under the lock (FR-146-11). Runs after the save has committed,
	 * so a failure is logged and never thrown.
	 *
	 * @param array<string,string> $old_values key => value before the update
	 */
	public function release(array $old_values): void
	{
		try {
			DB::transaction(function () use ($old_values): void {
				foreach (array_diff(array_unique($old_values), $this->lock()) as $value) {
					$this->delete($value);
				}
			});
		} catch (\Throwable $e) {
			Log::warning('Could not release the replaced site images: ' . $e->getMessage());
		}
	}

	private function delete(string $value): void
	{
		$file = $this->file($value);
		if ($file === null) {
			return;
		}

		try {
			$file->delete();
		} catch (\Throwable $e) {
			Log::warning('Could not delete the site image ' . $file->getRelativePath() . ': ' . $e->getMessage());
		}
	}

	/**
	 * @throws MediaFileUnsupportedException
	 */
	private function decode(UploadedFile $file): void
	{
		try {
			(new ImageHandler())->load(new MediaUploadedFile($file));
		} catch (MediaFileOperationException $e) {
			throw new MediaFileUnsupportedException('The file is not a readable image', $e);
		}
	}

	private function path(string $value): ?string
	{
		return preg_match(self::MARKER_PATTERN, $value) === 1 ? self::FOLDER . '/' . substr($value, strlen(self::MARKER_PREFIX)) : null;
	}
}
