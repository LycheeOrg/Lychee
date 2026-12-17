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

use App\Models\Configs;
use App\Models\PhotoLightroomEdit;
use LycheeVerify\Contract\Status;
use PHPExif\Xmp\XmpReader;
use Tests\Constants\TestConstants;
use Tests\Feature_v3\Base\BaseApiWithDataTest;
use Tests\Traits\RequireSE;

/**
 * Feature 132, FR-132-11, NFR-132-05 (S-132-16, 17):
 * `GET /Albums/{album_id}/{photo_id}/preset`.
 *
 * `album4` is public, owned by `userLocked`, and holds `photo4`.
 */
class LightroomPresetTest extends BaseApiWithDataTest
{
	use RequireSE;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		$settings = XmpReader::fromFile(base_path(TestConstants::SAMPLE_FILE_XMP_LABEL))?->lightroomEdit?->rawSettings;
		PhotoLightroomEdit::query()->updateOrCreate(['photo_id' => $this->photo4->id], ['settings' => $settings]);
		$this->photo4->title = 'Sunset / evening*';
		$this->photo4->save();
	}

	protected function tearDown(): void
	{
		Configs::set('lightroom_visibility', 'owner');
		Configs::set('lightroom_preset_export', 'owner');
		$this->resetSe();
		parent::tearDown();
	}

	public function testTheOwnerDownloadsThePreset(): void
	{
		$response = $this->actingAs($this->userLocked)->getV3($this->uri());
		$this->assertOk($response);

		self::assertStringStartsWith('application/rdf+xml', $response->headers->get('Content-Type'));
		$disposition = $response->headers->get('Content-Disposition');
		self::assertStringStartsWith('attachment', $disposition);
		self::assertStringContainsString('Sunset evening.xmp', $disposition);

		$preset = XmpReader::fromString($response->getContent());
		self::assertNotNull($preset?->lightroomEdit);
		self::assertSame(-0.61, $preset->lightroomEdit->exposure);
		self::assertSame('Sunset evening', $preset->rawData['crs:Name']['x-default'] ?? null);
		self::assertSame('Lychee', $preset->rawData['crs:Group']['x-default'] ?? null);
	}

	/**
	 * A client asking for the preset's own type gets it, as one asking for
	 * anything does.
	 */
	public function testAClientAskingForRdfXmlGetsThePreset(): void
	{
		$response = $this->actingAs($this->userLocked)->getV3($this->uri(), ['Accept' => 'application/rdf+xml']);
		$this->assertOk($response);
		self::assertStringStartsWith('application/rdf+xml', $response->headers->get('Content-Type'));

		$this->assertOk($this->actingAs($this->userLocked)->getV3($this->uri(), ['Accept' => '*/*']));
	}

	public function testGuestsAtLevelGuest(): void
	{
		Configs::set('lightroom_visibility', 'guest');
		Configs::set('lightroom_preset_export', 'guest');

		$this->assertOk($this->getV3($this->uri()));
	}

	public function testOtherUsersAtLevelOwner(): void
	{
		$this->assertForbidden($this->actingAs($this->userMayUpload1)->getV3($this->uri()));
	}

	public function testNoneRefusesAdmins(): void
	{
		Configs::set('lightroom_preset_export', 'none');

		$this->assertForbidden($this->actingAs($this->admin)->getV3($this->uri()));
	}

	public function testExportNeedsVisibility(): void
	{
		Configs::set('lightroom_visibility', 'admin');
		Configs::set('lightroom_preset_export', 'guest');

		$this->assertForbidden($this->actingAs($this->userLocked)->getV3($this->uri()));
	}

	public function testWithoutAnEditItIsNotFound(): void
	{
		PhotoLightroomEdit::query()->whereKey($this->photo4->id)->update(['settings' => null]);

		$this->assertNotFound($this->actingAs($this->userLocked)->getV3($this->uri()));
	}

	public function testWithoutSupporterEditionPaymentIsRequired(): void
	{
		// The free edition itself: a local licence must not turn the instance into SE.
		$this->requireSe(Status::FREE_EDITION);

		$this->assertSupporterRequired($this->actingAs($this->userLocked)->getV3($this->uri()));
	}

	private function uri(): string
	{
		return 'Albums/' . $this->album4->id . '/' . $this->photo4->id . '/preset';
	}
}
