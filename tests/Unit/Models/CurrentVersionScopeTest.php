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

use App\Enum\SizeVariantType;
use App\Models\Photo;
use App\Models\Scopes\CurrentVersionScope;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\AbstractTestCase;

/**
 * Feature 134 (FR-134-06, DO-134-03): readers see version 0 only, unless they
 * ask for every version.
 */
class CurrentVersionScopeTest extends AbstractTestCase
{
	use DatabaseTransactions;

	private Photo $photo;
	private SizeVariant $older_original;
	private SizeVariant $pending_original;

	protected function setUp(): void
	{
		parent::setUp();
		// Seven current variants from the factory, plus an older and a pending original.
		$this->photo = Photo::factory()->owned_by(User::factory()->create())->create();
		$this->older_original = SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::ORIGINAL)->version(1)->create();
		$this->pending_original = SizeVariant::factory()->for_photo($this->photo)->type(SizeVariantType::ORIGINAL)->version(SizeVariant::PENDING_VERSION)->create();
	}

	public function testRelationReadsTheCurrentVersion(): void
	{
		$photo = Photo::query()->findOrFail($this->photo->id);

		self::assertSame(SizeVariant::CURRENT_VERSION, $photo->size_variants->getOriginal()->version);
		self::assertCount(7, $photo->size_variants->toCollection()->filter());
	}

	public function testEagerLoadReadsTheCurrentVersion(): void
	{
		$photo = Photo::query()->with('size_variants')->findOrFail($this->photo->id);

		self::assertSame(SizeVariant::CURRENT_VERSION, $photo->size_variants->getOriginal()->version);
	}

	public function testModelQueryHidesOlderAndPendingVersions(): void
	{
		self::assertSame(7, SizeVariant::query()->where('photo_id', '=', $this->photo->id)->count());
		self::assertNull(SizeVariant::query()->find($this->older_original->id));
		self::assertNull(SizeVariant::query()->find($this->pending_original->id));
	}

	public function testAllVersionsReadsEveryRow(): void
	{
		self::assertSame(9, SizeVariant::allVersions()->where('photo_id', '=', $this->photo->id)->count());
		self::assertNotNull(SizeVariant::allVersions()->find($this->older_original->id));
	}

	public function testHelperFiltersARawQuery(): void
	{
		$query = DB::table('size_variants')->where('photo_id', '=', $this->photo->id);

		self::assertSame(7, CurrentVersionScope::only($query, 'size_variants.version')->count());
	}

	public function testHelperFiltersAJoinClause(): void
	{
		$originals = DB::table('photos')
			->leftJoin('size_variants as sv_original', function (JoinClause $join): void {
				$join->on('sv_original.photo_id', '=', 'photos.id')
					->where('sv_original.type', '=', SizeVariantType::ORIGINAL->value);
				CurrentVersionScope::only($join, 'sv_original.version');
			})
			->where('photos.id', '=', $this->photo->id)
			->pluck('sv_original.version');

		self::assertSame([0], $originals->map(fn ($v): int => (int) $v)->all());
	}
}
