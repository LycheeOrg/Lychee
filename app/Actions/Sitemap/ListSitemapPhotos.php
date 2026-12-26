<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Sitemap;

use App\Assets\DbBool;
use App\Constants\AccessPermissionConstants as APC;
use App\Constants\PhotoAlbum as PA;
use App\Constants\QueryLimits;
use App\DTO\SitemapPhotoRow;
use App\DTO\SitemapRow;
use App\Enum\SizeVariantType;
use App\Models\Photo;
use App\Models\Scopes\CurrentVersionScope;
use App\Services\Cache\CacheKeyProvider;
use App\Services\Cache\ManagedCacheService;
use App\Services\Image\FileExtensionService;
use App\Services\RejectedPhotosScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Photos listed in the sitemap (Feature 141, FR-141-03 … FR-141-06,
 * FR-141-08, FR-141-10).
 *
 * The photos a guest sees in the albums {@see ListSitemapAlbums} lists: not in
 * the trash, validated, and not a reject hidden from guests. A photo in several
 * of these albums is listed once, under the first in tree order. That album
 * alone decides whether the photo gets an image (ADR-141-01).
 *
 * Read with toBase(), no model is hydrated (NFR-141-01). The rows are cached
 * like the album rows, one entry per combination of settings and set of albums (NFR-141-02).
 */
final readonly class ListSitemapPhotos
{
	/** The image of a photo is the first of these it has, keyed by join alias. */
	private const array IMAGE_TYPES = [
		'sitemap_medium' => SizeVariantType::MEDIUM,
		'sitemap_medium2x' => SizeVariantType::MEDIUM2X,
		'sitemap_small' => SizeVariantType::SMALL,
	];

	public function __construct(
		private RejectedPhotosScope $rejected_photos_scope,
		private FileExtensionService $file_extension_service,
		private ManagedCacheService $cache,
		private CacheKeyProvider $cache_key_provider,
		private int $max_urls = ListSitemapAlbums::MAX_URLS,
	) {
	}

	/**
	 * @param list<SitemapRow> $albums      listed albums, read with the same two settings
	 * @param bool             $root_only   setting the albums were read with
	 * @param bool             $hide_nsfw   setting the albums were read with
	 * @param bool             $with_images also read the file of each photo's image
	 * @param bool             $watermarked guests get watermarked files
	 *
	 * @return list<SitemapPhotoRow> in tree order of their albums
	 */
	public function do(array $albums, bool $root_only, bool $hide_nsfw, bool $with_images, bool $watermarked): array
	{
		$album_keys = array_map(fn (SitemapRow $album): string => $album->id . ':' . $album->key(), $albums);

		return $this->cache->remember(
			$this->cache_key_provider->sitemapPhotosKey($root_only, $hide_nsfw, $with_images, $watermarked, $album_keys),
			[
				$this->cache_key_provider->sitemapTag(),
				$this->cache_key_provider->albumListingGlobalTag(),
				// Flushed when the settings that hide rejects change.
				$this->cache_key_provider->photoListingGlobalTag(),
			],
			fn (): array => $this->collect($albums, $with_images, $watermarked),
		);
	}

	/**
	 * @param list<SitemapRow> $albums
	 *
	 * @return list<SitemapPhotoRow>
	 */
	private function collect(array $albums, bool $with_images, bool $watermarked): array
	{
		// The gallery root and the albums come first.
		$max_photos = $this->max_urls - 1 - count($albums);
		$photos = [];
		foreach (array_chunk($albums, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			$album_keys = [];
			foreach ($chunk as $album) {
				$album_keys[$album->id] = $album->key();
			}

			$album_ids = array_map(strval(...), array_keys($album_keys));
			$image_albums = $with_images ? $this->fullAccessAlbums($album_ids) : [];

			foreach ($this->query($album_ids, $with_images)->cursor() as $row) {
				if (isset($photos[$row->id]) || !DbBool::parse($row->is_validated)) {
					continue;
				}

				if (count($photos) >= $max_photos) {
					Log::warning('Sitemap truncated to ' . count($photos) . ' photos: a sitemap holds at most ' . $this->max_urls . ' URLs.');

					return array_values($photos);
				}

				$photos[$row->id] = $this->toRow($row, $album_keys[$row->album_id], isset($image_albums[$row->album_id]), $watermarked);
			}
		}

		return array_values($photos);
	}

	/**
	 * `is_validated` is selected, not filtered: SQLite without table statistics
	 * would start from its index and test every photo against every album.
	 *
	 * @param list<string> $album_ids
	 */
	private function query(array $album_ids, bool $with_images): Builder
	{
		$query = Photo::query()
			->join(PA::PHOTO_ALBUM, PA::PHOTO_ID, '=', 'photos.id')
			->join('albums', 'albums.id', '=', PA::ALBUM_ID)
			->whereIn(PA::ALBUM_ID, $album_ids)
			->orderBy('albums._lft')
			->orderBy('photos.id')
			->toBase()
			->select(['photos.id', PA::ALBUM_ID, 'photos.updated_at', 'photos.is_validated']);
		$this->rejected_photos_scope->apply($query, null);

		return $with_images ? $this->addImageColumns($query) : $query;
	}

	/**
	 * Which of these albums grant guests full photo access. They are
	 * listed, so they have neither a password nor a link requirement.
	 *
	 * @param list<string> $album_ids
	 *
	 * @return array<string,true> keyed by album ID
	 */
	private function fullAccessAlbums(array $album_ids): array
	{
		$granting = DB::table('access_permissions')
			->whereNull(APC::USER_ID)
			->whereNull(APC::USER_GROUP_ID)
			->where(APC::GRANTS_FULL_PHOTO_ACCESS, '=', true)
			->whereIn(APC::BASE_ALBUM_ID, $album_ids)
			->pluck(APC::BASE_ALBUM_ID)
			->all();

		return array_fill_keys($granting, true);
	}

	/**
	 * The files an image can use.
	 */
	private function addImageColumns(Builder $query): Builder
	{
		$query->addSelect('photos.mime_type');

		foreach (self::IMAGE_TYPES as $alias => $type) {
			$query
				->leftJoin('size_variants as ' . $alias, fn (JoinClause $join): JoinClause => CurrentVersionScope::only(
					$join->on($alias . '.photo_id', '=', 'photos.id')->where($alias . '.type', '=', $type->value),
					$alias . '.version',
				))
				->addSelect([
					$alias . '.short_path as ' . $alias . '_path',
					$alias . '.short_path_watermarked as ' . $alias . '_watermarked',
					$alias . '.storage_disk as ' . $alias . '_disk',
				]);
		}

		return $query;
	}

	private function toRow(\stdClass $row, string $album_key, bool $may_have_image, bool $watermarked): SitemapPhotoRow
	{
		if (!$may_have_image || $this->file_extension_service->isSupportedVideoMimeType((string) $row->mime_type)) {
			return new SitemapPhotoRow($row->id, $album_key, $row->updated_at);
		}

		foreach (self::IMAGE_TYPES as $alias => $type) {
			$path = $row->{$alias . '_path'};
			if ($path !== null) {
				return new SitemapPhotoRow(
					$row->id,
					$album_key,
					$row->updated_at,
					$watermarked ? $row->{$alias . '_watermarked'} ?? $path : $path,
					$row->{$alias . '_disk'},
					$type->value,
				);
			}
		}

		return new SitemapPhotoRow($row->id, $album_key, $row->updated_at);
	}
}
