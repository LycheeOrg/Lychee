<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO;

use App\Assets\DbBool;
use App\Enum\ColourLabel;
use App\Enum\CullStatus;

/**
 * The per-album values of a photo, its `photo_album` row (Feature 129,
 * ADR-129-01): highlight, cull status and colour label. The defaults are
 * those of a new row.
 */
final readonly class PhotoAlbumRow
{
	public function __construct(
		public bool $is_highlighted = false,
		public CullStatus $cull_status = CullStatus::UNFLAGGED,
		public ?ColourLabel $colour_label = null,
	) {
	}

	/**
	 * @param object{is_highlighted:mixed,cull_status:mixed,colour_label:string|null} $row a `photo_album` row as the query builder returns it
	 */
	public static function fromDb(object $row): self
	{
		return new self(
			is_highlighted: DbBool::parse($row->is_highlighted),
			cull_status: CullStatus::from(intval($row->cull_status)),
			colour_label: ColourLabel::tryFrom($row->colour_label ?? ''),
		);
	}

	/**
	 * The columns to write.
	 *
	 * @return array{is_highlighted:bool,cull_status:int,colour_label:string|null}
	 */
	public function toColumns(): array
	{
		return [
			'is_highlighted' => $this->is_highlighted,
			'cull_status' => $this->cull_status->value,
			'colour_label' => $this->colour_label?->value,
		];
	}
}
