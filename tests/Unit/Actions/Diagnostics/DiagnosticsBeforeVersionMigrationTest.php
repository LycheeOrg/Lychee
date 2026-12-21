<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * We don't care for unhandled exceptions in tests.
 * It is the nature of a test to throw an exception.
 * Without this suppression we had 100+ Linter warning in this file which
 * don't help anything.
 *
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Unit\Actions\Diagnostics;

use App\Actions\Diagnostics\Pipes\Checks\DBIntegrityCheck;
use App\Actions\Diagnostics\Pipes\Checks\PlaceholderExistsCheck;
use App\Actions\Diagnostics\Pipes\Checks\SmallMediumExistsCheck;
use App\Actions\Diagnostics\Pipes\Checks\WatermarkerEnabledCheck;
use App\Contracts\DiagnosticPipe;
use App\Models\Configs;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 134 (NFR-134-06, S-134-59): `lychee:diagnostics` must run on a
 * database not yet migrated, to report it. The checks reading size variants
 * through their version (the current-version scope, or the column itself)
 * skip their reads until `size_variants.version` exists; the migration check
 * reports the missing migration.
 */
class DiagnosticsBeforeVersionMigrationTest extends AbstractTestCase
{
	use DatabaseTransactions;

	/**
	 * @return array<string,array{class-string<DiagnosticPipe>}>
	 */
	public static function versionedChecks(): array
	{
		return [
			'integrity' => [DBIntegrityCheck::class],
			'small and medium' => [SmallMediumExistsCheck::class],
			'placeholder' => [PlaceholderExistsCheck::class],
			'watermarker' => [WatermarkerEnabledCheck::class],
		];
	}

	/**
	 * @param class-string<DiagnosticPipe> $check
	 */
	#[DataProvider('versionedChecks')]
	public function testNoSizeVariantIsReadBeforeTheVersionColumnExists(string $check): void
	{
		// Every check gets past its settings to its size variant read.
		Configs::set('watermark_enabled', '1');
		Configs::set('watermark_photo_id', 'abcdefghijklmnopqrstuvwx');
		Configs::set('low_quality_image_placeholder', '1');
		Schema::shouldReceive('hasTable')->andReturn(true);
		Schema::shouldReceive('hasColumn')->andReturnUsing(fn (string $table, string $column): bool => $table !== 'size_variants' || $column !== 'version');
		$reads = [];
		DB::listen(function (QueryExecuted $query) use (&$reads): void {
			if (str_contains($query->sql, 'size_variants')) {
				$reads[] = $query->sql;
			}
		});

		$data = [];
		resolve($check)->handle($data, fn (array $data): array => $data);

		self::assertSame([], $reads);
	}
}
