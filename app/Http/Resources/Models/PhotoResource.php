<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Models;

use App\DTO\PhotoAlbumRow;
use App\Enum\ColourLabel;
use App\Enum\CullStatus;
use App\Enum\LicenseType;
use App\Http\Resources\Models\Utils\PreComputedPhotoData;
use App\Http\Resources\Models\Utils\PreformattedPhotoData;
use App\Http\Resources\Models\Utils\TimelineData;
use App\Http\Resources\Tags\PhotoTagResource;
use App\Models\Photo;
use App\Policies\PhotoPolicy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class PhotoResource extends Data
{
	public string $id;
	public ?string $album_id;
	public string $checksum;
	public string $created_at;
	public string $description;
	public bool $is_highlighted;
	// Feature 132, FR-132-18: filled by v8 from the details tier; v2 never computes it.
	public bool $has_lightroom_edit = false;
	// Feature 138 (FR-138-12): set by v8 from the details tier, never computed here.
	public bool $has_c2pa = false;
	public LicenseType $license;
	public ?string $live_photo_checksum;
	public ?string $live_photo_content_id;
	public ?string $live_photo_url;
	public string $original_checksum;
	public SizeVariantsResouce $size_variants;
	/** @var PhotoTagResource[] */
	#[LiteralTypeScriptType('App.Http.Resources.Tags.PhotoTagResource[]')]
	public array $tags;
	public ?string $taken_at;
	public ?string $taken_at_orig_tz;
	public string $title;
	public string $mime_type;
	public string $updated_at;
	public ?string $next_photo_id;
	public ?string $previous_photo_id;
	public PreformattedPhotoData $preformatted;
	public PreComputedPhotoData $precomputed;
	public ?TimelineData $timeline = null;
	public ?ColourPaletteResource $palette = null;
	public ?PanoramaResource $panorama = null;

	private readonly Carbon $timeline_data_carbon;

	public ?PhotoStatisticsResource $statistics = null;
	public ?PhotoRatingResource $rating = null;
	public int $face_count;
	public bool $is_validated;
	public int|Optional $owner_id;
	// Feature 129, FR-129-08: the album row's values for curators, null otherwise.
	public ?CullStatus $cull_status;
	public ?ColourLabel $colour_label;

	/**
	 * @param PhotoAlbumRow|null $album_row     the photo's row in the regular album `$album_id`, read by
	 *                                          the producer (`AlbumRowValues::of()`, Feature 129, Q-129-30)
	 * @param bool               $shows_culling the viewer receives that album's culling values
	 *                                          (`AlbumPolicy::CAN_SEE_CULLING`), decided by the producer
	 *                                          (Q-129-29); off by default
	 */
	public function __construct(
		Photo $photo,
		?string $album_id,
		bool $should_downgrade_size_variants,
		bool $is_smart_album = false,
		?PhotoAlbumRow $album_row = null,
		bool $shows_culling = false,
	) {
		$this->id = $photo->id;
		$this->album_id = $album_id;
		$this->checksum = $photo->checksum;
		$this->created_at = $photo->created_at->toIso8601String();
		$this->description = $photo->description ?? '';
		// Feature 129, FR-129-01/09: the album row's highlight, else the derived value.
		$this->is_highlighted = $album_row->is_highlighted ?? $photo->is_highlighted;
		$this->cull_status = $shows_culling ? $album_row?->cull_status : null;
		$this->colour_label = $shows_culling ? $album_row?->colour_label : null;
		$this->is_validated = $photo->is_validated;
		$this->license = $photo->license;
		$this->live_photo_checksum = $photo->live_photo_checksum;
		$this->live_photo_content_id = $photo->live_photo_content_id;
		// The live video is part of the original: only for full-photo access (Feature 121, FR-121-01, ADR-121-01).
		$this->live_photo_url = $should_downgrade_size_variants ? null : $photo->live_photo_url;
		$this->original_checksum = $photo->original_checksum;
		$this->size_variants = new SizeVariantsResouce($photo, $should_downgrade_size_variants);
		$this->tags = $photo->tags->map(fn ($tag): PhotoTagResource => new PhotoTagResource($tag->id, $tag->name))->all();
		$this->taken_at = $photo->taken_at?->toIso8601String();
		$this->taken_at_orig_tz = $photo->taken_at_orig_tz;
		$this->title = (request()->configs()->getValueAsBool('file_name_hidden') && Auth::guest()) ? '' : $photo->title;
		$this->mime_type = $photo->mime_type;
		$this->updated_at = $photo->updated_at->toIso8601String();
		$this->next_photo_id = null;
		$this->previous_photo_id = null;
		$this->face_count = $photo->face_count;
		// Only needed for a smart album: unlike a regular Album/TagAlbum/
		// PersonAlbum, its photos are no longer guaranteed all-owned-by-
		// viewer once `SA_override_visibility` surfaces other users' photos
		// too, so the frontend needs this to decide whether to show
		// photo-editing UI (see `PhotoPanel.vue`'s `canEditCurrentPhoto`).
		$this->owner_id = $is_smart_album ? $photo->owner_id : Optional::create();
		$include_exif_data = request()->configs()->getValueAsBool('display_exif_data');
		$this->preformatted = new PreformattedPhotoData($photo, $include_exif_data, $this->size_variants->original);
		$this->precomputed = new PreComputedPhotoData($photo, $include_exif_data, $this->live_photo_url !== null);
		$this->palette = ColourPaletteResource::fromModel($photo->palette);
		$this->panorama = PanoramaResource::fromPhoto($photo);

		$this->timeline_data_carbon = $photo->taken_at ?? $photo->created_at;

		if (request()->configs()->getValueAsBool('metrics_enabled') && Gate::check(PhotoPolicy::CAN_READ_METRICS, [Photo::class, $photo])) {
			$this->statistics = PhotoStatisticsResource::fromModel($photo->statistics);
		}

		if (request()->configs()->getValueAsBool('rating_enabled') &&
			Gate::check(PhotoPolicy::CAN_READ_RATINGS, [Photo::class, $photo])) {
			$this->rating = PhotoRatingResource::fromModel(
				$photo->statistics,
				$photo->rating,
				request()->configs(),
			);
		}
	}

	/**
	 * Accessors to the Carbon instances.
	 */
	public function timeline_date_carbon(): Carbon
	{
		return $this->timeline_data_carbon;
	}
}
