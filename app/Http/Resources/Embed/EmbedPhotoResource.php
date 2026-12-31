<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Embed;

use App\Assets\Helpers;
use App\Http\Resources\Models\SizeVariantsResouce;
use App\Models\Photo;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Resource for embedding photo data on external websites.
 *
 * Provides photo information including all size variants and EXIF data
 * needed for displaying photos in embedded galleries.
 */
#[TypeScript()]
class EmbedPhotoResource extends Data
{
	public string $id;
	public ?string $title;
	public ?string $description;
	public bool $is_video;
	public ?string $duration;
	public SizeVariantsResouce $size_variants;
	/** @var array<string, string|null> */
	public array $exif;

	public function __construct(Photo $photo, bool $should_downgrade)
	{
		$this->id = $photo->id;
		$this->title = $photo->title;
		$this->description = $photo->description;
		$this->is_video = $photo->isVideo();

		// Reuse existing SizeVariantsResouce instead of duplicating logic
		// Pass null for album since embeds are always public
		$this->size_variants = new SizeVariantsResouce($photo, $should_downgrade);

		// The embed widget is an anonymous front-end: it follows the gallery's EXIF settings.
		// `exif_disabled_for_all` hides the whole details panel, `display_exif_data` only the
		// camera data, not the capture date. No location or GPS data is ever exposed here.
		$is_details_shown = !request()->configs()->getValueAsBool('exif_disabled_for_all');
		$is_exif_shown = $is_details_shown && request()->configs()->getValueAsBool('display_exif_data');

		$this->duration = $is_exif_shown && $photo->duration !== null
			? app(Helpers::class)->secondsToHMS(intval($photo->duration))
			: null;

		// Simplified EXIF data for embeds
		$this->exif = [
			'make' => $is_exif_shown ? $photo->make : null,
			'model' => $is_exif_shown ? $photo->model : null,
			'lens' => $is_exif_shown ? $photo->lens : null,
			'iso' => $is_exif_shown ? $photo->iso : null,
			'aperture' => $is_exif_shown ? $photo->aperture : null,
			'shutter' => $is_exif_shown ? $photo->shutter : null,
			'focal' => $is_exif_shown ? $photo->focal : null,
			'taken_at' => $is_details_shown ? $photo->taken_at?->toIso8601String() : null,
		];
	}

	/**
	 * Create resource from Photo model.
	 *
	 * @param Photo $photo            The photo model
	 * @param bool  $should_downgrade Whether to downgrade image quality for size variants
	 */
	public static function fromModel(Photo $photo, bool $should_downgrade): self
	{
		return new self($photo, $should_downgrade);
	}
}
