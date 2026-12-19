<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Insights;

use App\DTO\Insights\InsightsPeriod;
use App\Enum\InsightsPeriodType;
use App\Http\Requests\BaseApiRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Request for `GET /api/v3/Insights/public` (Feature 135, API-135-01).
 *
 * Open to guests and logged-in users while `insights_public` is on
 * (FR-135-01). Guests cannot choose the period: they may only ask for the
 * Library period (FR-135-06).
 */
class GetPublicInsightsRequest extends BaseApiRequest
{
	public protected(set) InsightsPeriod $period;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return $this->configs()->getValueAsBool('insights_public');
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		$periods = Auth::check() ? InsightsPeriodType::cases() : [InsightsPeriodType::LIBRARY];

		return [
			GetInsightsRequest::PERIOD_ATTRIBUTE => ['required', Rule::enum(InsightsPeriodType::class)->only($periods)],
			GetInsightsRequest::YEAR_ATTRIBUTE => ['required_if:' . GetInsightsRequest::PERIOD_ATTRIBUTE . ',' . InsightsPeriodType::YEAR->value, 'integer', 'between:1000,9999'],
			GetInsightsRequest::FROM_ATTRIBUTE => ['required_if:' . GetInsightsRequest::PERIOD_ATTRIBUTE . ',' . InsightsPeriodType::RANGE->value, 'date_format:Y-m-d'],
			GetInsightsRequest::TO_ATTRIBUTE => ['required_if:' . GetInsightsRequest::PERIOD_ATTRIBUTE . ',' . InsightsPeriodType::RANGE->value, 'date_format:Y-m-d', 'after_or_equal:' . GetInsightsRequest::FROM_ATTRIBUTE],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->period = match (InsightsPeriodType::from($values[GetInsightsRequest::PERIOD_ATTRIBUTE])) {
			InsightsPeriodType::LIBRARY => InsightsPeriod::library(),
			InsightsPeriodType::YEAR => InsightsPeriod::year(intval($values[GetInsightsRequest::YEAR_ATTRIBUTE])),
			InsightsPeriodType::RANGE => InsightsPeriod::range($values[GetInsightsRequest::FROM_ATTRIBUTE], $values[GetInsightsRequest::TO_ATTRIBUTE]),
		};
	}
}
