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

namespace Tests\Mcp\Tools;

use App\Models\Configs;
use Tests\Mcp\Base\BaseMcpTest;

/**
 * Feature 125: `search` on the v3 search tiers (FR-125-06, S-125-08).
 */
class McpSearchToolTest extends BaseMcpTest
{
	protected function tearDown(): void
	{
		Configs::set('search_result_limit', 300);
		parent::tearDown();
	}

	public function testTagSearchFindsVisiblePhotosWithTheirAlbum(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'search', ['term' => 'tag:test']);

		$photo = collect($result['photos'])->firstWhere('id', $this->photo1->id);
		self::assertNotNull($photo);
		self::assertSame($this->album1->id, $photo['album_id']);
		self::assertFalse($result['photos_truncated']);
	}

	public function testSearchHidesPhotosOfAlbumsNotSharedWithTheUser(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userNoUpload), 'search', ['term' => 'tag:test']);

		self::assertNotContains($this->photo1->id, array_column($result['photos'], 'id'));
	}

	public function testTitleSearchFindsAlbums(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'search', ['term' => $this->album1->title]);

		self::assertContains($this->album1->id, array_column($result['albums'], 'id'));
	}

	public function testSearchIsCappedBySearchResultLimit(): void
	{
		Configs::set('search_result_limit', 1);

		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'search', ['term' => 'type:image']);

		self::assertCount(1, $result['photos']);
		self::assertTrue($result['photos_truncated']);
	}

	public function testSearchInsideARegularAlbum(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'search', ['term' => 'tag:test', 'album_id' => $this->album1->id]);

		self::assertContains($this->photo1->id, array_column($result['photos'], 'id'));
	}

	public function testSearchInsideATagAlbumIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'search', ['term' => 'tag:test', 'album_id' => $this->tagAlbum1->id]);

		self::assertStringContainsString('album_id', $error);
	}

	public function testSearchInsideASmartAlbumIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'search', ['term' => 'tag:test', 'album_id' => 'highlighted']);

		self::assertStringContainsString('album id', $error);
	}

	public function testEmptyTermIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'search', ['term' => '']);

		self::assertStringContainsString('term', $error);
	}
}
