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

namespace Tests\Unit\Database;

use App\Models\Album;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\AbstractTestCase;

/**
 * Issue #1321: `photos.filesize` is dropped and `photos.type` is renamed to `photos.mime_type`.
 */
class PhotosSchemaCleanUpMigrationTest extends AbstractTestCase
{
	use DatabaseTransactions;

	private function migration(): object
	{
		return require base_path('database/migrations/2026_11_29_000001_clean_up_photos_schema.php');
	}

	/**
	 * @return string[]
	 */
	private function photoIndexes(): array
	{
		return array_map(fn (array $index) => $index['name'], Schema::getIndexes('photos'));
	}

	private function sortingConfig(): object
	{
		return DB::table('configs')->where('key', '=', 'sorting_photos_col')->first(['value', 'type_range']);
	}

	public function testFilesizeColumnIsDropped(): void
	{
		self::assertFalse(Schema::hasColumn('photos', 'filesize'));
	}

	public function testTypeColumnIsRenamedToMimeType(): void
	{
		self::assertTrue(Schema::hasColumn('photos', 'mime_type'));
		self::assertFalse(Schema::hasColumn('photos', 'type'));
	}

	public function testMimeTypeIndexReplacesTypeIndex(): void
	{
		$indexes = $this->photoIndexes();
		self::assertContains('photos_is_highlighted_mime_type_index', $indexes);
		self::assertNotContains('photos_album_id_is_highlighted_type_index', $indexes);
	}

	public function testSortingConfigRangeOffersMimeType(): void
	{
		$range = explode('|', $this->sortingConfig()->type_range);
		self::assertContains('mime_type', $range);
		self::assertNotContains('type', $range);
	}

	public function testRenameSortingValueRewritesConfigAndAlbums(): void
	{
		$album = Album::factory()->as_root()->owned_by(User::factory()->create())->create();
		$other = Album::factory()->as_root()->owned_by(User::factory()->create())->create();
		DB::table('configs')->where('key', '=', 'sorting_photos_col')->update(['value' => 'type', 'type_range' => 'created_at|taken_at|title|is_highlighted|type']);
		DB::table('base_albums')->where('id', '=', $album->id)->update(['sorting_col' => 'type']);
		DB::table('base_albums')->where('id', '=', $other->id)->update(['sorting_col' => 'title']);

		$this->migration()->renameSortingValue('type', 'mime_type');

		$config = $this->sortingConfig();
		self::assertSame('mime_type', $config->value);
		self::assertSame('created_at|taken_at|title|is_highlighted|mime_type', $config->type_range);
		self::assertSame('mime_type', DB::table('base_albums')->where('id', '=', $album->id)->value('sorting_col'));
		self::assertSame('title', DB::table('base_albums')->where('id', '=', $other->id)->value('sorting_col'));
	}

	public function testRenameSortingValueKeepsOtherSortingValue(): void
	{
		DB::table('configs')->where('key', '=', 'sorting_photos_col')->update(['value' => 'taken_at']);

		$this->migration()->renameSortingValue('type', 'mime_type');

		self::assertSame('taken_at', $this->sortingConfig()->value);
	}

	public function testRenameSortingValueReverts(): void
	{
		DB::table('configs')->where('key', '=', 'sorting_photos_col')->update(['value' => 'mime_type']);

		$this->migration()->renameSortingValue('mime_type', 'type');

		$config = $this->sortingConfig();
		self::assertSame('type', $config->value);
		self::assertContains('type', explode('|', $config->type_range));
		self::assertNotContains('mime_type', explode('|', $config->type_range));
	}
}
