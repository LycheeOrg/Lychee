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

namespace Tests\Feature_v2\Comments;

use App\Assets\DbBool;
use App\Models\Configs;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 133, FR-133-03, T-133-05, T-133-38: album editors choose Default
 * (`null`), On or Off for their album (Q-133-12 B).
 */
class AlbumCommentsSwitchTest extends BaseApiWithDataTest
{
	use RequirePro;

	public function setUp(): void
	{
		parent::setUp();
		$this->requirePro();
		Configs::set('comments_enabled', true);
		Configs::set('comments_guest_enabled', true);
	}

	public function tearDown(): void
	{
		Configs::set('comments_enabled', false);
		Configs::set('comments_guest_enabled', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testOwnerTurnsCommentsOnAndOff(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => true]));
		$this->assertOk($response);
		self::assertTrue($response->json('is_comments_enabled'));
		self::assertTrue($this->stored());

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => false]));
		$this->assertOk($response);
		self::assertFalse($response->json('is_comments_enabled'));
		self::assertFalse($this->stored());
	}

	/**
	 * S-133-35: Default is stored as `null`, and a new album starts on it.
	 */
	public function testOwnerChoosesDefault(): void
	{
		self::assertNull($this->stored());

		$this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => true]));
		self::assertTrue($this->stored());

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => null]));
		$this->assertOk($response);
		self::assertNull($response->json('is_comments_enabled'));
		self::assertNull($this->stored());
	}

	public function testEditGrantTurnsCommentsOn(): void
	{
		$response = $this->actingAs($this->userMayUpload2)->patchJson('Album', $this->payload(['is_comments_enabled' => true]));
		$this->assertOk($response);
		self::assertTrue($this->stored());
	}

	public function testAbsentFieldKeepsTheStoredValue(): void
	{
		DB::table('base_albums')->where('id', '=', $this->album1->id)->update(['is_comments_enabled' => true]);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload());
		$this->assertOk($response);
		self::assertTrue($response->json('is_comments_enabled'));
		self::assertTrue($this->stored());
	}

	public function testUserWithoutEditRightIsRefused(): void
	{
		$response = $this->actingAs($this->userNoUpload)->patchJson('Album', $this->payload(['is_comments_enabled' => true]));
		$this->assertForbidden($response);
		self::assertNull($this->stored());
	}

	public function testNonBooleanIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => 'maybe']));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['is_comments_enabled']);
	}

	/**
	 * FR-133-01: turning comments on needs Pro; Default and Off do not.
	 */
	public function testWithoutProCommentsCannotBeTurnedOn(): void
	{
		$this->resetPro();

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => true]));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['is_comments_enabled']);
		self::assertNull($this->stored());

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => false]));
		$this->assertOk($response);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => null]));
		$this->assertOk($response);
		self::assertNull($this->stored());
	}

	/**
	 * FR-133-03: turning comments on needs the instance switch; Default and Off do not.
	 */
	public function testInstanceSwitchOffRefusesTurningOn(): void
	{
		Configs::set('comments_enabled', false);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => true]));
		$this->assertUnprocessable($response);
		$response->assertJsonValidationErrors(['is_comments_enabled']);
		self::assertNull($this->stored());

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => false]));
		$this->assertOk($response);
		self::assertFalse($this->stored());

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => null]));
		$this->assertOk($response);
		self::assertNull($this->stored());
	}

	/**
	 * Q-133-13 A, S-133-39: the guest choice, Default (`null`) / On / Off, as the comments choice.
	 */
	public function testOwnerChoosesGuestComments(): void
	{
		self::assertNull($this->stored('is_guest_comments_enabled'));

		foreach ([true, false, null] as $choice) {
			$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_guest_comments_enabled' => $choice]));
			$this->assertOk($response);
			self::assertSame($choice, $response->json('is_guest_comments_enabled'));
			self::assertSame($choice, $this->stored('is_guest_comments_enabled'));
		}
	}

	public function testAbsentGuestFieldKeepsTheStoredValue(): void
	{
		DB::table('base_albums')->where('id', '=', $this->album1->id)->update(['is_guest_comments_enabled' => true]);

		$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_comments_enabled' => false]));
		$this->assertOk($response);
		self::assertTrue($this->stored('is_guest_comments_enabled'));
	}

	/**
	 * S-133-39: letting guests in needs Pro, `comments_enabled` and `comments_guest_enabled`; Default and Off do not.
	 */
	public function testGuestCommentsOnNeedProAndBothSwitches(): void
	{
		foreach (['comments_guest_enabled', 'comments_enabled', 'pro'] as $missing) {
			if ($missing === 'pro') {
				$this->resetPro();
			} else {
				Configs::set($missing, false);
			}

			$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_guest_comments_enabled' => true]));
			$this->assertUnprocessable($response);
			$response->assertJsonValidationErrors(['is_guest_comments_enabled']);
			self::assertNull($this->stored('is_guest_comments_enabled'), $missing);

			$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_guest_comments_enabled' => false]));
			$this->assertOk($response);
			$response = $this->actingAs($this->userMayUpload1)->patchJson('Album', $this->payload(['is_guest_comments_enabled' => null]));
			$this->assertOk($response);
			self::assertNull($this->stored('is_guest_comments_enabled'), $missing);
		}
	}

	private function stored(string $column = 'is_comments_enabled'): ?bool
	{
		$value = DB::table('base_albums')->where('id', '=', $this->album1->id)->value($column);

		return $value === null ? null : DbBool::parse($value);
	}

	/**
	 * @param array<string,mixed> $extra
	 *
	 * @return array<string,mixed>
	 */
	private function payload(array $extra = []): array
	{
		return [
			'album_id' => $this->album1->id,
			'title' => 'title',
			'license' => 'none',
			'description' => '',
			'tags' => [],
			'photo_sorting_column' => 'title',
			'photo_sorting_order' => 'ASC',
			'album_sorting_column' => 'title',
			'album_sorting_order' => 'DESC',
			'album_aspect_ratio' => '1/1',
			'photo_layout' => null,
			'copyright' => '',
			'is_compact' => false,
			'is_map_header' => false,
			'is_pinned' => false,
			'header_id' => null,
			'cover_id' => null,
			'album_timeline' => null,
			'photo_timeline' => null,
			...$extra,
		];
	}
}
