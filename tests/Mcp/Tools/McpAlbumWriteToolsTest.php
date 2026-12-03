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

use App\Models\Album;
use App\Models\BaseAlbumImpl;
use Illuminate\Support\Facades\DB;
use Tests\Mcp\Base\BaseMcpTest;

/**
 * Feature 125: album write tools (FR-125-08, S-125-16, S-125-17).
 */
class McpAlbumWriteToolsTest extends BaseMcpTest
{
	/**
	 * @return string[] photo ids linked to the album
	 */
	private function photoIdsIn(Album $album): array
	{
		return DB::table('photo_album')->where('album_id', '=', $album->id)->pluck('photo_id')->all();
	}

	public function testCreateTopLevelAlbum(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'create_album', ['title' => 'Trips']);

		$album = Album::query()->findOrFail($result['album_id']);
		self::assertSame('Trips', $album->title);
		self::assertSame($this->userMayUpload1->id, $album->owner_id);
		self::assertNull($album->parent_id);
	}

	public function testCreateChildAlbum(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'create_album', ['title' => 'Day 1', 'parent_id' => $this->album1->id]);

		self::assertSame($this->album1->id, Album::query()->findOrFail($result['album_id'])->parent_id);
	}

	public function testCreateUnderAnAlbumTheUserCannotEditIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'create_album', ['title' => 'Intruder', 'parent_id' => $this->album3->id]);

		self::assertStringContainsString('Insufficient privileges', $error);
		self::assertSame(0, BaseAlbumImpl::query()->where('title', '=', 'Intruder')->count());
	}

	public function testUserWithoutUploadRightCannotCreateTopLevelAlbums(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userNoUpload), 'create_album', ['title' => 'Nope']);

		self::assertStringContainsString('Insufficient privileges', $error);
	}

	public function testMovePhotosBetweenOwnAlbums(): void
	{
		$this->callToolOk($this->tokenFor($this->userMayUpload1), 'move_photos', [
			'photo_ids' => [$this->photo1b->id],
			'from_id' => $this->album1->id,
			'album_id' => $this->subAlbum1->id,
		]);

		self::assertContains($this->photo1b->id, $this->photoIdsIn($this->subAlbum1));
		self::assertNotContains($this->photo1b->id, $this->photoIdsIn($this->album1));
	}

	public function testMoveIntoAnAlbumTheUserCannotEditIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'move_photos', [
			'photo_ids' => [$this->photo1b->id],
			'from_id' => $this->album1->id,
			'album_id' => $this->album3->id,
		]);

		self::assertStringContainsString('Insufficient privileges', $error);
		self::assertContains($this->photo1b->id, $this->photoIdsIn($this->album1));
	}

	public function testCopyPhotosKeepsTheOriginals(): void
	{
		$before = count($this->photoIdsIn($this->subAlbum1));

		$this->callToolOk($this->tokenFor($this->userMayUpload1), 'copy_photos', [
			'photo_ids' => [$this->photo1->id],
			'album_id' => $this->subAlbum1->id,
		]);

		self::assertCount($before + 1, $this->photoIdsIn($this->subAlbum1));
		self::assertContains($this->photo1->id, $this->photoIdsIn($this->album1));
	}

	public function testCopyWithoutTargetAlbumIsRefused(): void
	{
		$token = $this->tokenFor($this->userMayUpload1);

		$missing = $this->callToolError($token, 'copy_photos', ['photo_ids' => [$this->photo1->id]]);
		$null = $this->callToolError($token, 'copy_photos', ['photo_ids' => [$this->photo1->id], 'album_id' => null]);

		self::assertStringContainsString('album', $missing);
		self::assertStringContainsString('album', $null);
	}

	public function testCopyIntoAnAlbumTheUserCannotEditIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'copy_photos', [
			'photo_ids' => [$this->photo1->id],
			'album_id' => $this->album3->id,
		]);

		self::assertStringContainsString('Insufficient privileges', $error);
	}
}
