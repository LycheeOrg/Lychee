<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Insights\Helpers;

use App\Actions\Insights\PhotoRow;
use App\Enum\DeviceCategory;
use App\Http\Resources\Insights\DeviceEntryData;

/**
 * Counts of one device, manufacturer or lens within one category
 * (Feature 085, FR-085-12). `name` null means unknown.
 */
final class DeviceEntryTally
{
	private int $all = 0;
	private int $photos = 0;
	private int $videos = 0;
	private int $highlighted = 0;
	private int $located = 0;
	private int $with_people = 0;

	public function __construct(
		private readonly ?string $name,
		private readonly DeviceCategory $category,
	) {
	}

	public function add(PhotoRow $row): void
	{
		$this->all++;
		$this->photos += intval($row->is_image);
		$this->videos += intval($row->is_video);
		$this->highlighted += intval($row->is_highlighted);
		$this->located += intval($row->is_located);
		$this->with_people += intval($row->face_count > 0);
	}

	public function toData(): DeviceEntryData
	{
		return new DeviceEntryData(
			name: $this->name,
			category: $this->category,
			all: $this->all,
			photos: $this->photos,
			videos: $this->videos,
			highlighted: $this->highlighted,
			located: $this->located,
			with_people: $this->with_people,
		);
	}
}
