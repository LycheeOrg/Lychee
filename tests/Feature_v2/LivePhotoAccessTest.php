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

namespace Tests\Feature_v2;

use App\Actions\Photo\LiveVideo;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Configs;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * The live photo video is part of the original (Feature 121, FR-121-01, FR-121-02, ADR-121-01).
 *
 * `subPhoto4` gets a live video; `perm44` (public, on `subAlbum4`) grants
 * full-photo access or not.
 */
class LivePhotoAccessTest extends BaseApiWithDataTest
{
	private const LIVE_PATH = 'original/ab/cd/stem.mov';

	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('grants_full_photo_access', '1');
		resolve(LiveVideo::class)->attach($this->subPhoto4, self::LIVE_PATH, StorageDiskType::LOCAL, 1000, str_repeat('a', 40));
	}

	public function testOwnerReceivesTheVideo(): void
	{
		$this->setAlbumGrant(false);

		$this->assertLive($this->subPhoto4Payload($this->userLocked->id));
	}

	public function testAdminReceivesTheVideo(): void
	{
		$this->setAlbumGrant(false);

		$this->assertLive($this->subPhoto4Payload($this->admin->id));
	}

	public function testGuestWithFullPhotoAccessReceivesTheVideo(): void
	{
		$this->setAlbumGrant(true);

		$this->assertLive($this->subPhoto4Payload());
	}

	public function testGuestWithoutFullPhotoAccessDoesNot(): void
	{
		$this->setAlbumGrant(false);

		$this->assertStill($this->subPhoto4Payload());
	}

	public function testLoggedInUserWithoutFullPhotoAccessDoesNot(): void
	{
		$this->setAlbumGrant(false);

		$this->assertStill($this->subPhoto4Payload($this->userMayUpload1->id));
	}

	public function testOneGrantingAlbumIsEnough(): void
	{
		$this->setAlbumGrant(false);
		$this->perm4->grants_full_photo_access = true;
		$this->perm4->save();
		$this->subPhoto4->albums()->attach($this->album4->id);

		$this->assertLive($this->subPhoto4Payload());
	}

	public function testWithoutMediumTheOriginalIsSentButNotTheVideo(): void
	{
		$this->setAlbumGrant(false);
		$this->subPhoto4->size_variants()->whereIn('type', [SizeVariantType::MEDIUM, SizeVariantType::MEDIUM2X])->delete();

		$payload = $this->subPhoto4Payload();

		self::assertNotNull($payload['size_variants']['original']['url'] ?? null, 'the original is the display file');
		$this->assertStill($payload);
	}

	private function setAlbumGrant(bool $granted): void
	{
		$this->perm44->grants_full_photo_access = $granted;
		$this->perm44->save();
	}

	/**
	 * @return array<string,mixed>
	 */
	private function subPhoto4Payload(?int $user_id = null): array
	{
		$request = $user_id === null ? $this : $this->actingAs(\App\Models\User::findOrFail($user_id));
		$response = $request->getJsonWithData('Album::photos', ['album_id' => $this->subAlbum4->id]);
		$this->assertOk($response);
		$photo = collect($response->json('photos'))->firstWhere('id', $this->subPhoto4->id);
		self::assertIsArray($photo, 'subPhoto4 is listed');

		return $photo;
	}

	/**
	 * @param array<string,mixed> $payload
	 */
	private function assertLive(array $payload): void
	{
		// Feature 137, FR-137-10: the live video is an entry of `size_variants`.
		self::assertArrayNotHasKey('live_photo_url', $payload);
		self::assertArrayNotHasKey('live_photo_checksum', $payload);
		self::assertIsString($payload['size_variants']['live']['url']);
		self::assertStringEndsWith('stem.mov', $payload['size_variants']['live']['url']);
		self::assertSame(9, $payload['size_variants']['live']['type']);
		self::assertTrue($payload['precomputed']['is_livephoto']);
	}

	/**
	 * @param array<string,mixed> $payload
	 */
	private function assertStill(array $payload): void
	{
		self::assertArrayNotHasKey('live_photo_url', $payload);
		self::assertNull($payload['size_variants']['live']);
		self::assertFalse($payload['precomputed']['is_livephoto']);
	}
}
