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
 * Architecture guard of Feature 121 (NFR-121-04, S-121-22).
 *
 * Each response decides on its own whether a photo is protected for the
 * viewer, so nothing else stops a new response from sending a readable
 * path. This test fails when `app/` reads a size variant URL, calls
 * `UrlGenerator::pathToUrl()` or hands out the live video outside the files
 * known to apply the rule (or to need no rule, spec Appendix A.2).
 *
 * Adding a file here is a review decision: it must either pass the protected
 * flag (`SizeVariant::urlFor()`, `pathToUrl(..., $hide_path)`) or only reach
 * owners and admins.
 */
class ProtectedPhotoUrlGuardTest extends TestCase
{
	/**
	 * Reads of a size variant model's unprotected `url`.
	 */
	private const VARIANT_URL = '#(?:get(?:Original|Medium2x|Medium|Small2x|Small|Thumb2x|Thumb|Placeholder|Live|SizeVariant)\([^)]*\)|\$(?:sv|size_variant|variant|thumb|thumb2x|placeholder|medium|medium2x|small|small2x|original|live))\??->url\b(?!\()#';

	private const PATH_TO_URL = '#->pathToUrl\(#';

	/**
	 * The live video handed out as a resource (Feature 137: it is a size variant, part of the original).
	 */
	private const LIVE_PHOTO_URL = '#getLive\(\)\??->(?:toDataResource|urlFor)\(#';

	/**
	 * @var array<string,string[]> pattern → files (relative to the repository) allowed to match it
	 */
	private const ALLOWED = [
		self::VARIANT_URL => [
			// The original only where it is the display file (no medium), so never protected.
			'app/Http/Controllers/Gallery/FrameController.php',
			'app/Http/Resources/GalleryConfigs/LandingPageResource.php',
			// Placeholders are inline `data:` URLs (A.2 N6).
			'app/Models/Extensions/Thumb.php',
			// Reads already-decided `SizeVariantResource` URLs.
			'app/Mcp/Support/Present.php',
			// Owners and admins only (A.2 N3, N4).
			'app/Http/Resources/Models/NsfwFindingResource.php',
			'app/Http/Resources/Models/ModerationResource.php',
			'app/Http/Resources/Models/ModerationEventResource.php',
			'app/Http/Resources/Models/LiveMetricsResource.php',
			'app/Http/Resources/Shop/EditablePurchasableResource.php',
			'app/Actions/Insights/ResolveInsightsThumbs.php',
			// Sent to receivers the admin configured (A.2 N5).
			'app/Listeners/WebhookListener.php',
		],
		self::PATH_TO_URL => [
			'app/Models/SizeVariant.php',
			// Direct tiles: protected photos get `null` before this call (FR-121-05).
			'app/Actions/Photo/StructOfArrays/QueryPhotoUrls.php',
			// Passes the protected flag (FR-121-08 C7).
			'app/Actions/RSS/Generate.php',
			// Full-photo access for guests only, checked in `ListSitemapPhotos` (Feature 141, ADR-141-01).
			'app/Actions/Sitemap/SitemapImages.php',
			// Admins only (A.2 N3).
			'app/Http/Resources/Models/Duplicates/Duplicate.php',
		],
		self::LIVE_PHOTO_URL => [
			// Full-photo access only (FR-121-01, FR-137-10).
			'app/Http/Resources/Models/SizeVariantsResouce.php',
		],
	];

	public function testNoUnreviewedReadOfAnImageUrl(): void
	{
		$root = dirname(__DIR__, 2);
		$violations = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/app', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			$relative = substr($file->getPathname(), strlen($root) + 1);
			$violations = [...$violations, ...self::violationsIn($relative, (string) file_get_contents($file->getPathname()))];
		}

		self::assertSame([], $violations, "Image URL read outside the Feature 121 allow-list: apply the protected rule, then list the file here.\n" . implode("\n", $violations));
	}

	public function testEveryAllowedFileStillNeedsIt(): void
	{
		$root = dirname(__DIR__, 2);
		$stale = [];
		foreach (self::ALLOWED as $pattern => $allowed) {
			foreach ($allowed as $relative) {
				if (preg_match($pattern, (string) file_get_contents($root . '/' . $relative)) !== 1) {
					$stale[] = $relative;
				}
			}
		}

		self::assertSame([], $stale, "Allow-list entries that no longer read an image URL: remove them.\n" . implode("\n", $stale));
	}

	public function testTheScannerFlagsANewRead(): void
	{
		$contents = "<?php\n\$url = \$photo->size_variants->getMedium()?->url;\n\$live = \$photo->size_variants->getLive()?->toDataResource();\n\$other = \$this->url_generator->pathToUrl(\$p, \$d, \$t);\n\$fine = \$medium->urlFor(\$is_protected);\n";

		self::assertSame(
			['app/New/Surface.php:2', 'app/New/Surface.php:3', 'app/New/Surface.php:4'],
			self::violationsIn('app/New/Surface.php', $contents),
		);
	}

	/**
	 * @return string[] `file:line` of every read not allowed for that file
	 */
	private static function violationsIn(string $relative, string $contents): array
	{
		$violations = [];
		foreach (explode("\n", $contents) as $index => $line) {
			foreach (self::ALLOWED as $pattern => $allowed) {
				if (preg_match($pattern, $line) === 1 && !in_array($relative, $allowed, true)) {
					$violations[] = $relative . ':' . ($index + 1);
				}
			}
		}

		return array_values(array_unique($violations));
	}
}
