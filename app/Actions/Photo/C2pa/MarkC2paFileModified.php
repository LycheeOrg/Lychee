<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\C2pa;

use App\Enum\SizeVariantType;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Records that Lychee rewrote the file whose Content Credentials were
 * checked (Feature 138, FR-138-05).
 *
 * A C2PA manifest is bound to the bytes of the file: once Lychee embeds
 * metadata, resizes or rotates it, the stored file no longer verifies. The
 * verdict of the upload is kept; this flag tells the viewer that the file
 * they download is no longer the one that was checked.
 *
 * Called from the code that rewrites files, right after it did: it never
 * throws, the rewrite is not undone for a flag.
 */
class MarkC2paFileModified
{
	/**
	 * Marks the photo when the rewritten variant is the one that was
	 * checked: the RAW variant of a photo that has one, else the ORIGINAL
	 * (D2).
	 */
	public function do(Photo $photo, SizeVariantType $rewritten): void
	{
		try {
			$checked = $photo->size_variants->getRaw() !== null ? SizeVariantType::RAW : SizeVariantType::ORIGINAL;
			if ($rewritten === $checked) {
				$this->mark([$photo->id]);
			}
		} catch (\Throwable $e) {
			self::warn([$photo->id], $e);
		}
	}

	/**
	 * Marks photos whose files were all replaced, whatever variant was
	 * checked (Rotate re-creates every size variant).
	 *
	 * @param list<string> $photo_ids
	 */
	public function all(array $photo_ids): void
	{
		try {
			$this->mark($photo_ids);
		} catch (\Throwable $e) {
			self::warn($photo_ids, $e);
		}
	}

	/**
	 * @param list<string> $photo_ids
	 */
	protected function mark(array $photo_ids): void
	{
		if ($photo_ids === []) {
			return;
		}

		// A base query: `updated_at` stays the time of the check.
		DB::table('photo_c2pa')
			->whereIn('photo_id', $photo_ids)
			->where('is_file_modified', '=', false)
			->update(['is_file_modified' => true]);
	}

	/**
	 * @param list<string> $photo_ids
	 */
	private static function warn(array $photo_ids, \Throwable $e): void
	{
		Log::warning('Content Credentials could not be validated', [
			'photo_id' => implode(',', array_slice($photo_ids, 0, 10)),
			'step' => 'mark_modified',
			'exception' => $e::class,
			'message' => $e->getMessage(),
		]);
	}
}
