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

namespace Tests\Feature_v3\C2pa;

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Events\PhotoListingCacheFlushRequested;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\Configs;
use App\Models\SizeVariant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Feature 138, FR-138-12, NFR-138-05 (S-138-14): the details tier tells v8
 * which photos carry Content Credentials, while they are validated.
 */
class PhotoDetailsC2paFlagTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		Configs::set('c2pa_enabled', true);
		parent::tearDown();
	}

	/**
	 * @return array<string,array{C2paState|null,bool}>
	 */
	public static function states(): array
	{
		return [
			'trusted' => [C2paState::TRUSTED, true],
			'valid' => [C2paState::VALID, true],
			'invalid' => [C2paState::INVALID, true],
			'no manifest' => [C2paState::NONE, false],
			'remote manifest' => [C2paState::REMOTE, false],
			'could not be checked' => [null, false],
		];
	}

	#[DataProvider('states')]
	public function testFlagFollowsTheState(?C2paState $state, bool $expected): void
	{
		$verdict = $state === null ? C2paVerdict::failed(C2paFailure::UNREADABLE) : new C2paVerdict($state);
		resolve(SaveC2paVerdict::class)->do($this->photo1->size_variants->getOriginal()->id, $verdict, is_upload_check: true, is_file_modified: false);

		$response = $this->details();

		$this->assertOk($response);
		$flags = array_combine($response->json('ids'), $response->json('has_c2pa'));
		self::assertSame($expected, $flags[$this->photo1->id]);
		self::assertFalse($flags[$this->photo1b->id], 'never checked');
	}

	public function testAllFalseWithTheSwitchOffAndNoQuery(): void
	{
		resolve(SaveC2paVerdict::class)->do($this->photo1->size_variants->getOriginal()->id, new C2paVerdict(C2paState::TRUSTED), is_upload_check: true, is_file_modified: false);
		Configs::set('c2pa_enabled', false);
		$queries = $this->countQueriesOn('photo_c2pa');

		$response = $this->details();

		$this->assertOk($response);
		self::assertSame([false, false], $response->json('has_c2pa'));
		self::assertSame(0, $queries());
	}

	public function testOneQueryPerPage(): void
	{
		// NFR-138-05.
		resolve(SaveC2paVerdict::class)->do($this->photo1->size_variants->getOriginal()->id, new C2paVerdict(C2paState::TRUSTED), is_upload_check: true, is_file_modified: false);
		$queries = $this->countQueriesOn('photo_c2pa');

		$this->assertOk($this->details());

		self::assertSame(1, $queries());
	}

	public function testOnlyTheCurrentVersionCounts(): void
	{
		// D16, D17: the verdict of an older version is not the photo's.
		$older = SizeVariant::factory()->for_photo($this->photo1b)->create(['version' => 1]);
		resolve(SaveC2paVerdict::class)->do($older->id, new C2paVerdict(C2paState::TRUSTED), is_upload_check: true, is_file_modified: false);

		$response = $this->details();

		$this->assertOk($response);
		self::assertSame([false, false], $response->json('has_c2pa'));
	}

	public function testChangingTheSwitchFlushesThePhotoListings(): void
	{
		Event::fake([PhotoListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => 'c2pa_enabled', 'value' => '0']]]);

		$this->assertOk($response);
		Event::assertDispatched(PhotoListingCacheFlushRequested::class);
	}

	private function details(): \Illuminate\Testing\TestResponse
	{
		return $this->actingAs($this->userMayUpload1)->getJsonV3('Albums/' . $this->album1->id . '/Photos/details', [
			'photo_ids' => [$this->photo1->id, $this->photo1b->id],
		]);
	}

	/**
	 * @return \Closure():int how many queries touched the table since
	 */
	private function countQueriesOn(string $table): \Closure
	{
		$count = 0;
		DB::listen(function (QueryExecuted $query) use (&$count, $table): void {
			if (str_contains($query->sql, $table)) {
				$count++;
			}
		});

		return function () use (&$count): int {
			return $count;
		};
	}
}
