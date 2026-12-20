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

namespace Tests\Feature_v2\Statistics;

use App\Models\Album;
use App\Models\Configs;
use Illuminate\Support\Facades\DB;
use LycheeVerify\Http\Middleware\VerifySupporterStatus;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class AlbumSpaceTest extends BaseApiWithDataTest
{
	public function testAlbumSpaceTestUnauthorized(): void
	{
		Configs::set('cache_enabled', '0');

		$response = $this->getJson('Statistics::albumSpace');
		$this->assertSupporterRequired($response);

		$response = $this->withoutMiddleware(VerifySupporterStatus::class)->getJson('Statistics::albumSpace');
		$this->assertUnauthorized($response);
	}

	public function testAlbumSpaceTestAuthorized(): void
	{
		$response = $this->withoutMiddleware(VerifySupporterStatus::class)->actingAs($this->userMayUpload1)->getJson('Statistics::albumSpace');
		$this->assertOk($response);
		self::assertCount(2, $response->json());
		self::assertEquals($this->album1->title, $response->json()[0]['title']);
		self::assertEquals($this->subAlbum1->title, $response->json()[1]['title']);

		$response = $this->withoutMiddleware(VerifySupporterStatus::class)->actingAs($this->userMayUpload1)->getJson('Statistics::albumSpace?album_id=' . $this->album1->id);
		$this->assertOk($response);
		self::assertCount(2, $response->json());
		self::assertEquals($this->album1->title, $response->json()[0]['title']);
		self::assertEquals($this->subAlbum1->title, $response->json()[1]['title']);

		$response = $this->withoutMiddleware(VerifySupporterStatus::class)->actingAs($this->userMayUpload1)->getJson('Statistics::albumSpace?album_id=' . $this->subAlbum1->id);
		$this->assertOk($response);
		self::assertCount(1, $response->json());
		self::assertEquals($this->subAlbum1->title, $response->json()[0]['title']);

		$response = $this->withoutMiddleware(VerifySupporterStatus::class)->actingAs($this->admin)->getJson('Statistics::albumSpace');
		$this->assertOk($response);
		self::assertCount(8, $response->json());
	}

	public function testEachAlbumGetsTheSizeOfItsOwnId(): void
	{
		$this->setAlbumSize($this->album1->id, 1000);
		$this->setAlbumSize($this->subAlbum1->id, 2000);

		$response = $this->withoutMiddleware(VerifySupporterStatus::class)->actingAs($this->userMayUpload1)->getJson('Statistics::albumSpace');
		$this->assertOk($response);
		$sizes = array_column($response->json(), 'size', 'id');
		self::assertSame(1000, $sizes[$this->album1->id]);
		self::assertSame(2000, $sizes[$this->subAlbum1->id]);

		$response = $this->withoutMiddleware(VerifySupporterStatus::class)->actingAs($this->userMayUpload1)->getJson('Statistics::totalAlbumSpace');
		$this->assertOk($response);
		$sizes = array_column($response->json(), 'size', 'id');
		self::assertSame(3000, $sizes[$this->album1->id]);
		self::assertSame(2000, $sizes[$this->subAlbum1->id]);
	}

	public function testDescendantCountWithoutAlbumMatchesTotal(): void
	{
		// A sub-album of album1 owned by someone else, as a move by an admin leaves it.
		$foreign = Album::factory()->children_of($this->album1)->owned_by($this->userMayUpload1)->create();
		DB::table('base_albums')->where('id', '=', $foreign->id)->update(['owner_id' => $this->userMayUpload2->id]);

		$response = $this->withoutMiddleware(VerifySupporterStatus::class)->actingAs($this->userMayUpload1)->getJson('Statistics::albumSpace');
		$this->assertOk($response);
		$listed = array_column($response->json(), 'num_descendants', 'id');

		$response = $this->withoutMiddleware(VerifySupporterStatus::class)->actingAs($this->userMayUpload1)->getJson('Statistics::totalAlbumSpace');
		$this->assertOk($response);
		$total = array_column($response->json(), 'num_descendants', 'id');

		self::assertSame(2, $listed[$this->album1->id]);
		self::assertSame($total[$this->album1->id], $listed[$this->album1->id]);
	}

	private function setAlbumSize(string $album_id, int $size): void
	{
		DB::table('album_size_statistics')->updateOrInsert(
			['album_id' => $album_id],
			[
				'size_raw' => 0,
				'size_thumb' => 0,
				'size_thumb2x' => 0,
				'size_small' => 0,
				'size_small2x' => 0,
				'size_medium' => 0,
				'size_medium2x' => 0,
				'size_original' => $size,
			],
		);
	}
}