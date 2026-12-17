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

namespace Tests\Feature_v3\Frame;

use App\Models\Configs;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Frame images of a protected photo (Feature 121, FR-121-08 C5, S-121-15).
 *
 * `subAlbum4` (public through `perm44`) holds only `subPhoto4`. With the grant
 * off, a viewer without full-photo access gets it as a protected photo.
 */
class ProtectedFrameTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('grants_full_photo_access', '1');
		Configs::set('secure_image_link_enabled', '0');
		Configs::set('temporary_image_link_enabled', '0');
		Configs::set('mod_frame_enabled', '1');
		$this->setAlbumGrant(false);
	}

	public function testFrameHidesThePath(): void
	{
		$frame = $this->frame();

		foreach ([$frame['src'], ...$this->srcsetUrls($frame['srcset'])] as $url) {
			self::assertStringContainsString('/image/', $url);
			self::assertStringNotContainsString('/uploads/', $url);
		}
	}

	public function testFrameKeepsStaticUrlsWithFullPhotoAccess(): void
	{
		$this->setAlbumGrant(true);
		$frame = $this->frame();

		foreach ([$frame['src'], ...$this->srcsetUrls($frame['srcset'])] as $url) {
			self::assertStringContainsString('/uploads/', $url);
		}
	}

	private function setAlbumGrant(bool $granted): void
	{
		$this->perm44->grants_full_photo_access = $granted;
		$this->perm44->save();
	}

	/**
	 * @return array<string,mixed>
	 */
	private function frame(): array
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Frame', ['album_id' => $this->subAlbum4->id]);
		$this->assertOk($response);
		self::assertNotSame('', $response->json('src'), 'the frame shows a photo');

		return $response->json();
	}

	/**
	 * @return string[]
	 */
	private function srcsetUrls(string $srcset): array
	{
		self::assertNotSame('', $srcset, 'medium and medium2x are in the srcset');

		return array_map(fn (string $entry): string => explode(' ', trim($entry))[0], explode(',', $srcset));
	}
}
