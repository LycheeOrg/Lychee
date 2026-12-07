<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Collections;

use App\Http\Resources\Models\PhotoResource;
use App\Http\Resources\Models\TrackResource;
use App\Http\Resources\Traits\HasPrepPhotoCollection;
use App\Models\Track;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Resource returned when querying for pictures on the map.
 */
#[TypeScript()]
class PositionDataResource extends Data
{
	use HasPrepPhotoCollection;

	public ?string $id;
	public ?string $title;
	public ?string $track_url;
	/** @var TrackResource[] */
	#[LiteralTypeScriptType('App.Http.Resources.Models.TrackResource[]')]
	public array $tracks;
	/** @var ?Collection<int,PhotoResource> */
	#[LiteralTypeScriptType('App.Http.Resources.Models.PhotoResource[]')]
	public ?Collection $photos;

	/**
	 * @param string|null                       $album_id      the album ID; `null` for root album
	 * @param string|null                       $title         the album title
	 * @param Collection<int,\App\Models\Photo> $photos        the collection of photos with position data to be shown on map
	 * @param string|null                       $track_url     the URL of the album's primary track (back-compat, FR-055-09)
	 * @param Collection<int,Track>             $tracks        all of the album's tracks, empty when there is no album
	 * @param bool                              $shows_culling the viewer is a curator of the album (Feature 129, Q-129-29)
	 */
	public function __construct(
		?string $album_id,
		?string $title,
		Collection $photos,
		?string $track_url,
		Collection $tracks,
		bool $shows_culling = false,
	) {
		$this->id = $album_id;
		$this->title = $title;
		$this->track_url = $track_url;
		$this->tracks = $tracks->map(fn (Track $track) => new TrackResource($track))->all();
		$this->photos = $this->toPhotoResources(
			photos: $photos,
			album_id: $album_id,
			should_downgrade: $this->resolveDowngradeMap($photos),
			shows_culling: $shows_culling,
		);
	}
}
