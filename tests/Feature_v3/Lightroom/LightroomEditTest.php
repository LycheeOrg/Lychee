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

namespace Tests\Feature_v3\Lightroom;

use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use LycheeVerify\Contract\Status;
use PHPExif\Xmp\XmpReader;
use Tests\Constants\TestConstants;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 132, FR-132-10 (S-132-12 … 15): `GET /Albums/{album_id}/{photo_id}/lightroom`.
 *
 * `album4` is public, owned by `userLocked`, and holds `photo4`.
 */
class LightroomEditTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		$this->storeEdit($this->photo4);
	}

	protected function tearDown(): void
	{
		Configs::set('lightroom_enabled', true);
		Configs::set('lightroom_visibility', 'owner');
		Configs::set('lightroom_preset_export', 'owner');
		$this->resetSe();
		parent::tearDown();
	}

	public function testTheOwnerSeesTheEdit(): void
	{
		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertOk($response);
		$response->assertJsonPath('edit.process_version', '11.0');
		$response->assertJsonPath('edit.exposure', -0.61);
		$response->assertJsonPath('edit.crop.angle', fn ($angle) => is_numeric($angle));
		$response->assertJsonPath('can_export_preset', true);
		$response->assertJsonMissingPath('edit.settings');
		$response->assertJsonMissingPath('edit.raw_settings');
	}

	public function testExportFlagFollowsTheExportLevel(): void
	{
		Configs::set('lightroom_preset_export', 'admin');

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertOk($response);
		$response->assertJsonPath('can_export_preset', false);
	}

	public function testOtherUsersAndGuestsAtLevelOwner(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertForbidden($response);

		auth()->logout();
		$response = $this->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertUnauthorized($response);
	}

	public function testGuestsAtLevelGuest(): void
	{
		Configs::set('lightroom_visibility', 'guest');

		$response = $this->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertOk($response);
		$response->assertJsonPath('edit.process_version', '11.0');
		$response->assertJsonPath('can_export_preset', false);
	}

	/**
	 * Q-132-05 A: in an album without owner, `owner` is the photo owner.
	 */
	public function testUnsortedAtLevelOwnerIsThePhotoOwner(): void
	{
		$this->storeEdit($this->photoUnsorted);

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri('unsorted', $this->photoUnsorted));
		$this->assertOk($response);
		$response->assertJsonPath('edit.process_version', '11.0');
	}

	public function testPhotoNotInTheAlbumIsForbidden(): void
	{
		Configs::set('lightroom_visibility', 'guest');

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo1));
		$this->assertForbidden($response);
	}

	public function testWithoutSupporterEditionPaymentIsRequired(): void
	{
		// The free edition itself: a local licence must not turn the instance into SE.
		$this->requireSe(Status::FREE_EDITION);

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertSupporterRequired($response);
	}

	public function testWithTheSwitchOffItIsForbidden(): void
	{
		Configs::set('lightroom_enabled', false);

		$response = $this->actingAs($this->admin)->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertForbidden($response);
	}

	/**
	 * The photo is only known by its id: an unknown one is not in the album.
	 */
	public function testUnknownPhotoIsNotInTheAlbum(): void
	{
		Configs::set('lightroom_visibility', 'guest');

		$response = $this->actingAs($this->userLocked)->getJsonV3('Albums/' . $this->album4->id . '/' . str_repeat('a', 24) . '/lightroom');
		$this->assertForbidden($response);
	}

	public function testUnknownAlbumIsNotFound(): void
	{
		$response = $this->actingAs($this->userLocked)->getJsonV3('Albums/' . str_repeat('a', 24) . '/' . $this->photo4->id . '/lightroom');
		$this->assertNotFound($response);
	}

	/**
	 * Owner directive 2026-12-13: work with ids, never load the photo; the
	 * album is loaded for the access check only, and not at all for admins
	 * (as `GetPhotoAssetRequest`).
	 */
	public function testLoadsNoPhotoAndNoAlbumForAdmins(): void
	{
		$photos = 0;
		$albums = 0;
		Photo::retrieved(function () use (&$photos): void { $photos++; });
		Album::retrieved(function () use (&$albums): void { $albums++; });

		$this->assertOk($this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4)));
		self::assertSame(0, $photos, 'no photo model for the owner');

		$albums = 0;
		$this->assertOk($this->actingAs($this->admin)->getJsonV3($this->uri($this->album4->id, $this->photo4)));
		self::assertSame(0, $photos, 'no photo model for an admin');
		self::assertSame(0, $albums, 'no album model for an admin');
	}

	public function testPhotoWithoutEditGivesNull(): void
	{
		PhotoLightroomEdit::query()->whereKey($this->photo4->id)->update(['settings' => null]);
		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertOk($response);
		$response->assertJsonPath('edit', null);

		PhotoLightroomEdit::query()->whereKey($this->photo4->id)->delete();
		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertOk($response);
		$response->assertJsonPath('edit', null);
	}

	private function uri(string $album_id, Photo $photo): string
	{
		return 'Albums/' . $album_id . '/' . $photo->id . '/lightroom';
	}

	private function storeEdit(Photo $photo): void
	{
		$settings = XmpReader::fromFile(base_path(TestConstants::SAMPLE_FILE_XMP_LABEL))?->lightroomEdit?->rawSettings;
		self::assertIsArray($settings);
		PhotoLightroomEdit::query()->updateOrCreate(['photo_id' => $photo->id], ['settings' => $settings]);
	}
}
