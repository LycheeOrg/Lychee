<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use App\Assets\ProtectedPhoto;
use App\Enum\SizeVariantType;
use App\Models\Photo;
use App\Repositories\ConfigManager;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class SizeVariantsResouce extends Data
{
	public ?SizeVariantResource $raw;
	public ?SizeVariantResource $original;
	public ?SizeVariantResource $medium2x;
	public ?SizeVariantResource $medium;
	public ?SizeVariantResource $small2x;
	public ?SizeVariantResource $small;
	public ?SizeVariantResource $thumb2x;
	public ?SizeVariantResource $thumb;
	public ?SizeVariantResource $placeholder;
	// The video of a live photo (Feature 137, FR-137-10): part of the original, so only for a viewer with full-photo access (Feature 121, FR-121-01).
	public ?SizeVariantResource $live;

	public function __construct(Photo $photo, bool $should_downgrade)
	{
		$size_variants = $photo->relationLoaded('size_variants') ? $photo->size_variants : null;
		// Protected for the viewer: no original, and on v8 no readable path (Feature 121, FR-121-04, FR-121-08 C1).
		$downgrade = ProtectedPhoto::isProtected($should_downgrade, $photo->isVideo(), $size_variants?->hasMedium() === true);

		$is_raw_download_enabled = resolve(ConfigManager::class)->getValueAsBool('raw_download_enabled');
		$raw = !$is_raw_download_enabled ? null : $size_variants?->getSizeVariant(SizeVariantType::RAW);

		$original = $size_variants?->getSizeVariant(SizeVariantType::ORIGINAL);
		$medium = $size_variants?->getSizeVariant(SizeVariantType::MEDIUM);
		$medium2x = $size_variants?->getSizeVariant(SizeVariantType::MEDIUM2X);
		$small = $size_variants?->getSizeVariant(SizeVariantType::SMALL);
		$small2x = $size_variants?->getSizeVariant(SizeVariantType::SMALL2X);
		$thumb = $size_variants?->getSizeVariant(SizeVariantType::THUMB);
		$thumb2x = $size_variants?->getSizeVariant(SizeVariantType::THUMB2X);
		$placeholder = $size_variants?->getSizeVariant(SizeVariantType::PLACEHOLDER);

		$this->medium = $medium?->toDataResource(is_protected: $downgrade);
		$this->medium2x = $medium2x?->toDataResource(is_protected: $downgrade);
		$this->raw = $raw?->toDataResource(true); // ALWAYS downgrade the raw file: we do not expose the url.
		$this->original = $original?->toDataResource($downgrade);
		$this->small = $small?->toDataResource(is_protected: $downgrade);
		$this->small2x = $small2x?->toDataResource(is_protected: $downgrade);
		$this->thumb = $thumb?->toDataResource(is_protected: $downgrade);
		$this->thumb2x = $thumb2x?->toDataResource(is_protected: $downgrade);
		$this->placeholder = $placeholder?->toDataResource();
		$this->live = $should_downgrade ? null : $size_variants?->getLive()?->toDataResource();
	}
}
