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

namespace Tests\Unit\Testing;

use PHPUnit\Framework\Attributes\DataProvider;
use function Safe\chmod;
use function Safe\file_put_contents;
use function Safe\mkdir;
use function Safe\scandir;
use Tests\AbstractTestCase;
use Tests\Traits\CleansPublicUploads;

/**
 * The upload cleanup leaves `public/uploads/` as it found it (Feature 120, FR-120-04).
 * `zz` and `yy` are not hexadecimal, so they never clash with the hash buckets of real uploads.
 */
class CleanPublicFoldersTest extends AbstractTestCase
{
	use CleansPublicUploads;

	/**
	 * S-120-03, S-120-04: files go, empty hash directories go, the top level stays.
	 */
	public function testDeletesFilesAndPrunesEmptyHashDirectories(): void
	{
		$top_level_before = $this->topLevelEntries();
		$this->makeDirectory('public/uploads/thumb/zz/yy');
		file_put_contents(base_path('public/uploads/thumb/zz/yy/file.jpg'), 'x');
		$this->makeDirectory('public/uploads/small/zz/yy');

		self::cleanPublicFolders();

		self::assertDirectoryDoesNotExist(base_path('public/uploads/thumb/zz'));
		self::assertDirectoryDoesNotExist(base_path('public/uploads/small/zz'));
		self::assertFileExists(base_path('public/uploads/thumb/index.html'));
		self::assertSame($top_level_before, $this->topLevelEntries());
	}

	/**
	 * S-120-05: a directory a test made read-only is restored, so its files can be deleted.
	 */
	public function testRestoresReadOnlyDirectory(): void
	{
		$this->makeDirectory('public/uploads/medium/zz');
		file_put_contents(base_path('public/uploads/medium/zz/file.jpg'), 'x');
		chmod(base_path('public/uploads/medium/zz'), 0555);

		self::cleanPublicFolders();

		self::assertDirectoryDoesNotExist(base_path('public/uploads/medium/zz'));
	}

	/**
	 * S-120-05: `chmod` runs only when the permission bits differ from 0775.
	 * The setgid bit is ignored: the system clears it when the runner is not in the directory's group.
	 */
	#[DataProvider('modes')]
	public function testNeedsPermissionReset(int $mode, bool $expected): void
	{
		self::assertSame($expected, self::needsPermissionReset($mode));
	}

	/**
	 * @return array<string,array{0:int,1:bool}>
	 */
	public static function modes(): array
	{
		return [
			'0775' => [0040775, false],
			'02775' => [0042775, false],
			'0555 (read-only)' => [0040555, true],
			'0755 (git checkout)' => [0040755, true],
			'0777' => [0040777, true],
		];
	}

	/**
	 * A run interrupted before the cleanup can leave the directory behind.
	 */
	private function makeDirectory(string $path): void
	{
		if (!is_dir(base_path($path))) {
			mkdir(base_path($path), 0775, true);
		}
	}

	/**
	 * @return list<string>
	 */
	private function topLevelEntries(): array
	{
		return array_values(scandir(base_path('public/uploads')));
	}
}
