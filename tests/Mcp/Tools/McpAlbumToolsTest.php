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
 * Feature 125: `list_albums` and `get_album` on the v3 listing tiers
 * (FR-125-06, NFR-125-02, S-125-06, S-125-07).
 */
class McpAlbumToolsTest extends BaseMcpTest
{
	protected function tearDown(): void
	{
		Configs::set('photos_per_page', 100);
		Configs::set('albums_per_page', 30);
		parent::tearDown();
	}

	public function testToolsAreListed(): void
	{
		$names = $this->listToolNames($this->tokenFor($this->userMayUpload1));

		self::assertContains('list_albums', $names);
		self::assertContains('get_album', $names);
	}

	public function testListAlbumsShowsOwnAndSharedAlbumsOnly(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload2), 'list_albums');

		$albums = collect($result['albums'])->keyBy('id');
		self::assertTrue($albums[$this->album2->id]['is_own']);
		self::assertFalse($albums[$this->album1->id]['is_own'], 'album1 is shared with userMayUpload2');
		self::assertFalse($albums->has($this->album3->id));
		self::assertFalse($albums->has($this->album5->id));
		$ids = array_column($result['albums'], 'id');
		self::assertLessThan(array_search($this->album1->id, $ids, true), array_search($this->album2->id, $ids, true), 'own albums come first');
		self::assertNotEmpty($result['smart_albums']);
		self::assertSame(1, $result['page']);
		self::assertFalse($result['has_more']);
	}

	public function testListAlbumsShowsTagAlbumsAndAlbumSummaries(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'list_albums');

		self::assertContains($this->tagAlbum1->id, array_column($result['tag_albums'], 'id'));
		$album1 = collect($result['albums'])->firstWhere('id', $this->album1->id);
		self::assertSame($this->album1->title, $album1['title']);
		self::assertSame(2, $album1['num_photos']);
		self::assertSame(1, $album1['num_albums']);
		self::assertTrue($album1['is_own']);
	}

	public function testListAlbumsPaginatesAlbums(): void
	{
		Configs::set('albums_per_page', 1);
		$token = $this->tokenFor($this->userMayUpload2);

		$first = $this->callToolOk($token, 'list_albums');
		self::assertCount(1, $first['albums']);
		self::assertTrue($first['has_more']);
		self::assertGreaterThanOrEqual(2, $first['total'], 'album2 (own) and album1 (shared)');

		$second = $this->callToolOk($token, 'list_albums', ['page' => 2]);
		self::assertCount(1, $second['albums']);
		self::assertNotSame($first['albums'][0]['id'], $second['albums'][0]['id']);

		$last = $this->callToolOk($token, 'list_albums', ['page' => $first['total']]);
		self::assertCount(1, $last['albums']);
		self::assertFalse($last['has_more']);
	}

	public function testGetAlbumReturnsSubAlbumsBucketsAndPhotos(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'get_album', ['album_id' => $this->album1->id]);

		self::assertSame($this->album1->id, $result['album']['id']);
		self::assertSame('album', $result['album']['kind']);
		self::assertTrue($result['album']['is_own']);
		self::assertSame([$this->subAlbum1->id], array_column($result['albums'], 'id'));
		self::assertSame(1, $result['albums_page']['total']);
		self::assertEqualsCanonicalizing([$this->photo1->id, $this->photo1b->id], array_column($result['photos'], 'id'));
		self::assertFalse($result['photos_truncated']);
		self::assertNotEmpty($result['buckets']);
		self::assertSame(2, array_sum(array_column($result['buckets'], 'count')));
		self::assertArrayHasKey('label', $result['buckets'][0]);
	}

	public function testGetAlbumTruncatesPhotos(): void
	{
		Configs::set('photos_per_page', 1);

		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'get_album', ['album_id' => $this->album1->id]);

		self::assertCount(1, $result['photos']);
		self::assertTrue($result['photos_truncated']);
	}

	public function testGetAlbumBucketReturnsThatBucket(): void
	{
		$token = $this->tokenFor($this->userMayUpload1);
		$buckets = $this->callToolOk($token, 'get_album', ['album_id' => $this->album1->id])['buckets'];
		$bucket = $buckets[0];

		$result = $this->callToolOk($token, 'get_album', ['album_id' => $this->album1->id, 'bucket_id' => $bucket['bucket_id']]);

		self::assertCount($bucket['count'], $result['photos']);
		self::assertFalse($result['photos_truncated']);
		foreach ($result['photos'] as $photo) {
			self::assertContains($photo['id'], [$this->photo1->id, $this->photo1b->id]);
		}
	}

	public function testGetAlbumUnknownBucketHasNoPhotos(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'get_album', ['album_id' => $this->album1->id, 'bucket_id' => '1900-01']);

		self::assertSame([], $result['photos']);
	}

	public function testGetSmartAlbum(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'get_album', ['album_id' => 'unsorted']);

		self::assertSame('smart', $result['album']['kind']);
		self::assertSame([], $result['albums']);
		self::assertContains($this->photoUnsorted->id, array_column($result['photos'], 'id'));
	}

	public function testGetTagAlbum(): void
	{
		$result = $this->callToolOk($this->tokenFor($this->userMayUpload1), 'get_album', ['album_id' => $this->tagAlbum1->id]);

		self::assertSame('tag', $result['album']['kind']);
		self::assertContains($this->photo1->id, array_column($result['photos'], 'id'));
	}

	public function testGetAlbumOfAnotherUserIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userNoUpload), 'get_album', ['album_id' => $this->album1->id]);

		self::assertStringContainsString('Insufficient privileges', $error);
	}

	public function testGetAlbumWithInvalidIdIsRefused(): void
	{
		$error = $this->callToolError($this->tokenFor($this->userMayUpload1), 'get_album', ['album_id' => 'not-an-id']);

		self::assertStringContainsString('album id', $error);
	}
}
