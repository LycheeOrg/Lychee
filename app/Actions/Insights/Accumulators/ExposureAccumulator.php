<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Insights\Accumulators;

use App\Actions\Insights\Helpers\Distribution;
use App\Actions\Insights\PhotoRow;
use App\Http\Resources\Insights\DistributionData;
use App\Http\Resources\Insights\ExposureData;

/**
 * Exposure distributions (Feature 085, FR-085-13).
 *
 * ISO, focal length, shutter time and aperture are read from every item that
 * is not a video; video lengths from videos, rounded to whole seconds.
 */
final class ExposureAccumulator
{
	private readonly Distribution $iso;
	private readonly Distribution $focal;
	private readonly Distribution $shutter;
	private readonly Distribution $aperture;
	private readonly Distribution $video_length;
	private float $total_video_duration = 0.0;

	public function __construct()
	{
		$this->iso = new Distribution();
		$this->focal = new Distribution();
		$this->shutter = new Distribution();
		$this->aperture = new Distribution();
		$this->video_length = new Distribution();
	}

	public function add(PhotoRow $row): void
	{
		if ($row->is_video) {
			$this->addVideo($row);

			return;
		}

		$this->iso->add($row->iso);
		$this->focal->add($row->focal);
		$this->shutter->add($row->shutter);
		$this->aperture->add($row->aperture);
	}

	public function toExposure(): ExposureData
	{
		return new ExposureData(
			iso: DistributionData::fromSummary($this->iso->summarise()),
			focal: DistributionData::fromSummary($this->focal->summarise()),
			shutter: DistributionData::fromSummary($this->shutter->summarise()),
			aperture: DistributionData::fromSummary($this->aperture->summarise()),
			video_length: DistributionData::fromSummary($this->video_length->summarise()),
			total_video_duration: $this->total_video_duration,
		);
	}

	private function addVideo(PhotoRow $row): void
	{
		$duration = $row->duration;
		$this->video_length->add($duration === null ? null : round($duration));
		$this->total_video_duration += $duration ?? 0.0;
	}
}
