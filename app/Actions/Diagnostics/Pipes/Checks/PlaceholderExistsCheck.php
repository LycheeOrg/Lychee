<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Diagnostics\Pipes\Checks;

use App\Contracts\DiagnosticPipe;
use App\DTO\DiagnosticData;
use App\Enum\SizeVariantType;
use App\Image\SizeVariantDimensionHelpers;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Check if there are placeholders that can be generated or encoded.
 */
readonly class PlaceholderExistsCheck implements DiagnosticPipe
{
	public const INFO_MSG_MISSING = 'Found %d placeholders that could be generated.';
	public const INFO_LINE_MISSING = 'You can use `php artisan lychee:generate_thumbs placeholder %d` to generate them.';
	public const INFO_MSG_UNENCODED = 'Found %d placeholder images that have not been encoded.';
	public const INFO_LINE_UNENCODED = 'You can use `php artisan lychee:encode_placeholders %d` to encode them.';

	public function __construct(
		private SizeVariantDimensionHelpers $sv_helpers,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function handle(array &$data, \Closure $next): array
	{
		// Size variant reads filter on `version` (Feature 134): skipped until it is migrated, which the migration check reports.
		if (!Schema::hasTable('configs') || !Schema::hasTable('size_variants') || !Schema::hasColumn('size_variants', 'version')) {
			// @codeCoverageIgnoreStart
			return $next($data);
			// @codeCoverageIgnoreEnd
		}

		if (!$this->sv_helpers->isEnabledByConfiguration(SizeVariantType::PLACEHOLDER)) {
			// @codeCoverageIgnoreStart
			return $next($data);
			// @codeCoverageIgnoreEnd
		}

		/** @var object{num_placeholder:int,max_num_placeholder:int,num_unencoded_placeholder:int} $result */
		/** @phpstan-ignore varTag.type */
		$result = DB::query()
			->selectSub(
				SizeVariant::query()
					->selectRaw('COUNT(*)')
					->whereIsImage()
					->where('type', '=', SizeVariantType::PLACEHOLDER),
				'num_placeholder'
			)
			->selectSub(
				SizeVariant::query()
					->selectRaw('COUNT(*)')
					->whereIsImage()
					->where('type', '=', SizeVariantType::ORIGINAL),
				'max_num_placeholder'
			)
			->selectSub(
				SizeVariant::query()
					->selectRaw('COUNT(*)')
					->where('short_path', 'LIKE', '%placeholder/%'),
				'num_unencoded_placeholder'
			)
			->first();

		$num = $result->num_unencoded_placeholder;
		if ($num > 0) {
			// @codeCoverageIgnoreStart
			$data[] = DiagnosticData::info(sprintf(self::INFO_MSG_UNENCODED, $num), self::class, [sprintf(self::INFO_LINE_UNENCODED, $num)]);
			// @codeCoverageIgnoreEnd
		}

		$num = $result->max_num_placeholder - $result->num_placeholder;
		if ($num > 0) {
			$data[] = DiagnosticData::info(sprintf(self::INFO_MSG_MISSING, $num), self::class, [sprintf(self::INFO_LINE_MISSING, $num)]);
		}

		return $next($data);
	}
}