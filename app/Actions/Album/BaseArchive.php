<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Album;

use App\Actions\Photo\DownloadVariantCap;
use App\Contracts\Models\AbstractAlbum;
use App\DTO\ChunkSlice;
use App\DTO\ZippablePhoto;
use App\Enum\DownloadVariantType;
use App\Exceptions\ConfigurationKeyMissingException;
use App\Exceptions\Handler;
use App\Exceptions\Internal\FrameworkException;
use App\Exceptions\Internal\LycheeLogicException;
use App\Exceptions\InvalidOptionsException;
use App\Models\Album;
use App\Models\PersonAlbum;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\TagAlbum;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoPolicy;
use App\Repositories\ConfigManager;
use App\SmartAlbums\BaseSmartAlbum;
use Composer\InstalledVersions;
use Composer\Semver\VersionParser;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Safe\Exceptions\InfoException;
use function Safe\ini_get;
use function Safe\set_time_limit;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipStream\ZipStream;

abstract class BaseArchive
{
	public const BAD_CHARS = [
		"\x00", "\x01", "\x02", "\x03", "\x04", "\x05", "\x06", "\x07",
		"\x08", "\x09", "\x0a", "\x0b", "\x0c", "\x0d", "\x0e", "\x0f",
		"\x10", "\x11", "\x12", "\x13", "\x14", "\x15", "\x16", "\x17",
		"\x18", "\x19", "\x1a", "\x1b", "\x1c", "\x1d", "\x1e", "\x1f",
		'<', '>', ':', '"', '/', '\\', '|', '?', '*',
	];

	protected int $deflate_level = -1;
	protected DownloadVariantType $variant;
	protected bool $should_drop_extension = true;
	private DownloadVariantCap $download_variant_cap;

	/**
	 * @throws ConfigurationKeyMissingException
	 *
	 * @codeCoverageIgnore
	 */
	abstract protected function createZip(): ZipStream;

	/**
	 * @param ZippablePhoto $zippable_photo,
	 *
	 * @codeCoverageIgnore
	 */
	abstract protected function addFileToZip(
		ZipStream $zip,
		ZippablePhoto $zippable_photo,
	): void;

	/**
	 * Resolve which version of the archive to use.
	 */
	public static function resolve(): self
	{
		if (InstalledVersions::satisfies(new VersionParser(), 'maennchen/zipstream-php', '^3.1')) {
			return new Archive64();
		}
		// @codeCoverageIgnoreStart
		if (InstalledVersions::satisfies(new VersionParser(), 'maennchen/zipstream-php', '^2.1')) {
			return new Archive32();
		}

		throw new LycheeLogicException('Unsupported version of maennchen/zipstream-php');
		// @codeCoverageIgnoreEnd
	}

	/**
	 * @param Collection<int,AbstractAlbum> $albums
	 * @param DownloadVariantType|null      $variant the desired size variant (defaults to ORIGINAL)
	 * @param ChunkSlice|null               $slice   optional chunk slice for chunked downloads
	 *
	 * @throws FrameworkException
	 * @throws ConfigurationKeyMissingException
	 */
	public function do(Collection $albums, ?DownloadVariantType $variant = null, ?ChunkSlice $slice = null): StreamedResponse
	{
		$config_manager = app(ConfigManager::class);
		$this->deflate_level = $config_manager->getValueAsInt('zip_deflate_level');
		$this->should_drop_extension = $config_manager->getValueAsBool('download_archive_drop_extension_enabled');
		$this->variant = $variant ?? DownloadVariantType::ORIGINAL;
		$this->download_variant_cap = resolve(DownloadVariantCap::class);

		if ($slice !== null) {
			return $this->doSliced($albums, $slice);
		}

		return $this->doSingle($albums);
	}

	/**
	 * Return in a single archive.
	 *
	 * @param Collection<int,AbstractAlbum> $albums
	 */
	private function doSingle(Collection $albums): StreamedResponse
	{
		$response_generator = function () use ($albums): void {
			$zip = $this->createZip();
			foreach ($this->zippablePhotos($albums) as $zippable_photo) {
				$this->addToZip($zip, $zippable_photo);
			}
			$zip->finish();
		};

		return $this->streamZipFile($response_generator, $this->createZipTitle($albums) . '.zip', 'Album.zip');
	}

	/**
	 * Produces a chunked (partial) ZIP archive containing only the photos in the given slice.
	 *
	 * The walk stops as soon as the slice is complete:
	 * a chunk only reads the albums up to its last photo.
	 *
	 * @param Collection<int,AbstractAlbum> $albums
	 *
	 * @throws FrameworkException
	 * @throws InvalidOptionsException
	 */
	private function doSliced(Collection $albums, ChunkSlice $slice): StreamedResponse
	{
		$zippable_photos = [];
		$index = 0;
		foreach ($this->zippablePhotos($albums) as $zippable_photo) {
			if ($index >= $slice->offset) {
				$zippable_photos[] = $zippable_photo;
			}
			$index++;
			// Stop on the last photo of the slice: resuming the walk would read the albums after it.
			if ($index >= $slice->offset + $slice->limit) {
				break;
			}
		}

		if (count($zippable_photos) === 0) {
			throw new InvalidOptionsException('Wrong chunk number: no photos in the requested slice.');
		}

		$response_generator = function () use ($zippable_photos): void {
			$zip = $this->createZip();
			foreach ($zippable_photos as $zippable_photo) {
				$this->addToZip($zip, $zippable_photo);
			}
			$zip->finish();
		};

		return $this->streamZipFile(
			$response_generator,
			$this->createZipTitle($albums) . '.part' . $slice->chunk . '.zip',
			'Album.part' . $slice->chunk . '.zip'
		);
	}

	/**
	 * Yields the photos of the given albums and their descendants, in archive order, with their path inside the ZIP.
	 *
	 * The full download and every chunk use this same order and naming,
	 * so the chunks of an album hold exactly the files of its full download.
	 *
	 * @param Collection<int,AbstractAlbum> $albums
	 *
	 * @return \Generator<int,ZippablePhoto>
	 */
	private function zippablePhotos(Collection $albums): \Generator
	{
		$used_dir_names = [];
		foreach ($albums as $album) {
			yield from $this->zippablePhotosOfAlbum($album, $used_dir_names, '');
		}
	}

	/**
	 * Recursive helper of {@link self::zippablePhotos()} for one album and its descendants.
	 *
	 * Every relation the walk reads is loaded with the query that fetches it:
	 * two queries per album for its photos and their size variants, one for its children.
	 *
	 * @param array<string> $used_dir_names      the directory names already used next to `$album` (by reference)
	 * @param string        $full_name_of_parent the path of the parent directory inside the ZIP ('' at the top)
	 *
	 * @return \Generator<int,ZippablePhoto>
	 */
	private function zippablePhotosOfAlbum(AbstractAlbum $album, array &$used_dir_names, string $full_name_of_parent): \Generator
	{
		if (!Gate::check(AlbumPolicy::CAN_DOWNLOAD, [AbstractAlbum::class, $album])) {
			return;
		}

		$full_name_of_directory = $this->makeUnique($this->createValidTitle($album->title), $used_dir_names);
		if ($full_name_of_parent !== '') {
			$full_name_of_directory = $full_name_of_parent . '/' . $full_name_of_directory;
		}

		$photos = $this->photosOf($album);
		$capped = $this->download_variant_cap->cappedMap($photos, Auth::user());
		$used_file_names = [];
		foreach ($photos as $photo) {
			try {
				$zippable_photo = $this->toZippablePhoto($photo, $album, $capped[$photo->id] ?? false, $full_name_of_directory, $used_file_names);
				// @codeCoverageIgnoreStart
			} catch (\Throwable $e) {
				Handler::reportSafely($e);
				continue;
			}
			// @codeCoverageIgnoreEnd
			if ($zippable_photo !== null) {
				yield $zippable_photo;
			}
		}

		if (!$album instanceof Album) {
			return;
		}

		// The download check of each child reads its permissions: they come with
		// its base_class, which every album query eager loads together with them.
		// The covers and thumb of the children are never read here.
		$children = $album->children();
		$children->getQuery()->without(Album::DEFAULT_PHOTO_RELATIONS);
		$sub_albums = $children->getResults();

		$sub_dirs = [];
		foreach ($sub_albums as $sub_album) {
			try {
				yield from $this->zippablePhotosOfAlbum($sub_album, $sub_dirs, $full_name_of_directory);
				// @codeCoverageIgnoreStart
			} catch (\Throwable $e) {
				Handler::reportSafely($e);
			}
			// @codeCoverageIgnoreEnd
		}
	}

	/**
	 * The photos of one album, with what the archive reads from them, in a stable order.
	 *
	 * @return Collection<int,Photo>
	 */
	private function photosOf(AbstractAlbum $album): Collection
	{
		$query = $album->photos()->with(['size_variants']);
		if (self::needsPhotoCheck($album)) {
			$query->with(self::photoCheckRelations());
		}

		// The id breaks ties between equal titles, so every chunk request sees the same order.
		return $query
			->orderBy('photos.title_base', 'asc')
			->orderBy('photos.title_index', 'asc')
			->orderBy('photos.id', 'asc')
			->get();
	}

	/**
	 * Photos in smart, tag and person albums are gathered from albums the user can see,
	 * which does not mean they may download from them: each one is checked against its own albums.
	 */
	public static function needsPhotoCheck(AbstractAlbum $album): bool
	{
		return $album instanceof BaseSmartAlbum || $album instanceof TagAlbum || $album instanceof PersonAlbum;
	}

	/**
	 * What PhotoPolicy::CAN_DOWNLOAD reads from a photo: its albums and their
	 * permissions, which come with the base_class of each album. The covers
	 * and thumb of those albums are not read, so they are not loaded.
	 *
	 * @return array<string,\Closure(BelongsToMany<Album,Photo>):void>
	 */
	public static function photoCheckRelations(): array
	{
		return ['albums' => function (BelongsToMany $albums): void {
			$albums->getQuery()->without(Album::DEFAULT_PHOTO_RELATIONS);
		}];
	}

	/**
	 * Builds the archive entry of one photo, or null when it is skipped.
	 *
	 * @param bool          $is_capped       whether the user gets at most the largest medium size (see {@link DownloadVariantCap})
	 * @param array<string> $used_file_names the file names already used in the directory (by reference)
	 */
	private function toZippablePhoto(Photo $photo, AbstractAlbum $album, bool $is_capped, string $full_name_of_directory, array &$used_file_names): ?ZippablePhoto
	{
		if (self::needsPhotoCheck($album) && !Gate::check(PhotoPolicy::CAN_DOWNLOAD, $photo)) {
			return null;
		}

		// Use the requested size variant; fall back to ORIGINAL if unavailable,
		// or to the largest medium size when the download is capped.
		$variant = DownloadVariantCap::variantFor($this->variant, $photo, $is_capped);
		$fallback = $is_capped ? DownloadVariantCap::largest($photo) : DownloadVariantType::ORIGINAL;
		$size_variant = self::sizeVariantOf($photo, $variant) ?? self::sizeVariantOf($photo, $fallback);
		if ($size_variant === null) {
			return null;
		}
		$file = $size_variant->getFile();

		$file_base_name = $this->makeUnique($this->createValidTitle($photo->title), $used_file_names);

		return new ZippablePhoto(
			file_name: $full_name_of_directory . '/' . $file_base_name . $file->getExtension(),
			file: $file,
			title: $photo->title,
			last_modification_date_time: $photo->taken_at ?? $photo->created_at,
		);
	}

	/**
	 * The size variant of the photo for the download variant; null for the live photo video, which the album archive does not hold.
	 */
	private static function sizeVariantOf(Photo $photo, DownloadVariantType $variant): ?SizeVariant
	{
		return $variant === DownloadVariantType::LIVEPHOTOVIDEO ? null : $photo->size_variants->getSizeVariant($variant->getSizeVariantType());
	}

	/**
	 * Adds one file to the archive; a file that fails is reported and left out.
	 */
	private function addToZip(ZipStream $zip, ZippablePhoto $zippable_photo): void
	{
		try {
			// Reset the execution timeout for every file.
			try {
				set_time_limit(intval(ini_get('max_execution_time')));
			} catch (InfoException) {
				// Silently do nothing, if `set_time_limit` is denied.
			}
			$this->addFileToZip($zip, $zippable_photo);
			$zippable_photo->file->close();
			// @codeCoverageIgnoreStart
		} catch (\Throwable $e) {
			Handler::reportSafely($e);
		}
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Stream the archive produced by the generator as an attachment.
	 *
	 * @param callable():void $generator
	 * @param string          $file_name          the name of the downloaded file
	 * @param string          $fallback_file_name the ASCII name used when `$file_name` is not ASCII
	 */
	private function streamZipFile(callable $generator, string $file_name, string $fallback_file_name): StreamedResponse
	{
		try {
			$response = new StreamedResponse($generator);
			$disposition = HeaderUtils::makeDisposition(
				HeaderUtils::DISPOSITION_ATTACHMENT,
				$file_name,
				mb_check_encoding($file_name, 'ASCII') ? '' : $fallback_file_name
			);
			$response->headers->set('Content-Type', 'application/x-zip');
			$response->headers->set('Content-Disposition', $disposition);

			// Disable caching
			$response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate');
			$response->headers->set('Pragma', 'no-cache');
			$response->headers->set('Expires', '0');
			// @codeCoverageIgnoreStart
		} catch (\InvalidArgumentException $e) {
			throw new FrameworkException("Symfony's response component", $e);
		}
		// @codeCoverageIgnoreEnd

		return $response;
	}

	/**
	 * Create the title of the ZIP archive.
	 *
	 * @param Collection<int,AbstractAlbum> $albums
	 */
	private function createZipTitle(Collection $albums): string
	{
		return $albums->hasSole() ?
			$this->createValidTitle($albums->first()->title) :
			'Albums';
	}

	/**
	 * Creates a title which only contains valid characters.
	 *
	 * Removes all invalid characters from the given title.
	 * If the title happens to become the empty string after removing all
	 * illegal characters, the fixed string 'Untitled'  is returned.
	 *
	 * @param string $title the title with possibly invalid characters
	 *
	 * @return string the title without any invalid characters
	 */
	private function createValidTitle(string $title): string
	{
		$valid_title = str_replace(self::BAD_CHARS, '', $title);
		$flag = $this->should_drop_extension ? PATHINFO_FILENAME : PATHINFO_BASENAME;
		$valid_title = pathinfo($valid_title, $flag);

		// Titles consisting only of dots (e.g. '.', '..', '...') would produce
		// '.' or '..' path segments in the ZIP entry names (zip-slip).
		return trim($valid_title, '. ') !== '' ? $valid_title : 'Untitled';
	}

	/**
	 * Returns a unique string.
	 *
	 * Returns the input value `$str` possibly augmented by a counter
	 * suffix `-<n>` such that the returned value is not contained in the
	 * input array `$used`.
	 * The method adds the return value to `$used`.
	 *
	 * @param string        $str  the input string which shall be made unique
	 * @param array<string> $used an input array of previously used strings;
	 *                            the output array will contain the result value
	 *
	 * @return string the unique string
	 */
	private function makeUnique(string $str, array &$used): string
	{
		if (count($used) > 0) {
			// @codeCoverageIgnoreStart
			$i = 1;
			$tmp = $str;
			while (in_array($tmp, $used, true)) {
				$tmp = $str . '-' . $i;
				$i++;
			}
			$str = $tmp;
			// @codeCoverageIgnoreEnd
		}
		$used[] = $str;

		return $str;
	}
}
