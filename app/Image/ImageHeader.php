<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Image;

use function Safe\fclose;
use function Safe\fopen;
use function Safe\fread;
use function Safe\ftell;
use function Safe\unpack;

/**
 * Animation and transparency of a PNG or WebP image, read from its header
 * without decoding it (Feature 126, FR-126-02).
 *
 * - PNG: an `acTL` chunk before the first `IDAT` makes an animated PNG;
 *   an alpha colour type (4, 6) or a `tRNS` chunk means transparency.
 * - WebP: the animation and alpha flags of `VP8X`, or the alpha bit of `VP8L`.
 *
 * Any other content, or a header too short to tell, reads as still and opaque.
 */
final class ImageHeader
{
	private const string PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";
	/** RIFF header (12 bytes), first chunk header (8 bytes), first 5 bytes of its payload. */
	private const int WEBP_HEAD_LENGTH = 25;
	private const array PNG_ALPHA_COLOUR_TYPES = [4, 6];
	private const int VP8X_ANIMATION = 0x02;
	private const int VP8X_ALPHA = 0x10;
	/** Bit 28 of the 32-bit `VP8L` header, read from its last byte. */
	private const int VP8L_ALPHA = 0x10;

	private function __construct(
		public readonly bool $animated,
		public readonly bool $alpha,
	) {
	}

	public static function ofFile(string $path): self
	{
		$stream = fopen($path, 'rb');
		try {
			return self::read($stream);
		} finally {
			fclose($stream);
		}
	}

	/**
	 * Reads from the current position of a seekable stream, then moves back to it.
	 *
	 * @param resource $stream
	 */
	public static function read($stream): self
	{
		$start = ftell($stream);
		try {
			$head = fread($stream, max(strlen(self::PNG_SIGNATURE), self::WEBP_HEAD_LENGTH));

			return match (true) {
				str_starts_with($head, self::PNG_SIGNATURE) => self::fromPngChunks($stream, $start + strlen(self::PNG_SIGNATURE)),
				self::isWebp($head) => self::fromWebpHead($head),
				default => self::still(),
			};
		} finally {
			fseek($stream, $start);
		}
	}

	private static function still(): self
	{
		return new self(animated: false, alpha: false);
	}

	/**
	 * Walks the chunk headers up to the first `IDAT`, skipping their data.
	 *
	 * @param resource $stream
	 */
	private static function fromPngChunks($stream, int $offset): self
	{
		$animated = false;
		$alpha = false;
		while (fseek($stream, $offset) === 0 && strlen($chunk_head = fread($stream, 8)) === 8) {
			/** @var array{length:int,type:string} $chunk */
			$chunk = unpack('Nlength/a4type', $chunk_head);
			if ($chunk['type'] === 'IDAT' || $chunk['type'] === 'IEND') {
				break;
			}
			$animated = $animated || $chunk['type'] === 'acTL';
			$alpha = $alpha || $chunk['type'] === 'tRNS' || ($chunk['type'] === 'IHDR' && self::ihdrHasAlpha($stream));
			// Length, type, data, CRC.
			$offset += 4 + 4 + $chunk['length'] + 4;
		}

		return new self($animated, $alpha);
	}

	/**
	 * @param resource $stream positioned at the IHDR data
	 */
	private static function ihdrHasAlpha($stream): bool
	{
		// Width (4), height (4), bit depth (1), colour type (1).
		$ihdr = fread($stream, 10);

		return strlen($ihdr) === 10 && in_array(ord($ihdr[9]), self::PNG_ALPHA_COLOUR_TYPES, true);
	}

	private static function isWebp(string $head): bool
	{
		return strlen($head) >= self::WEBP_HEAD_LENGTH && str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP';
	}

	/**
	 * The first chunk follows the 12-byte RIFF header; its payload starts at byte 20.
	 */
	private static function fromWebpHead(string $head): self
	{
		return match (substr($head, 12, 4)) {
			'VP8X' => new self(
				animated: (ord($head[20]) & self::VP8X_ANIMATION) !== 0,
				alpha: (ord($head[20]) & self::VP8X_ALPHA) !== 0,
			),
			// Signature byte at 20, then a little-endian 32-bit header: the alpha bit is in byte 24.
			'VP8L' => new self(animated: false, alpha: (ord($head[24]) & self::VP8L_ALPHA) !== 0),
			default => self::still(),
		};
	}
}
