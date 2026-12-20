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

namespace Tests\Feature_v2\Culling;

use App\Constants\PhotoAlbum as PA;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-03, FR-129-15, S-129-03, S-129-16, T-129-20:
 * `POST /api/v2/Photo::colourLabel`.
 */
class PhotoColourLabelTest extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();
		// FR-129-21: culling is off by default (Q-129-42).
		Configs::set('culling_enabled', true);
		$this->requirePro();
	}

	protected function tearDown(): void
	{
		Configs::set('culling_enabled', false);
		$this->resetPro();
		parent::tearDown();
	}

	public function testSetReplaceAndClear(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::colourLabel', $this->payload([$this->photo1, $this->photo1b], 'red'));
		$this->assertNoContent($response);
		self::assertSame('red', $this->label($this->photo1));
		self::assertSame('red', $this->label($this->photo1b));

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::colourLabel', $this->payload([$this->photo1], 'blue'));
		$this->assertNoContent($response);
		self::assertSame('blue', $this->label($this->photo1));

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::colourLabel', $this->payload([$this->photo1], null));
		$this->assertNoContent($response);
		self::assertNull($this->label($this->photo1));
	}

	public function testInvalidValueIsRefused(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::colourLabel', $this->payload([$this->photo1], 'orange'));
		$this->assertUnprocessable($response);
	}

	/**
	 * Feature 132, FR-132-17: purple is a colour label.
	 */
	public function testPurpleIsAccepted(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::colourLabel', $this->payload([$this->photo1], 'purple'));
		$this->assertNoContent($response);
		self::assertSame('purple', $this->label($this->photo1));
	}

	public function testWithoutRightIsForbidden(): void
	{
		$response = $this->actingAs($this->userNoUpload)->postJson('Photo::colourLabel', $this->payload([$this->photo1], 'red'));
		$this->assertForbidden($response);
	}

	public function testNonProIsRefused(): void
	{
		$this->resetPro();

		$response = $this->actingAs($this->userMayUpload1)->postJson('Photo::colourLabel', $this->payload([$this->photo1], 'red'));
		$this->assertSupporterRequired($response);
		self::assertNull($this->label($this->photo1));
	}

	/**
	 * @param Photo[] $photos
	 *
	 * @return array<string,mixed>
	 */
	private function payload(array $photos, ?string $label): array
	{
		return ['album_id' => $this->album1->id, 'photo_ids' => array_map(fn (Photo $p) => $p->id, $photos), 'colour_label' => $label];
	}

	private function label(Photo $photo, ?Album $album = null): ?string
	{
		return DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $photo->id)->where(PA::ALBUM_ID, '=', ($album ?? $this->album1)->id)->value('colour_label');
	}
}
