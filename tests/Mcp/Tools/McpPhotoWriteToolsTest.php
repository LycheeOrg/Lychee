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
use App\Models\PhotoRating;
use Tests\Mcp\Base\BaseMcpTest;

/**
 * Feature 125: photo write tools (FR-125-08, FR-125-09, S-125-05, S-125-12 … 15).
 */
class McpPhotoWriteToolsTest extends BaseMcpTest
{
	protected function tearDown(): void
	{
		Configs::set('rating_enabled', '1');
		parent::tearDown();
	}

	public function testRenamePhoto(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'rename_photo', ['photo_id' => $this->photo1->id, 'title' => 'Sunset']);

		self::assertSame(['photo_id' => $this->photo1->id, 'title' => 'Sunset'], $result);
		self::assertSame('Sunset', $this->photo1->fresh()->title);
	}

	public function testRenamePhotoWithoutEditRightIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userNoUpload), 'rename_photo', ['photo_id' => $this->photo1->id, 'title' => 'Hacked']);

		self::assertStringContainsString('Insufficient privileges', $error);
		self::assertSame($this->photo1->title, $this->photo1->fresh()->title);
	}

	public function testSetAndClearDescription(): void
	{
		$token = $this->tokenFor($this->userMayUpload1);

		$this->callToolOk($token, 'set_photo_description', ['photo_id' => $this->photo1->id, 'description' => 'A quiet evening.']);
		self::assertSame('A quiet evening.', $this->photo1->fresh()->description);

		$this->callToolOk($token, 'set_photo_description', ['photo_id' => $this->photo1->id, 'description' => null]);
		self::assertNull($this->photo1->fresh()->description);
	}

	public function testSetDescriptionWithoutEditRightIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userNoUpload), 'set_photo_description', ['photo_id' => $this->photo1->id, 'description' => 'nope']);

		self::assertStringContainsString('Insufficient privileges', $error);
	}

	public function testAddAndReplaceTags(): void
	{
		$token = $this->tokenFor($this->userMayUpload1);

		$this->callToolOk($token, 'set_photo_tags', ['photo_ids' => [$this->photo1->id], 'tags' => ['beach'], 'shall_override' => false]);
		self::assertEqualsCanonicalizing(['test', 'beach'], $this->photo1->fresh()->tags->pluck('name')->all());

		$this->callToolOk($token, 'set_photo_tags', ['photo_ids' => [$this->photo1->id], 'tags' => ['only'], 'shall_override' => true]);
		self::assertSame(['only'], $this->photo1->fresh()->tags->pluck('name')->all());
	}

	public function testSetTagsWithoutEditRightIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userNoUpload), 'set_photo_tags', ['photo_ids' => [$this->photo1->id], 'tags' => ['x'], 'shall_override' => true]);

		self::assertStringContainsString('Insufficient privileges', $error);
		self::assertSame(['test'], $this->photo1->fresh()->tags->pluck('name')->all());
	}

	public function testSetRating(): void
	{
		Configs::set('rating_enabled', '1');

		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'set_photo_rating', ['photo_id' => $this->photo1->id, 'rating' => 4]);

		self::assertSame(4, $result['rating']);
		self::assertSame(4, PhotoRating::query()->where('photo_id', '=', $this->photo1->id)->where('user_id', '=', $this->userMayUpload1->id)->value('rating'));
	}

	public function testRatingOutOfRangeIsRefused(): void
	{
		Configs::set('rating_enabled', '1');

		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'set_photo_rating', ['photo_id' => $this->photo1->id, 'rating' => 6]);

		self::assertStringContainsString('rating', $error);
	}

	public function testRatingToolIsHiddenWhenRatingsAreOff(): void
	{
		Configs::set('rating_enabled', '0');

		self::assertNotContains('set_photo_rating', $this->listToolNames($this->tokenFor($this->userMayUpload1)));
	}

	public function testHighlightPhoto(): void
	{
		$token = $this->tokenFor($this->userMayUpload1);

		$this->callToolOk($token, 'set_photo_highlighted', ['album_id' => $this->album1->id, 'photo_ids' => [$this->photo1->id], 'is_highlighted' => true]);
		self::assertTrue($this->photo1->fresh()->is_highlighted);

		$this->callToolOk($token, 'set_photo_highlighted', ['album_id' => $this->album1->id, 'photo_ids' => [$this->photo1->id], 'is_highlighted' => false]);
		self::assertFalse($this->photo1->fresh()->is_highlighted);
	}

	public function testHighlightWithoutRightIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userNoUpload), 'set_photo_highlighted', ['album_id' => $this->album1->id, 'photo_ids' => [$this->photo1->id], 'is_highlighted' => true]);

		self::assertStringContainsString('Insufficient privileges', $error);
		self::assertFalse($this->photo1->fresh()->is_highlighted);
	}

	/** Feature 129, FR-129-14: highlighting needs the album it applies to. */
	public function testHighlightNeedsAnAlbum(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'set_photo_highlighted', ['photo_ids' => [$this->photo1->id], 'is_highlighted' => true]);

		self::assertStringContainsString('album', strtolower($error));
		self::assertFalse($this->photo1->fresh()->is_highlighted);
	}
}
