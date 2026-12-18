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

namespace Tests\Unit\Actions\Photo\Versions;

use App\Actions\Photo\Versions\VersionShifter;
use App\Enum\SizeVariantType;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\AbstractTestCase;

/**
 * Feature 134 (DO-134-04, NFR-134-01, ADR-134-01): the version shifts.
 *
 * A photo is described as version → its variants, each variant named by its
 * type and a label, so that moves can be followed.
 */
class VersionShifterTest extends AbstractTestCase
{
	use DatabaseTransactions;

	private VersionShifter $shifter;
	private Photo $photo;

	protected function setUp(): void
	{
		parent::setUp();
		$this->shifter = new VersionShifter();
		// A photo without the factory's variants: each test builds its own.
		// `without_size_variants()` is not reliable once the factory is cloned
		// (see PhotoRatiosV3Test), so they are removed instead.
		$this->photo = Photo::factory()->owned_by(User::factory()->create())->create();
		DB::table('size_variants')->where('photo_id', '=', $this->photo->id)->delete();
	}

	public function testPromotingThePendingSetShiftsEveryVersionUp(): void
	{
		$this->given([0 => ['ORIGINAL' => 'a', 'THUMB' => 'a'], 1 => ['ORIGINAL' => 'b'], -1 => ['ORIGINAL' => 'new', 'THUMB' => 'new']]);

		$this->shifter->promotePending($this->photo->id);

		$this->assertState([0 => ['ORIGINAL' => 'new', 'THUMB' => 'new'], 1 => ['ORIGINAL' => 'a', 'THUMB' => 'a'], 2 => ['ORIGINAL' => 'b']]);
	}

	public function testThreePromotionsGiveThreeVersions(): void
	{
		$this->given([0 => ['ORIGINAL' => 'first']]);
		foreach (['second', 'third'] as $label) {
			$this->given([-1 => ['ORIGINAL' => $label]]);
			$this->shifter->promotePending($this->photo->id);
		}

		$this->assertState([0 => ['ORIGINAL' => 'third'], 1 => ['ORIGINAL' => 'second'], 2 => ['ORIGINAL' => 'first']]);
	}

	public function testTheCurrentRawStaysWhenThePendingSetHasNone(): void
	{
		$this->given([0 => ['RAW' => 'nef', 'ORIGINAL' => 'a'], 1 => ['RAW' => 'old-nef', 'ORIGINAL' => 'b'], -1 => ['ORIGINAL' => 'edit']]);

		$this->shifter->promotePending($this->photo->id);

		// Only the RAW of version 0 stays; the one of version 1 moves with its set.
		$this->assertState([0 => ['RAW' => 'nef', 'ORIGINAL' => 'edit'], 1 => ['ORIGINAL' => 'a'], 2 => ['RAW' => 'old-nef', 'ORIGINAL' => 'b']]);
	}

	public function testTheCurrentRawShiftsWhenThePendingSetHasOne(): void
	{
		$this->given([0 => ['RAW' => 'nef', 'ORIGINAL' => 'a'], -1 => ['RAW' => 'nef2', 'ORIGINAL' => 'b']]);

		$this->shifter->promotePending($this->photo->id);

		$this->assertState([0 => ['RAW' => 'nef2', 'ORIGINAL' => 'b'], 1 => ['RAW' => 'nef', 'ORIGINAL' => 'a']]);
	}

	public function testRestoringMovesTheVersionToZeroAndTheOnesBelowItUp(): void
	{
		$this->given([0 => ['ORIGINAL' => 'a'], 1 => ['ORIGINAL' => 'b'], 2 => ['ORIGINAL' => 'c'], 3 => ['ORIGINAL' => 'd']]);

		$this->shifter->restore($this->photo->id, 2);

		$this->assertState([0 => ['ORIGINAL' => 'c'], 1 => ['ORIGINAL' => 'a'], 2 => ['ORIGINAL' => 'b'], 3 => ['ORIGINAL' => 'd']]);
	}

	public function testRestoringAVersionWithoutRawKeepsTheCurrentRaw(): void
	{
		$this->given([0 => ['RAW' => 'nef', 'ORIGINAL' => 'edit'], 1 => ['ORIGINAL' => 'converted']]);

		$this->shifter->restore($this->photo->id, 1);

		$this->assertState([0 => ['RAW' => 'nef', 'ORIGINAL' => 'converted'], 1 => ['ORIGINAL' => 'edit']]);
	}

	public function testRestoringAVersionWithItsOwnRawShiftsTheCurrentRaw(): void
	{
		$this->given([0 => ['RAW' => 'nef2', 'ORIGINAL' => 'b'], 1 => ['RAW' => 'nef', 'ORIGINAL' => 'a']]);

		$this->shifter->restore($this->photo->id, 1);

		$this->assertState([0 => ['RAW' => 'nef', 'ORIGINAL' => 'a'], 1 => ['RAW' => 'nef2', 'ORIGINAL' => 'b']]);
	}

	public function testClosingTheGapMovesTheVersionsAboveDown(): void
	{
		$this->given([0 => ['ORIGINAL' => 'a'], 2 => ['ORIGINAL' => 'c'], 3 => ['ORIGINAL' => 'd']]);

		$this->shifter->closeGap($this->photo->id, 1);

		$this->assertState([0 => ['ORIGINAL' => 'a'], 1 => ['ORIGINAL' => 'c'], 2 => ['ORIGINAL' => 'd']]);
	}

	public function testShiftsNeverComputeAMaximum(): void
	{
		$this->given([0 => ['ORIGINAL' => 'a'], 1 => ['ORIGINAL' => 'b'], 2 => ['ORIGINAL' => 'c'], -1 => ['ORIGINAL' => 'new']]);
		$statements = [];
		DB::listen(function (QueryExecuted $query) use (&$statements): void {
			$statements[] = strtolower($query->sql);
		});

		$this->shifter->promotePending($this->photo->id);
		$this->shifter->restore($this->photo->id, 2);
		$this->shifter->closeGap($this->photo->id, 3);

		self::assertNotEmpty($statements);
		foreach ($statements as $sql) {
			self::assertStringNotContainsString('max(', $sql);
		}
	}

	public function testOtherPhotosAreUntouched(): void
	{
		$other = Photo::factory()->owned_by(User::factory()->create())->create();
		$before = SizeVariant::allVersions()->where('photo_id', '=', $other->id)->pluck('version', 'id')->all();
		$this->given([0 => ['ORIGINAL' => 'a'], -1 => ['ORIGINAL' => 'b']]);

		$this->shifter->promotePending($this->photo->id);

		self::assertSame($before, SizeVariant::allVersions()->where('photo_id', '=', $other->id)->pluck('version', 'id')->all());
	}

	/**
	 * @param array<int,array<string,string>> $versions version → type name → label
	 */
	private function given(array $versions): void
	{
		foreach ($versions as $version => $variants) {
			foreach ($variants as $type => $label) {
				SizeVariant::factory()->for_photo($this->photo)->type(constant(SizeVariantType::class . '::' . $type))->version($version)
					->create(['short_path' => strtolower($type) . '/' . $label]);
			}
		}
	}

	/**
	 * @param array<int,array<string,string>> $expected version → type name → label
	 */
	private function assertState(array $expected): void
	{
		$actual = [];
		foreach (SizeVariant::allVersions()->where('photo_id', '=', $this->photo->id)->orderBy('version')->orderBy('type')->get() as $variant) {
			$actual[$variant->version][$variant->type->name] = substr($variant->short_path, strlen($variant->type->name()) + 1);
		}
		ksort($expected);
		foreach ($expected as &$variants) {
			uksort($variants, fn (string $a, string $b): int => constant(SizeVariantType::class . '::' . $a)->value <=> constant(SizeVariantType::class . '::' . $b)->value);
		}

		self::assertSame($expected, $actual);
	}
}
