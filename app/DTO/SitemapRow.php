<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * An album listed in the sitemap, as read and cached by
 * {@link \App\Actions\Sitemap\ListSitemapAlbums} (Feature 117, NFR-117-01, NFR-117-02).
 */
final readonly class SitemapRow
{
	/**
	 * @param string      $id           album ID
	 * @param string|null $slug         `base_albums.slug`
	 * @param string|null $updated_at   `base_albums.updated_at` as stored (UTC)
	 * @param string|null $max_taken_at `albums.max_taken_at` as stored (UTC)
	 */
	public function __construct(
		public string $id,
		public ?string $slug,
		public ?string $updated_at,
		public ?string $max_taken_at,
	) {
	}

	/**
	 * How the album is addressed in its URL: its slug when it has one, its ID otherwise (FR-117-06).
	 */
	public function key(): string
	{
		return $this->slug !== null && $this->slug !== '' ? $this->slug : $this->id;
	}
}
