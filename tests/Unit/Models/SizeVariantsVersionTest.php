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

namespace Tests\Unit\Models;

use App\DTO\ImageDimension;
use App\Enum\SizeVariantType;
use App\Models\Extensions\SizeVariants;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\AbstractTestCase;

/**
 * Feature 134 (DO-134-01): a set of size variants creates its rows at its version.
 */
class SizeVariantsVersionTest extends AbstractTestCase
{
	use DatabaseTransactions;

	public function testCurrentSetCreatesAtVersionZero(): void
	{
		$photo = Photo::factory()->owned_by(User::factory()->create())->create();

		$created = new SizeVariants($photo)->create(SizeVariantType::RAW, 'raw/aa/bb/current.nef', new ImageDimension(10, 10), 100);

		self::assertSame(SizeVariant::CURRENT_VERSION, $created->version);
		self::assertSame(0, (int) DB::table('size_variants')->where('id', '=', $created->id)->value('version'));
	}

	public function testPendingSetCreatesAtPendingVersionNextToTheCurrentOne(): void
	{
		$photo = Photo::factory()->owned_by(User::factory()->create())->create();
		$pending = new SizeVariants($photo, null, SizeVariant::PENDING_VERSION);

		// The photo already has a current original: the pending one sits beside it.
		$created = $pending->create(SizeVariantType::ORIGINAL, 'original/aa/bb/pending.jpg', new ImageDimension(10, 10), 100);

		self::assertSame(SizeVariant::PENDING_VERSION, $pending->getVersion());
		self::assertSame($created, $pending->getOriginal());
		self::assertSame(
			[-1, 0],
			DB::table('size_variants')
				->where('photo_id', '=', $photo->id)
				->where('type', '=', SizeVariantType::ORIGINAL->value)
				->orderBy('version')
				->pluck('version')
				->map(fn ($v): int => (int) $v)
				->all(),
		);
	}
}
