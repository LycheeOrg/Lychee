<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\RSS;

use App\Actions\Photo\StructOfArrays\ResolvesPhotoGrants;
use App\Assets\ProtectedPhoto;
use App\Constants\PhotoAlbum as PA;
use App\Contracts\Exceptions\InternalLycheeException;
use App\Enum\SizeVariantType;
use App\Exceptions\Internal\FrameworkException;
use App\Models\Extensions\UTCBasedTimes;
use App\Models\Photo;
use App\Models\Scopes\CurrentVersionScope;
use App\Policies\AlbumPolicy;
use App\Policies\AlbumQueryPolicy;
use App\Policies\PhotoQueryPolicy;
use App\Repositories\ConfigManager;
use App\Services\Image\FileExtensionService;
use App\Services\RejectedPhotosScope;
use App\Services\UrlGenerator;
use Carbon\Exceptions\InvalidFormatException;
use Carbon\Exceptions\UnitException;
use GrahamCampbell\Markdown\Facades\Markdown;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use function Safe\parse_url;
use function Safe\preg_replace;
use Spatie\Feed\FeedItem;

/**
 * @phpstan-type TPhotoRow object{id:string,owner_id:int,title:string,description:?string,mime_type:string,created_at:string,updated_at:string,short_path:string,filesize:int,storage_disk:string,username:string,display_name:?string}
 * @phpstan-type TVariantRow object{short_path:string,filesize:int,storage_disk:string,type:int}
 */
class Generate
{
	use UTCBasedTimes;

	public function __construct(
		protected PhotoQueryPolicy $photo_query_policy,
		protected AlbumQueryPolicy $album_query_policy,
		private readonly ConfigManager $config_manager,
		protected readonly UrlGenerator $url_generator,
		protected readonly ResolvesPhotoGrants $resolves_photo_grants,
		protected readonly FileExtensionService $file_extension_service,
	) {
	}

	/**
	 * @param TPhotoRow   $data         the row supplying the item's photo/user fields
	 * @param TVariantRow $variant      the size variant the viewer may obtain (see {@see self::authorizedVariant()})
	 * @param bool        $is_protected the photo is protected for the reader, so on v8 the enclosure hides its path (Feature 121)
	 * @param string      $album_id     the album whose view of the photo the item links to
	 * @param string[]    $categories   album titles to list on the item as `<category>`
	 *
	 * @throws BindingResolutionException
	 */
	private function toFeedItem(object $data, object $variant, bool $is_protected, string $album_id, array $categories): FeedItem
	{
		$page_link = route('gallery', ['albumId' => $album_id, 'photoId' => $data->id]);
		// A tag: URI (RFC 4151) is an opaque, album-independent identity for the
		// photo. Unlike $page_link (which points at the newest album and moves if
		// that album changes), it depends only on the host and the photo's
		// immutable id/created_at, so a photo keeps the same <guid> for life.
		$host = parse_url((string) config('app.url'), PHP_URL_HOST) ?? 'lychee';
		$guid = sprintf('tag:%s,%s:photo/%s', $host, Carbon::parse($data->created_at)->format('Y-m-d'), $data->id);
		$feed_item = [
			'id' => $guid,
			'title' => self::xmlText($data->title),
			'summary' => self::xmlText(Markdown::convert($data->description ?? '')->getContent()),
			'updated' => $this->asDateTime($data->updated_at),
			'link' => $page_link,
			// On v8, a photo protected for the reader hides its path (Feature 121, FR-121-08 C7).
			'enclosure' => $this->url_generator->pathToUrl($variant->short_path, $variant->storage_disk, SizeVariantType::from($variant->type), $is_protected),
			// A photo's medium variants keep the original's file extension (see
			// BaseSizeVariantNamingStrategy::generateExtension()), so the mime
			// type is unchanged when the enclosure is downgraded.
			'enclosureType' => $data->mime_type,
			'enclosureLength' => $variant->filesize,
			'authorName' => self::xmlText(($data->display_name !== null && $data->display_name !== '')
				? $data->display_name
				: $data->username),
			'category' => array_map(self::xmlText(...), $categories),
		];

		return FeedItem::create($feed_item);
	}

	/**
	 * Removes the characters XML 1.0 forbids, most control characters among them:
	 * titles, descriptions and names are user text that may hold them, and a
	 * reader rejects the whole feed for a single one. Byte sequences that are
	 * not UTF-8 are replaced first, so that the pattern can be applied.
	 */
	private static function xmlText(string $text): string
	{
		return preg_replace(
			'/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
			'',
			mb_scrub($text, 'UTF-8')
		);
	}

	/**
	 * The size variant the viewer may obtain for the item, mirroring the
	 * downgrade rule of the album API ({@see \App\Http\Resources\Models\SizeVariantsResouce}):
	 * without full-photo access, a non-video photo that has a medium derivative
	 * is served through the best of them (medium2x, then medium). Otherwise the
	 * original is what the album API exposes too.
	 *
	 * @param TPhotoRow                   $data
	 * @param Collection<int,TVariantRow> $mediums medium variants of the photo, medium2x first
	 *
	 * @return TVariantRow
	 */
	private function authorizedVariant(object $data, bool $should_downgrade, Collection $mediums): object
	{
		$original = (object) [
			'short_path' => $data->short_path,
			'filesize' => $data->filesize,
			'storage_disk' => $data->storage_disk,
			'type' => SizeVariantType::ORIGINAL->value,
		];

		if (!$should_downgrade || $this->file_extension_service->isSupportedVideoMimeType($data->mime_type)) {
			return $original;
		}

		return $mediums->first() ?? $original;
	}

	/**
	 * @return Collection<int,FeedItem>
	 *
	 * @throws InternalLycheeException
	 */
	public function do(): Collection
	{
		$user = Auth::user();
		$unlocked_album_ids = AlbumPolicy::getUnlockedAlbumIDs();

		$rss_recent = $this->config_manager->getValueAsInt('rss_recent_days');
		$rss_max = $this->config_manager->getValueAsInt('rss_max_items');
		try {
			$now_minus = Carbon::now()->subDays($rss_recent)->toDateTimeString();
		} catch (UnitException|InvalidFormatException $e) {
			throw new FrameworkException('Date/Time component (Carbon)', $e);
		}

		/** @var Collection<int,TPhotoRow> $photos */
		$photos = $this->photo_query_policy
			->applySearchabilityFilter(
				query: Photo::query(),
				user: $user,
				unlocked_album_ids: $unlocked_album_ids,
				include_nsfw: !$this->config_manager->getValueAsBool('hide_nsfw_in_rss')
			)
			// Feature 134 (FR-134-06): the current original only.
			->join('size_variants', fn (JoinClause $join): JoinClause => CurrentVersionScope::only(
				$join->on('size_variants.photo_id', '=', 'photos.id'),
				'size_variants.version',
			))
			->join('users', 'users.id', '=', 'photos.owner_id')
			->where('size_variants.type', '=', SizeVariantType::ORIGINAL->value)
			// Require at least one album (needed for the item's link) without
			// re-introducing the per-album fan-out a join would add. The
			// base_albums join mirrors the categories query below, so every
			// selected photo is guaranteed a row there.
			// Feature 129, FR-129-18: an album hiding the photo from this
			// viewer does not count; a photo left with none is left out.
			->whereExists(function (BaseBuilder $q) use ($user): void {
				$q->from(PA::PHOTO_ALBUM)
					->join('base_albums', 'base_albums.id', '=', PA::ALBUM_ID)
					->whereColumn(PA::PHOTO_ID, 'photos.id');
				resolve(RejectedPhotosScope::class)->apply($q, $user);
			})
			->select(
				[
					'photos.id',
					'photos.owner_id',
					'photos.title',
					'photos.description',
					'photos.mime_type',
					'photos.created_at',
					'photos.updated_at',
					'size_variants.short_path',
					'size_variants.filesize',
					'size_variants.storage_disk',
					'users.username',
					'users.display_name',
				]
			)
			// distinct() collapses the photo_album fan-out that
			// applySearchabilityFilter's internal left-join introduces, so each
			// photo yields a single row (and the LIMIT counts photos).
			->distinct()
			->where('photos.created_at', '>=', $now_minus)
			->limit($rss_max)
			->orderBy('photos.created_at', 'desc')
			->toBase() // We use toBase() to avoid the use of the Eloquent casts etc.
			->get();

		// All album memberships of the selected photos, newest-first so first()
		// is the album each item links to: the most recently created album that
		// holds the photo (album_id breaks created_at ties for a stable choice).
		//
		// The same accessibility/NSFW constraints the photo query applies must
		// also be applied here: a photo can be shared into a locked or sensitive
		// album, and that album must not surface as the item's link or as a
		// <category> to a viewer who cannot reach it.
		$albums_query = DB::table(PA::PHOTO_ALBUM)
			->join('base_albums', 'base_albums.id', '=', PA::ALBUM_ID)
			->whereIn(PA::PHOTO_ID, $photos->pluck('id')->all());
		// Feature 129, FR-129-18: never link a photo through an album hiding it.
		resolve(RejectedPhotosScope::class)->apply($albums_query, $user);

		// Accessibility: keep only albums the current user (or a guest, when
		// $user is null) may access, honouring password locks. Admins may reach
		// every album, so — like the album policies themselves — they skip this.
		if ($user?->may_administrate !== true) {
			$this->album_query_policy->joinSubComputedAccessPermissions(
				query: $albums_query,
				second: PA::ALBUM_ID,
				type: 'left',
				user: $user,
			);
			$albums_query->where(fn (BaseBuilder $q): BaseBuilder => $this->album_query_policy
				->appendAccessibilityConditions($q, $user, $unlocked_album_ids));
		}

		// NSFW: when the feed is configured to hide sensitive content, drop
		// albums that are marked sensitive or sit under a sensitive ancestor.
		// This mirrors the include_nsfw filter applied to the photo query above
		// (which is applied to admins too), so it is applied unconditionally.
		if ($this->config_manager->getValueAsBool('hide_nsfw_in_rss')) {
			$albums_query
				->join('albums', 'albums.id', '=', PA::ALBUM_ID)
				->where('albums.is_recursive_nsfw', '=', false);
		}

		$albums_by_photo = $albums_query
			->orderBy('base_albums.created_at', 'desc')
			->orderBy(PA::ALBUM_ID)
			->get([
				PA::PHOTO_ID . ' as photo_id',
				PA::ALBUM_ID . ' as album_id',
				'base_albums.title as album_title',
			])
			->groupBy('photo_id');

		// GHSA-m9h3-925m-vvpp: the original may only be exposed to viewers
		// granted full-photo access (Feature 070, FR-070-10). One grouped query
		// resolves that for every photo; deny by default.
		$downgrade_map = $this->resolves_photo_grants->downgradeMap($photos, $user);
		$downgraded_ids = array_keys(array_filter($downgrade_map));

		/** @var Collection<string,Collection<int,TVariantRow>> $mediums_by_photo */
		$mediums_by_photo = count($downgraded_ids) === 0 ? collect() : CurrentVersionScope::only(DB::table('size_variants'), 'size_variants.version')
			->whereIn('photo_id', $downgraded_ids)
			->whereIn('type', [SizeVariantType::MEDIUM2X->value, SizeVariantType::MEDIUM->value])
			// MEDIUM2X < MEDIUM, so the first variant per photo is the largest.
			->orderBy('type')
			->get(['photo_id', 'short_path', 'filesize', 'storage_disk', 'type'])
			->groupBy('photo_id');

		return $photos
			->map(function (object $photo) use ($albums_by_photo, $downgrade_map, $mediums_by_photo): ?FeedItem {
				/** @var Collection<int,object{album_id:string,album_title:string}>|null $albums */
				$albums = $albums_by_photo->get($photo->id);
				// The two queries are not a single snapshot: a concurrent request
				// can detach the photo from its last album between them, leaving
				// no album to link to. Drop the photo rather than fatal on null.
				if ($albums === null) {
					return null;
				}

				// The computed-access-permissions join can return an album more
				// than once (e.g. shared to several of the user's groups), so
				// collapse to one row per album before listing categories. first()
				// still yields the newest album for the link (order is preserved).
				$albums = $albums->unique('album_id');

				$mediums = $mediums_by_photo->get($photo->id, collect());
				$should_downgrade = $downgrade_map[$photo->id] ?? true;

				return $this->toFeedItem(
					$photo,
					$this->authorizedVariant($photo, $should_downgrade, $mediums),
					ProtectedPhoto::isProtected($should_downgrade, $this->file_extension_service->isSupportedVideoMimeType($photo->mime_type), $mediums->isNotEmpty()),
					$albums->first()->album_id,
					$albums->pluck('album_title')->all(),
				);
			})
			->filter()
			->values();
	}
}
