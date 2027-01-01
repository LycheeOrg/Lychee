<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace App\Http\Controllers\Admin;

use App\Actions\Diagnostics\Pipes\Infos\DockerVersionInfo;
use App\Constants\FileSystem;
use App\Enum\CacheTag;
use App\Enum\ConfigType;
use App\Events\AlbumListingCacheFlushRequested;
use App\Events\MapListingCacheFlushRequested;
use App\Events\PhotoBucketsRecomputed;
use App\Events\PhotoListingCacheFlushRequested;
use App\Events\TaggedRouteCacheUpdated;
use App\Exceptions\InsufficientFilesystemPermissions;
use App\Http\Requests\Settings\GetAllConfigsRequest;
use App\Http\Requests\Settings\SetConfigsRequest;
use App\Http\Requests\Settings\SetCSSSettingRequest;
use App\Http\Requests\Settings\SetJSSettingRequest;
use App\Http\Resources\Editable\EditableConfigResource;
use App\Http\Resources\GalleryConfigs\SettingsConfig;
use App\Http\Resources\Models\ConfigCategoryResource;
use App\Jobs\RecomputeAllAlbumBucketsJob;
use App\Jobs\RecomputeAllPhotoBucketsJob;
use App\Models\ConfigCategory;
use App\Models\Configs;
use App\Services\SiteImages;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Controller responsible for the config.
 */
class SettingsController extends Controller
{
	/**
	 * Config keys whose change affects an album listing with no per-album row
	 * to hook (global sort/pagination/feature-toggle config) — closes over
	 * every cached album listing via one coarse, instance-wide flush.
	 */
	public const ALBUM_LISTING_COARSE_FLUSH_CONFIGS = [
		'sorting_albums_col',
		'sorting_albums_order',
		'sorting_pinned_albums_col',
		'sorting_pinned_albums_order',
		'deduplicate_pinned_albums',
		'ai_vision_face_enabled',
		'albums_per_page',
		'timeline_albums_granularity',
		'timeline_album_date_format_year',
		'timeline_album_date_format_month',
		'timeline_album_date_format_day',
		'title_bucket_mode',
		'title_bucket_prefix_length',
		// Feature 129: the album rights in the listings carry can_see_highlight (Q-129-36)
		// and can_cull (FR-129-21).
		'highlight_visibility',
		'culling_enabled',
		// Feature 133, FR-133-11: the album rights carry can_read_comments and can_comment.
		'comments_enabled',
		'comments_default',
		'comments_guest_enabled',
		'comments_guest_default',
	];

	/**
	 * Config keys whose change rewrites every `albums.bucket_key`
	 * (FR-092-13): they decide which value the key holds for root albums
	 * and the children of every parent without its own album sorting.
	 * Granularity, prefix length and order only change the read scheme:
	 * {@see self::ALBUM_LISTING_COARSE_FLUSH_CONFIGS} covers them.
	 */
	public const ALBUM_BUCKET_RECOMPUTE_CONFIGS = [
		'sorting_albums_col',
		'title_bucket_mode',
	];

	/**
	 * Config keys whose change rewrites every `photo_album.bucket_key`
	 * (FR-092-13); {@see \App\Jobs\RecomputeAllPhotoBucketsJob} flushes
	 * every cached photo listing once the keys are written.
	 */
	public const PHOTO_BUCKET_RECOMPUTE_CONFIGS = [
		'sorting_photos_col',
		'photo_title_bucket_mode',
	];

	/**
	 * Config keys whose change only changes the photo read scheme, its
	 * labels or the row order (FR-092-13): every cached photo listing is
	 * flushed, no key rewritten.
	 */
	public const PHOTO_LISTING_COARSE_FLUSH_CONFIGS = [
		'timeline_photos_granularity',
		'timeline_photo_date_format_year',
		'timeline_photo_date_format_month',
		'timeline_photo_date_format_day',
		'timeline_photo_date_format_hour',
		'timeline_photo_date_format_hour_multi_day',
		'photo_title_bucket_prefix_length',
		'sorting_photos_order',
		// Feature 129, FR-129-18: changes what every album serves; `num_photos`
		// counts rejects, so no stats recompute (Q-129-22).
		'rejected_photos_visibility',
		// Feature 129, FR-129-08: changes who receives the culling values (Q-129-32).
		'culling_visibility',
		// Feature 129, FR-129-21: turns the culling values and hiding on or off;
		// the automatic cover does not depend on it, so no stats recompute.
		'culling_enabled',
		// Feature 132, FR-132-18: the details tier sends `has_lightroom_edits` only while it is on.
		'lightroom_enabled',
		// Feature 138, FR-138-12: the details tier sends `has_c2pa` only while it is on.
		'c2pa_enabled',
		// Feature 140, FR-140-09: the details tier sends `watermark_tones` only while the light/dark choice is active.
		'watermark_enabled',
		'imagick',
		'watermark_auto_color',
		'watermark_photo_id_dark',
		// The details tier sends these fields, and the search matches them,
		// only while the viewer is shown them (`PhotoSearch::buildStrategyRegistry()`).
		'location_show',
		'location_show_public',
		'display_exif_data',
		'file_name_hidden',
	];

	/**
	 * Config keys whose change affects `TimelineAlbum`'s photo-listing
	 * cache with no per-photo event to hook (visibility/sort/access
	 * toggles read fresh on every request) - closes the coarse tag via
	 * {@see PhotoBucketsRecomputed} (T-066-20; no blanket config-change
	 * cache-flush mechanism existed for photo listings prior to this
	 * feature - {@see self::ALBUM_LISTING_COARSE_FLUSH_CONFIGS}/
	 * {@see AlbumListingCacheFlushRequested} is this const's own structural
	 * precedent, for album listings).
	 */
	public const TIMELINE_PHOTO_LISTING_COARSE_FLUSH_CONFIGS = [
		'hide_nsfw_in_timeline',
		'timeline_photos_order',
		'timeline_photos_granularity',
		'timeline_page_enabled',
		'timeline_photos_public',
	];

	/**
	 * Config keys whose change affects the Map's cache with no per-photo
	 * event to hook (visibility/sub-album-inclusion toggles read fresh on
	 * every request) - Feature 067's FR-067-24, mirroring
	 * {@see self::TIMELINE_PHOTO_LISTING_COARSE_FLUSH_CONFIGS}'s own
	 * precedent (itself mirroring {@see self::ALBUM_LISTING_COARSE_FLUSH_CONFIGS}/
	 * {@see \App\Events\AlbumListingCacheFlushRequested}, Q-053-05).
	 *
	 * `file_name_hidden` included: `QueryMapPhotos` blanks `titles[]` for
	 * guests only when it actually computes a response
	 * (`$hide_titles = ... && $user === null`) - the cache key it's stored
	 * under carries no `file_name_hidden` dimension, so a warm guest-scoped
	 * entry cached while the setting was off keeps serving real titles to
	 * guests after an admin turns it on, until TTL expiry (CWE-200). Flushing
	 * on change closes that window the same way the other three keys already
	 * close theirs.
	 */
	public const MAP_LISTING_COARSE_FLUSH_CONFIGS = [
		'hide_nsfw_in_map',
		'map_include_subalbums',
		'map_display',
		'map_display_public',
		'file_name_hidden',
	];

	/**
	 * Config keys only the v7 front end, or an endpoint only it calls, reads:
	 * they change nothing once v8 is served, so the settings page leaves
	 * them out.
	 */
	public const V7_CONFIGS = [
		// v8 never pages sub-albums: the v3 listing sends them all at once.
		'albums_pagination_ui_mode',
		'albums_infinite_scroll_threshold',
		// The v8 gallery header bar is transparent or plain.
		'gallery_header_bar_gradient',
		// Page size of `GET /Flow`; the v3 flow listing has no pages.
		'flow_max_items',
		// Page size of `GET /Timeline`; the v3 timeline loads by bucket.
		'timeline_photos_pagination_limit',
		// Labels of `GET /Timeline::dates`; v8 has the date scrubber formats.
		'timeline_quick_access_date_format_year',
		'timeline_quick_access_date_format_month',
		'timeline_quick_access_date_format_day',
		'timeline_quick_access_date_format_hour',
	];

	/**
	 * Fetch all the settings available in Lychee.
	 *
	 * @return Collection<int,ConfigCategoryResource>
	 */
	public function getAll(GetAllConfigsRequest $request, DockerVersionInfo $docker_info, SiteImages $site_images): Collection
	{
		$editable_configs = ConfigCategory::with([
			'configs' => fn ($query) => $query
				->when(config('features.hide-lychee-SE', false) === true, fn ($q) => $q->where('cat', '!=', 'lychee SE'))
				->when($request->configs()->getValueAsInt('owner_id') !== Auth::id(), fn ($q) => $q->where('key', '!=', 'license_key'))
				->when(
					config('features.enable-caching') === false,
					fn ($q) => $q->where(fn ($q2) => $q2->where('cat', '!=', 'Mod Cache'))
				)
				->when($docker_info->isDocker(), fn ($q) => $q->where('not_on_docker', '!=', true))
				->when(!$request->verify()->is_supporter() && !$request->configs()->getValueAsBool('enable_se_preview'), fn ($q) => $q->where('level', '=', 0))
				->when(!$request->verify()->is_pro(), fn ($q) => $q->where('level', '<', 2))
				->when(config('features.webshop') === false, fn ($q) => $q->where('key', 'NOT LIKE', 'webshop_%'))
				->when(config('features.ai-vision') === false, fn ($q) => $q->where('key', 'NOT LIKE', 'ai_vision_%'))
				->when(config('features.v8') === true, fn ($q) => $q->whereNotIn('key', self::V7_CONFIGS)),
		])->orderBy('order', 'asc')->get();

		return $editable_configs->filter(fn ($cat) => $cat->configs->isNotEmpty())->values()->map(fn (ConfigCategory $cat): ConfigCategoryResource => new ConfigCategoryResource($cat, $site_images));
	}

	/**
	 * Set a limited number of configurations with the new values.
	 *
	 * @return Collection<int,ConfigCategoryResource>
	 */
	public function setConfigs(SetConfigsRequest $request, DockerVersionInfo $docker_info, SiteImages $site_images): Collection
	{
		$configs = $request->editable_configs;

		// Feature 146 (FR-146-11): the update runs under the lock of the site image key rows.
		$old_site_images = DB::transaction(function () use ($configs, $site_images): array {
			$old_values = $site_images->lock();
			$site_images->rejectMissingFiles($configs->pluck('value', 'key')->all(), $old_values);
			$this->updateConfigs($configs);

			return $old_values;
		});

		// Before any dispatch: a job running on the sync queue must read the
		// new values.
		$request->configs()->invalidateCache();

		AlbumListingCacheFlushRequested::dispatchIf($configs->pluck('key')->intersect(self::ALBUM_LISTING_COARSE_FLUSH_CONFIGS)->isNotEmpty());
		RecomputeAllAlbumBucketsJob::dispatchIf($configs->pluck('key')->intersect(self::ALBUM_BUCKET_RECOMPUTE_CONFIGS)->isNotEmpty());
		RecomputeAllPhotoBucketsJob::dispatchIf($configs->pluck('key')->intersect(self::PHOTO_BUCKET_RECOMPUTE_CONFIGS)->isNotEmpty());
		PhotoListingCacheFlushRequested::dispatchIf($configs->pluck('key')->intersect(self::PHOTO_LISTING_COARSE_FLUSH_CONFIGS)->isNotEmpty());
		PhotoBucketsRecomputed::dispatchIf($configs->pluck('key')->intersect(self::TIMELINE_PHOTO_LISTING_COARSE_FLUSH_CONFIGS)->isNotEmpty(), ['timeline']);
		MapListingCacheFlushRequested::dispatchIf($configs->pluck('key')->intersect(self::MAP_LISTING_COARSE_FLUSH_CONFIGS)->isNotEmpty());

		TaggedRouteCacheUpdated::dispatch(CacheTag::SETTINGS);

		$site_images->release($old_site_images);

		return $this->getAll($request, $docker_info, $site_images);
	}

	/**
	 * @param Collection<int,EditableConfigResource> $configs
	 */
	private function updateConfigs(Collection $configs): void
	{
		$write_only_keys = Configs::query()->where('type_range', '=', ConfigType::PASSWORD->value)->pluck('key')->all();

		// First we take care of all the non-write-only configurations.
		[$write_only_configs, $regular_configs] = $configs->partition(fn ($config): bool => in_array($config->key, $write_only_keys, true));
		$regular_configs->each(fn ($config) => Configs::query()->where('key', $config->key)->update(['value' => $config->value ?? '']));

		// Then we handle the write-only configurations
		// We clear the ones that needs clearing and hash the non-empty ones.
		// An empty value reaches us as null (ConvertEmptyStringsToNull).
		[$empty_write_only_configs, $non_empty_write_only_configs] = $write_only_configs->partition(fn ($config): bool => ($config->value ?? '') === '');
		$empty_write_only_configs->each(fn ($config) => Configs::query()->where('key', $config->key)->update(['value' => '']));
		$non_empty_write_only_configs->each(fn ($config) => Configs::query()->where('key', $config->key)->update(['value' => Hash::make($config->value)]));
	}

	/**
	 * Give the list of available languages.
	 *
	 * @return string[]
	 */
	public function getLanguages(GetAllConfigsRequest $request): array
	{
		return collect(config()->array('app.supported_locale'))->filter(fn ($value, $key): bool => !str_contains($value, 'json'))->values()->toArray();
	}

	/**
	 * Takes the js input text and puts it into `dist/custom.js`.
	 * This allows admins to actually execute custom js code on their
	 * Lychee-Laravel installation.
	 *
	 * @throws InsufficientFilesystemPermissions
	 */
	public function setJS(SetJSSettingRequest $request): void
	{
		$js = $request->js;
		if (Storage::disk(FileSystem::DIST)->put('custom.js', $js) === false) {
			// We do not test this part as this would require to change the access rights of the file
			if (Storage::disk(FileSystem::DIST)->get('custom.js') !== $js) {
				throw new InsufficientFilesystemPermissions('Could not save JS');
			}
		}
	}

	/**
	 * Takes the css input text and put it into `dist/user.css`.
	 * This allows admins to actually personalize the look of their
	 * installation.
	 *
	 * @throws InsufficientFilesystemPermissions
	 */
	public function setCSS(SetCSSSettingRequest $request): void
	{
		$css = $request->css;
		if (Storage::disk(FileSystem::DIST)->put('user.css', $css) === false) {
			// We do not test this part as this would require to change the access rights of the file
			if (Storage::disk(FileSystem::DIST)->get('user.css') !== $css) {
				throw new InsufficientFilesystemPermissions('Could not save CSS');
			}
		}
	}

	/**
	 * Return the necessary information to configure the settings page.
	 */
	public function getConfig(GetAllConfigsRequest $request): SettingsConfig
	{
		return new SettingsConfig();
	}
}
