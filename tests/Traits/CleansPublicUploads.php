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

namespace Tests\Traits;

use function Safe\fileowner;
use function Safe\fileperms;
use function Safe\rmdir;
use function Safe\scandir;
use function Safe\unlink;

/**
 * Leaves `public/uploads/` after each test as it was before it (Feature 120, FR-120-04).
 *
 * Laravel calls `tearDownCleansPublicUploads()` for every test whose class uses this trait,
 * directly or through another trait such as `RequiresEmptyPhotos`.
 */
trait CleansPublicUploads
{
	use InteractsWithFilesystemPermissions;

	protected function tearDownCleansPublicUploads(): void
	{
		self::cleanPublicFolders();
	}

	/**
	 * Cleans the "public" folder 'uploads'.
	 *
	 * Deletes the files tests created, except 'index.html' and '.gitignore', and removes the
	 * empty hash directories two or more levels below `public/uploads/`, so the tree does not
	 * grow from one test to the next (Feature 120, FR-120-04). `public/uploads/` and its direct
	 * children are never removed.
	 *
	 * @return void
	 */
	protected static function cleanPublicFolders(): void
	{
		self::cleanupHelper(base_path('public/uploads'), 0);
	}

	/**
	 * Whether a directory needs `chmod(02775)` to be writable again, for example after a test
	 * made it read-only. The setgid bit is ignored: the system clears it when the runner is not
	 * in the directory's group, so comparing it would `chmod` every directory every time.
	 *
	 * @param int $mode the result of `fileperms()`
	 *
	 * @return bool
	 */
	protected static function needsPermissionReset(int $mode): bool
	{
		return ($mode & 0777) !== 0775;
	}

	/**
	 * Cleans the designated directory recursively.
	 *
	 * @param string $dirPath the path of the directory
	 * @param int    $depth   0 for `public/uploads/`, 1 for its direct children, and so on
	 *
	 * @return void
	 */
	private static function cleanupHelper(string $dirPath, int $depth): void
	{
		if (!is_dir($dirPath)) {
			return;
		}
		$is_owned = fileowner($dirPath) === self::$effUserId;
		if ($is_owned && self::needsPermissionReset(fileperms($dirPath))) {
			\Safe\chmod($dirPath, 02775);
		}
		$dirEntries = scandir($dirPath);
		foreach ($dirEntries as $dirEntry) {
			if (in_array($dirEntry, ['.', '..', 'index.html', '.gitignore'], true)) {
				continue;
			}

			$dirEntryPath = $dirPath . DIRECTORY_SEPARATOR . $dirEntry;
			if (is_dir($dirEntryPath) && !is_link($dirEntryPath)) {
				self::cleanupHelper($dirEntryPath, $depth + 1);
			}
			if (is_file($dirEntryPath) || is_link($dirEntryPath)) {
				if (fileowner($dirEntryPath) === self::$effUserId) {
					unlink($dirEntryPath);
				}
			}
		}
		if (self::isRemovableHashDirectory($dirPath, $depth, $is_owned)) {
			rmdir($dirPath);
		}
	}

	/**
	 * A hash directory is removed when it is two or more levels below `public/uploads/`, owned by
	 * the runner, empty, and its parent is writable. Anything else stays in place.
	 *
	 * @param string $dirPath  the path of the directory
	 * @param int    $depth    0 for `public/uploads/`
	 * @param bool   $is_owned whether the runner owns the directory
	 *
	 * @return bool
	 */
	private static function isRemovableHashDirectory(string $dirPath, int $depth, bool $is_owned): bool
	{
		return $depth >= 2 && $is_owned && scandir($dirPath) === ['.', '..'] && is_writable(dirname($dirPath));
	}
}
