<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\C2pa;

use App\Models\Photo;
use App\Models\PhotoC2pa;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Records that Lychee rewrote a file whose Content Credentials were checked
 * (Feature 138, FR-138-05).
 *
 * A C2PA manifest is bound to the bytes of the file: once Lychee embeds
 * metadata, resizes or rotates it, the stored file no longer verifies. The
 * verdict of the upload is kept; this flag tells the viewer that the file
 * they download is no longer the one that was checked.
 *
 * The verdict belongs to the file's size variant (D16): a rewrite in place
 * flags its row; `Rotate`, which re-creates every variant, moves the photo's
 * verdict to the new ORIGINAL, flagged.
 *
 * Called from the code that rewrites files, right after it did: it never
 * throws, the rewrite is not undone for a flag.
 */
class MarkC2paFileModified
{
	public function __construct(
		private readonly C2paVerdictOfPhoto $verdicts,
	) {
	}

	/**
	 * Flags the verdict of the rewritten file, when it was checked.
	 */
	public function do(SizeVariant $rewritten): void
	{
		try {
			$this->mark([$rewritten->id]);
		} catch (\Throwable $e) {
			self::warn($rewritten->photo_id, $e);
		}
	}

	/**
	 * The photo's verdict (D17), read before its variants are deleted to be
	 * re-created: their rows go with them.
	 */
	public function takeVerdict(Photo $photo): ?PhotoC2pa
	{
		try {
			return $this->verdicts->of($photo->id);
		} catch (\Throwable $e) {
			self::warn($photo->id, $e);

			return null;
		}
	}

	/**
	 * Puts a verdict taken by {@see self::takeVerdict()} on the re-created
	 * ORIGINAL, flagged: the state and the time of the check are kept.
	 */
	public function carryOver(?PhotoC2pa $verdict, SizeVariant $recreated): void
	{
		if ($verdict === null) {
			return;
		}

		try {
			// Raw values: the report stays the JSON it was, the times those of the check.
			$row = $verdict->getAttributes();
			$row['size_variant_id'] = $recreated->id;
			$row['is_file_modified'] = true;
			PhotoC2pa::query()->insertOrIgnore($row);
		} catch (\Throwable $e) {
			self::warn($recreated->photo_id, $e);
		}
	}

	/**
	 * @param list<int> $size_variant_ids
	 */
	protected function mark(array $size_variant_ids): void
	{
		// A base query: `updated_at` stays the time of the check.
		DB::table('photo_c2pa')
			->whereIn('size_variant_id', $size_variant_ids)
			->where('is_file_modified', '=', false)
			->update(['is_file_modified' => true]);
	}

	private static function warn(?string $photo_id, \Throwable $e): void
	{
		Log::warning('Content Credentials could not be validated', [
			'photo_id' => $photo_id,
			'step' => 'mark_modified',
			'exception' => $e::class,
			'message' => $e->getMessage(),
		]);
	}
}
