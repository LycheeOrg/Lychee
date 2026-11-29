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

namespace Tests\Feature_v3\Photo;

use Illuminate\Support\Facades\DB;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Setting photo tags runs in its own transaction and must leave the caller's transaction open
 * (Feature 120, Q-120-06). A stray `DB::commit()` inside the `DB::transaction()` closure used to
 * commit the caller's transaction: in a test, the test's own, leaking its rows into the shared fixtures.
 */
class PhotoTagsTransactionTest extends BaseApiWithDataTest
{
	public function testSettingTagsKeepsTheCallersTransactionOpen(): void
	{
		self::assertSame(1, DB::transactionLevel());

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Photo::tags', [
			'photo_ids' => [$this->photo1->id],
			'tags' => ['transaction'],
			'shall_override' => false,
		]);

		$this->assertNoContent($response);
		self::assertSame(1, DB::transactionLevel());
		$this->assertDatabaseHas('tags', ['name' => 'transaction']);
	}
}
