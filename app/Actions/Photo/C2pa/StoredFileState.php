<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\C2pa;

use App\Models\SizeVariant;
use function Safe\fileinode;
use function Safe\filemtime;
use function Safe\filesize;

/**
 * Which file a size variant holds at one moment (Feature 138, FR-138-16):
 * two states tell whether Lychee rewrote the file in between.
 *
 * A resize gives the variant another path; embedding metadata, which only
 * writes to local disks, replaces the file at the same path. A file that
 * only moved to another disk, or is gone, was not rewritten.
 */
final readonly class StoredFileState
{
	/**
	 * @param string|null $short_path `null` when the variant does not exist
	 * @param string|null $identity   inode, size and modification time; `null` when the file is not on a local disk
	 */
	private function __construct(
		private ?string $short_path,
		private ?string $identity,
	) {
	}

	public static function of(int $size_variant_id): self
	{
		// Read again each time, whatever its version.
		$variant = SizeVariant::query()->withoutGlobalScopes()->find($size_variant_id);

		return new self($variant?->short_path, $variant === null ? null : self::identityOf($variant));
	}

	public function isRewrittenIn(self $later): bool
	{
		if ($this->short_path === null || $later->short_path === null) {
			return false;
		}

		return $this->short_path !== $later->short_path ||
			($this->identity !== null && $later->identity !== null && $this->identity !== $later->identity);
	}

	private static function identityOf(SizeVariant $variant): ?string
	{
		try {
			$file = $variant->getFile();
			if (!$file->isLocalFile()) {
				return null;
			}
			$path = $file->toLocalFile()->getPath();
			clearstatcache(true, $path);

			return implode('|', [fileinode($path), filesize($path), filemtime($path)]);
		} catch (\Throwable) {
			return null;
		}
	}
}
