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

namespace Tests\Unit\Testing;

use App\Models\Webhook;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Depends;
use Symfony\Component\Finder\Finder;
use Tests\AbstractTestCase;
use Tests\Traits\RequiresEmptyWebhooks;

/**
 * Laravel calls `setUp<Trait>()` and `tearDown<Trait>()` for every trait a test uses
 * (`InteractsWithTestCaseLifecycle::setUpTraits()`), so calling them explicitly runs them twice.
 *
 * Feature 120, FR-120-03.
 */
class RequiresEmptyHooksTest extends AbstractTestCase
{
	use DatabaseTransactions;
	use RequiresEmptyWebhooks;

	/**
	 * S-120-01: no file calls a `RequiresEmpty*` hook explicitly.
	 */
	public function testNoExplicitHookCalls(): void
	{
		$offenders = [];
		$finder = (new Finder())->files()->in(base_path('tests'))->exclude('Traits')->name('*.php');
		foreach ($finder as $file) {
			if (preg_match('/->(setUp|tearDown)RequiresEmpty\w+\(/', $file->getContents()) === 1) {
				$offenders[] = $file->getRelativePathname();
			}
		}
		sort($offenders);

		self::assertSame([], $offenders, 'Laravel already calls setUp<Trait>() and tearDown<Trait>() for every trait a test uses: do not call them explicitly.');
	}

	/**
	 * S-120-02 (first half): a committed row outlives the rollback of this test.
	 */
	public function testCommittedRowIsRemoved(): void
	{
		Webhook::factory()->create();
		DB::commit();
		DB::beginTransaction();

		self::assertSame(1, DB::table('webhooks')->count());
	}

	/**
	 * S-120-02 (second half): the teardown hook, run after the rollback, removed it.
	 */
	#[Depends('testCommittedRowIsRemoved')]
	public function testNextTestStartsEmpty(): void
	{
		self::assertSame(0, DB::table('webhooks')->count());
	}
}
