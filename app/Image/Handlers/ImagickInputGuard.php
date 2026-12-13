<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Image\Handlers;

use App\Exceptions\MediaFileUnsupportedException;

/**
 * Content sniffing guard executed before untrusted bytes reach ImageMagick.
 *
 * ImageMagick picks the coder from the file content (magic bytes) and not from
 * the user-supplied extension. A file named `.jpg`, `.heic` or `.pdf` may thus
 * actually contain SVG, MSL, MVG, PostScript, a URL or an `@file` list, which
 * reach powerful coders and delegates (SSRF, local file read, command execution
 * depending on policy.xml).
 *
 * None of the formats Lychee hands to Imagick (raster images, RAW, HEIC, PSD)
 * is text based, so any such signature is rejected. This is defence in depth
 * and does not replace a restrictive policy.xml.
 */
final class ImagickInputGuard
{
	/** Number of leading bytes inspected. */
	public const int HEAD_LENGTH = 1024;

	/** Case-insensitive prefixes (after leading whitespace/BOM) of text based or indirect ImageMagick coders. */
	private const array FORBIDDEN_PREFIXES = [
		'<',                     // SVG, MSL, XML, HTML
		'%!',                    // PostScript, EPS
		'%pdf',                  // PDF (only legitimate for the dedicated PDF path)
		'push graphic-context',  // MVG
		'viewbox',               // MVG
		'@',                     // ImageMagick file list
		'http:', 'https:', 'ftp:', 'url:', 'ephemeral:', 'msl:', 'mvg:', 'svg:', 'label:', 'text:', 'caption:', 'ps:', 'eps:', 'pdf:', 'xpm:', 'inline:',
	];

	/**
	 * Rejects heads of files which are not binary raster/RAW images.
	 *
	 * @param string $head   the first bytes of the file
	 * @param bool   $is_pdf whether the file is expected to be a PDF
	 *
	 * @throws MediaFileUnsupportedException
	 */
	public static function assertHead(string $head, bool $is_pdf = false): void
	{
		if ($is_pdf) {
			if (!str_starts_with(self::normalize($head), '%pdf-')) {
				throw new MediaFileUnsupportedException('File content does not match the PDF format');
			}

			return;
		}

		// Recognised binary headers are not text: their leading size fields must not be
		// trimmed into a forbidden signature (e.g. a 60 byte `ftyp` box becomes `<ftyp`).
		if (self::isIsoBmff($head)) {
			return;
		}

		$normalized = self::normalize($head);
		foreach (self::FORBIDDEN_PREFIXES as $prefix) {
			if (str_starts_with($normalized, $prefix)) {
				throw new MediaFileUnsupportedException('File content is not a supported image format');
			}
		}
	}

	/**
	 * Strips leading whitespace, NUL bytes and BOM characters and lowercases the result.
	 *
	 * `ltrim()` removes every listed byte individually, so this must only be applied to
	 * heads which are not recognised as binary.
	 */
	private static function normalize(string $head): string
	{
		return strtolower(ltrim($head, "\xEF\xBB\xBF \t\n\r\0\x0B\f"));
	}

	/**
	 * Whether the head starts with an ISO BMFF `ftyp` box (HEIC, HEIF, AVIF, CR3, ...).
	 *
	 * The box starts with its 32 bit big-endian size. Requiring the two high bytes to be
	 * NUL keeps the size plausible and rules out every text signature ImageMagick sniffs,
	 * as those start at offset 0 or 1 with a printable byte.
	 */
	private static function isIsoBmff(string $head): bool
	{
		return str_starts_with($head, "\0\0") && substr($head, 4, 4) === 'ftyp';
	}
}
