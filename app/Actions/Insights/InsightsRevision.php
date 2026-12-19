<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Insights;

use App\Constants\AccessPermissionConstants as APC;
use App\DTO\Insights\InsightsScope;
use App\Repositories\ConfigManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Fingerprint of a scope's library (Feature 085, NFR-085-06, ADR-085-03):
 * count and latest `updated_at` of its photos and of its albums (regular
 * albums: tag albums never change a scope's photos). Any upload,
 * edit or deletion yields a new value.
 *
 * The public scope also fingerprints the public permissions and the
 * settings that hide rejects from guests, so publishing or hiding an album
 * yields a new value (Feature 135, NFR-135-02).
 */
class InsightsRevision
{
	public function __construct(
		private readonly ConfigManager $config_manager,
	) {
	}

	public function of(InsightsScope $scope): string
	{
		$parts = [
			self::fingerprint(InsightsScopeQuery::photos(DB::table('photos'), $scope), 'photos'),
			self::fingerprint(InsightsScopeQuery::albums(DB::table('albums')->join('base_albums', 'base_albums.id', '=', 'albums.id'), $scope), 'base_albums'),
		];
		if ($scope->isPublic()) {
			$parts[] = self::fingerprint(DB::table(APC::ACCESS_PERMISSIONS)->whereNull(APC::USER_ID)->whereNull(APC::USER_GROUP_ID), APC::ACCESS_PERMISSIONS);
			$parts[] = $this->config_manager->getValueAsString('culling_enabled') . $this->config_manager->getValueAsString('rejected_photos_visibility');
		}

		return implode('|', $parts);
	}

	private static function fingerprint(Builder $query, string $table): string
	{
		$row = $query->selectRaw('COUNT(*) AS total, MAX(' . $table . '.updated_at) AS latest')->first();

		return ($row->total ?? 0) . '@' . ($row->latest ?? '');
	}
}
