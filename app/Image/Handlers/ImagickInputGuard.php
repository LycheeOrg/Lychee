<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Image\Handlers;

use App\Exceptions\MediaFileUnsupportedException;
use function Safe\unpack;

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
 * is text based, so any such signature is rejected. ImageMagick also decompresses
 * gzip and bzip2 files by itself before it sniffs the content, which would hide
 * these signatures: compressed files are rejected as well. This is defence in
 * depth and does not replace a restrictive policy.xml.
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
	 * Case-sensitive prefixes (at offset 0) of compressed streams.
	 *
	 * ImageMagick decompresses gzip and bzip2 by itself; the other formats are rejected
	 * as well so that a build or delegate which decompresses them is covered too.
	 * Archives (zip, 7z) are not listed: ORA and XPS are zip containers.
	 * LZMA has no magic bytes: see {@see self::isLzma()}.
	 */
	private const array COMPRESSED_SIGNATURES = [
		"\x1F\x8B",                 // gzip (also SVGZ)
		'BZh',                      // bzip2
		"\x1F\x9D",                 // Unix compress (.Z)
		"\xFD7zXZ\x00",             // xz
		"\x28\xB5\x2F\xFD",         // Zstandard
		"\x04\x22\x4D\x18",         // LZ4
		'LZIP',                     // lzip
		"\x89LZO\x00\x0D\x0A\x1A\x0A", // lzop
	];

	/** LZMA header (properties, dictionary size, uncompressed size) and the first range coder byte. */
	private const string LZMA_HEAD_FORMAT = 'Cproperties/Vdictionary/Psize/Crange';
	private const int LZMA_HEAD_LENGTH = 14;

	/** Largest LZMA properties byte: (pb * 5 + lp) * 9 + lc with pb, lp <= 4 and lc <= 8. */
	private const int LZMA_MAX_PROPERTIES = 224;

	/** Known uncompressed sizes are below 256 GiB. */
	private const int LZMA_MAX_KNOWN_SIZE = 1 << 38;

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

		if (self::isCompressed($head)) {
			throw new MediaFileUnsupportedException('File content is compressed');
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
	 * Whether the head starts with the signature of a compressed stream.
	 *
	 * The raw head is used: decompressors read the signature at offset 0.
	 */
	private static function isCompressed(string $head): bool
	{
		return self::isLzma($head) || array_any(self::COMPRESSED_SIGNATURES, fn (string $signature): bool => str_starts_with($head, $signature));
	}

	/**
	 * Whether the head starts with an LZMA (`.lzma`) header, which has no magic bytes.
	 *
	 * Every field is checked instead: the coder properties, the dictionary size and the
	 * uncompressed size, and the range coder data, which always starts with a NUL byte.
	 * The limits on the two sizes are the ones xz uses to recognise the format.
	 */
	private static function isLzma(string $head): bool
	{
		if (strlen($head) < self::LZMA_HEAD_LENGTH) {
			return false;
		}

		/** @var array{properties:int,dictionary:int,size:int,range:int} $header */
		$header = unpack(self::LZMA_HEAD_FORMAT, $head);

		return $header['properties'] <= self::LZMA_MAX_PROPERTIES &&
			self::isLzmaDictionarySize($header['dictionary']) &&
			self::isLzmaUncompressedSize($header['size']) &&
			$header['range'] === 0;
	}

	/**
	 * Whether the dictionary size is 2^n or 2^n + 2^(n-1), which encoders write, or 2^32 - 1.
	 *
	 * Like xz, this also lets 0 through: decoders raise it to their smallest dictionary.
	 */
	private static function isLzmaDictionarySize(int $size): bool
	{
		$lowest_bit = $size & -$size;
		$rest = $size - $lowest_bit;

		return $size === 0xFFFFFFFF || $rest === 0 || $rest === $lowest_bit << 1;
	}

	/**
	 * Whether the uncompressed size is unknown (all 64 bits set) or below 256 GiB.
	 *
	 * `unpack()` reads the field as a signed integer: all bits set gives -1.
	 */
	private static function isLzmaUncompressedSize(int $size): bool
	{
		return $size === -1 || ($size >= 0 && $size < self::LZMA_MAX_KNOWN_SIZE);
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
