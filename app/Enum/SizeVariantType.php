<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

/**
 * Enum SizeVariantType.
 *
 * We use int because SizeVariants are stored as int in the database.
 */
enum SizeVariantType: int
{
	case RAW = 0;
	case ORIGINAL = 1;
	case MEDIUM2X = 2;
	case MEDIUM = 3;
	case SMALL2X = 4;
	case SMALL = 5;
	case THUMB2X = 6;
	case THUMB = 7;
	case PLACEHOLDER = 8;
	// The video of a live photo (Feature 137): a file of its own, never generated, watermarked, sold or rotated.
	case LIVE = 9;

	/**
	 * Given a sizeVariantType return the associated name.
	 */
	public function name(): string
	{
		return match ($this) {
			self::RAW => 'raw',
			self::PLACEHOLDER => 'placeholder',
			self::THUMB => 'thumb',
			self::THUMB2X => 'thumb2x',
			self::SMALL => 'small',
			self::SMALL2X => 'small2x',
			self::MEDIUM => 'medium',
			self::MEDIUM2X => 'medium2x',
			self::ORIGINAL => 'original',
			self::LIVE => 'live',
		};
	}

	/**
	 * Given a sizeVariantType return the localized name.
	 */
	public function localization(): string
	{
		return match ($this) {
			self::RAW => __('gallery.raw'),
			self::PLACEHOLDER => __('gallery.placeholder'),
			self::THUMB => __('gallery.thumb'),
			self::THUMB2X => __('gallery.thumb_hidpi'),
			self::SMALL => __('gallery.small'),
			self::SMALL2X => __('gallery.small_hidpi'),
			self::MEDIUM => __('gallery.medium'),
			self::MEDIUM2X => __('gallery.medium_hidpi'),
			self::ORIGINAL => __('gallery.original'),
			self::LIVE => __('gallery.live_video'),
		};
	}

	/**
	 * The next-smaller thumbnail-class type to try when this one is
	 * unavailable (no DB row at all, or its file is missing on disk) — the
	 * single source of truth for the Feature 056 asset endpoint's fallback
	 * chain, shared by {@see \App\Http\Requests\Photo\GetPhotoAssetRequest}
	 * (no DB row for the originally requested type) and
	 * {@see \App\Http\Controllers\Gallery\PhotoAssetController} (DB row
	 * exists but the file itself is missing). `null` means there is nothing
	 * smaller left to try.
	 */
	public function fallbackType(): ?self
	{
		return match ($this) {
			self::SMALL2X => self::SMALL,
			self::SMALL => self::THUMB,
			self::THUMB2X => self::THUMB,
			default => null,
		};
	}
}