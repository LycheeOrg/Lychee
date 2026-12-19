<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers;

use App\Actions\Insights\CachedInsights;
use App\Actions\Insights\ResolveInsightsThumbs;
use App\DTO\Insights\InsightsScope;
use App\Http\Requests\Insights\GetInsightsRequest;
use App\Http\Requests\Insights\GetPublicInsightsRequest;
use App\Http\Resources\Insights\InsightsResource;
use App\Repositories\ConfigManager;
use Illuminate\Routing\Controller;

/**
 * Serves `GET /api/v3/Insights` (Feature 085): library insights for one
 * owner or the whole instance over a period; and `GET /api/v3/Insights/public`
 * (Feature 135): insights over the photos a guest can find.
 */
class InsightsController extends Controller
{
	public function index(GetInsightsRequest $request, CachedInsights $insights_cache, ResolveInsightsThumbs $thumbs): InsightsResource
	{
		$insights = $insights_cache->get($request->scope(), $request->period);
		self::applyThresholds($insights, $request->configs());
		$thumbs->apply($insights->time_span);

		return $insights;
	}

	/**
	 * Thumbnails only for photos the viewer can open now (FR-135-07).
	 */
	public function publicGallery(GetPublicInsightsRequest $request, CachedInsights $insights_cache, ResolveInsightsThumbs $thumbs): InsightsResource
	{
		$insights = $insights_cache->get(InsightsScope::publicGallery(), $request->period);
		self::applyThresholds($insights, $request->configs());
		$thumbs->apply($insights->time_span, visible_only: true);

		return $insights;
	}

	private static function applyThresholds(InsightsResource $insights, ConfigManager $configs): void
	{
		$insights->calendar->low = $configs->getValueAsInt('low_number_of_shoots_per_day');
		$insights->calendar->medium = $configs->getValueAsInt('medium_number_of_shoots_per_day');
		$insights->calendar->high = $configs->getValueAsInt('high_number_of_shoots_per_day');
	}
}
