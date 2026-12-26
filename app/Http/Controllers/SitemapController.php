<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers;

use App\Actions\Sitemap\ListSitemapAlbums;
use App\Actions\Sitemap\ListSitemapPhotos;
use App\Actions\Sitemap\SitemapEntries;
use App\Actions\Sitemap\SitemapImages;
use App\DTO\SitemapPhotoRow;
use App\Repositories\ConfigManager;
use App\Services\GalleryLockState;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * `GET /sitemap.xml` (Feature 117, API-117-01, ADR-117-01).
 *
 * 404 while the sitemap is off, login is required or a gallery password is
 * set. Otherwise the guest-browsable albums, and their photos if asked for
 * (Feature 141), rendered by the `sitemap` view against the current root URL
 * from cached rows.
 */
class SitemapController extends Controller
{
	/** Crawlers and proxies may reuse the document for an hour. */
	public const MAX_AGE = 3600;

	/**
	 * @throws NotFoundHttpException
	 */
	public function __invoke(
		GalleryLockState $gallery_lock,
		ConfigManager $config_manager,
		ListSitemapAlbums $list_sitemap_albums,
		ListSitemapPhotos $list_sitemap_photos,
		SitemapImages $sitemap_images,
		SitemapEntries $sitemap_entries,
	): Response {
		if (!$gallery_lock->isSitemapEnabled()) {
			throw new NotFoundHttpException();
		}

		$root_only = $config_manager->getValueAsBool('sitemap_root_only');
		$hide_nsfw = $config_manager->getValueAsBool('hide_nsfw_in_sitemap');
		$rows = $list_sitemap_albums->do($root_only, $hide_nsfw);
		$entries = $sitemap_entries->build(
			route('gallery'),
			fn (string $album): string => route('gallery', ['albumId' => $album]),
			$rows,
			time(),
		);

		if ($config_manager->getValueAsBool('sitemap_photos')) {
			$with_images = $sitemap_images->isEnabled();
			$watermarked = $with_images && $sitemap_images->isWatermarked();
			$entries = array_merge($entries, $sitemap_entries->photos(
				fn (string $album, string $photo): string => route('gallery', ['albumId' => $album, 'photoId' => $photo]),
				fn (SitemapPhotoRow $row): ?string => $with_images ? $sitemap_images->url($row) : null,
				$list_sitemap_photos->do($rows, $root_only, $hide_nsfw, $with_images, $watermarked),
			));
		}

		return response()->view('sitemap', ['entries' => $entries], 200, [
			'Content-Type' => 'application/xml; charset=UTF-8',
			'Cache-Control' => 'public, max-age=' . self::MAX_AGE,
		]);
	}
}
