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

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Feature 134 (NFR-134-05, ADR-134-01): older versions of a photo's size
 * variants stay out of every reader that lists, shows or serves photos.
 *
 * Model reads get `CurrentVersionScope` for free. This test covers what the
 * scope cannot see:
 *  - raw `size_variants` reads (query builder tables and joins): each one
 *    needs its own `CurrentVersionScope::only()` call in the same file, unless
 *    the file is a reviewed all-version reader;
 *  - model reads that leave the scope (`SizeVariant::allVersions()`,
 *    `withoutGlobalScope(CurrentVersionScope::class)`): only reviewed files.
 */
class SizeVariantVersionGuardTest extends TestCase
{
	private const RAW_READ = "#(?:->|::)(?:table|join|leftJoin|rightJoin|from|joinSub)\\(\\s*'size_variants(?:'|\\s+as\\s)#";

	private const FILTER = '#CurrentVersionScope::only\\(#';

	private const OPT_OUT = '#SizeVariant::allVersions\\(\\)|withoutGlobalScope\\(CurrentVersionScope::class\\)#';

	/**
	 * Files whose raw `size_variants` reads see every version on purpose.
	 */
	private const RAW_ALL_VERSIONS = [
		// Deletes by id, whatever the version (FR-134-07).
		'app/Actions/SizeVariant/Delete.php',
		'app/DTO/Delete/PhotosToBeDeletedDTO.php',
		// Storage figures count every version (FR-134-12, Q-134-09).
		'app/Actions/Statistics/Spaces.php',
		'app/Jobs/RecomputeAlbumSizeJob.php',
		// Missing file sizes, repaired for every version (FR-134-12).
		'app/Actions/Diagnostics/Pipes/Checks/CountSizeVariantsCheck.php',
		// Moves rows between versions (ADR-134-01).
		'app/Actions/Photo/Versions/VersionShifter.php',
		// Hashes of older versions, read on purpose to find their photo (DO-134-09).
		'app/Actions/Photo/Versions/VersionChecksums.php',
		// A file a row of any version still names is not deleted (Feature 136, FR-136-09).
		'app/Actions/SizeVariant/UnnamedPaths.php',
	];

	/**
	 * Files that read size variants through the model without the scope.
	 */
	private const OPT_OUTS = [
		// Defines `allVersions()`.
		'app/Models/SizeVariant.php',
		// A buyer keeps the file they bought (FR-134-14).
		'app/Models/OrderItem.php',
		// Files of older versions are not orphans (FR-134-06).
		'app/Console/Commands/Ghostbuster.php',
		// Deletes by id (FR-134-07).
		'app/Actions/SizeVariant/Delete.php',
		// Storage operations by id or over every file (FR-134-06, FR-134-12).
		'app/Jobs/UploadSizeVariantToS3Job.php',
		'app/Console/Commands/ImageProcessing/MoveToS3.php',
		'app/Console/Commands/ImageProcessing/VariantFilesize.php',
		'app/Http/Controllers/Admin/Maintenance/MissingFileSizes.php',
		// The versions themselves (FR-134-05, FR-134-15 … 17).
		'app/Actions/Photo/Versions/DeleteVersion.php',
		'app/Actions/Photo/Versions/DiscardPendingVersion.php',
		'app/Actions/Photo/Versions/ListPhotoVersions.php',
		'app/Actions/Photo/Versions/OlderOriginal.php',
		'app/Http/Controllers/Gallery/PhotoVersionsController.php',
		// The reference variant of the stamped variant's own version, a pending set included, and files shared across versions (Feature 140, FR-140-03, FR-140-12, ADR-134-01 decision 6).
		'app/Image/Watermarker.php',
	];

	public function testEveryRawReadIsFilteredOrReviewed(): void
	{
		$violations = [];
		foreach ($this->appFiles() as $relative => $contents) {
			$violations = [...$violations, ...self::rawReadViolations($relative, $contents)];
		}

		self::assertSame([], $violations, "Raw size_variants read without CurrentVersionScope::only() (Feature 134): filter it to the current version, or list the file in RAW_ALL_VERSIONS with the reason.\n" . implode("\n", $violations));
	}

	public function testEveryScopeOptOutIsReviewed(): void
	{
		$violations = [];
		foreach ($this->appFiles() as $relative => $contents) {
			if (preg_match(self::OPT_OUT, $contents) === 1 && !in_array($relative, self::OPT_OUTS, true)) {
				$violations[] = $relative;
			}
		}

		self::assertSame([], $violations, "Size variant read leaving CurrentVersionScope (Feature 134): list the file in OPT_OUTS with the reason.\n" . implode("\n", $violations));
	}

	public function testEveryAllowedFileStillNeedsIt(): void
	{
		$root = dirname(__DIR__, 2);
		$stale = [];
		foreach (self::RAW_ALL_VERSIONS as $relative) {
			if (preg_match(self::RAW_READ, (string) file_get_contents($root . '/' . $relative)) !== 1) {
				$stale[] = $relative;
			}
		}
		foreach (self::OPT_OUTS as $relative) {
			if (preg_match(self::OPT_OUT, (string) file_get_contents($root . '/' . $relative)) !== 1) {
				$stale[] = $relative;
			}
		}

		self::assertSame([], $stale, "Allow-list entries that no longer need it: remove them.\n" . implode("\n", $stale));
	}

	public function testTheScannerFlagsAnUnfilteredJoin(): void
	{
		$filtered = "<?php\n\$q->leftJoin('size_variants as sv', fn (\$j) => CurrentVersionScope::only(\$j->on('sv.photo_id', '=', 'photos.id'), 'sv.version'));\n";
		$unfiltered = $filtered . "\$q->join(\n\t'size_variants', 'size_variants.photo_id', '=', 'photos.id'\n);\n";

		self::assertSame([], self::rawReadViolations('app/New/Reader.php', $filtered));
		self::assertSame(['app/New/Reader.php: 2 raw reads, 1 filter'], self::rawReadViolations('app/New/Reader.php', $unfiltered));
	}

	/**
	 * @return string[]
	 */
	private static function rawReadViolations(string $relative, string $contents): array
	{
		if (in_array($relative, self::RAW_ALL_VERSIONS, true)) {
			return [];
		}
		$reads = preg_match_all(self::RAW_READ, $contents);
		$filters = preg_match_all(self::FILTER, $contents);

		return $reads > $filters ? [$relative . ': ' . $reads . ' raw reads, ' . $filters . ' filter' . ($filters === 1 ? '' : 's')] : [];
	}

	/**
	 * @return \Generator<string,string> repository-relative path → contents
	 */
	private function appFiles(): \Generator
	{
		$root = dirname(__DIR__, 2);
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/app', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			yield substr($file->getPathname(), strlen($root) + 1) => (string) file_get_contents($file->getPathname());
		}
	}
}
