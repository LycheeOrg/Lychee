<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Versions;

use App\Models\Photo;
use App\Models\PhotoVersionChecksum;
use App\Models\SizeVariant;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * Feature 136 (FR-136-01), Feature 134 (DO-134-09): the hashes of a photo's
 * files. Each original, of the current version or of an older one, has a
 * row with the hash of its file as stored (`checksum`) and as received
 * (`original_checksum`); a RAW variant has one with the hash of the RAW file
 * in both. A switch of version moves no row: the rows follow their variant.
 */
class VersionChecksums
{
	/**
	 * Writes the pair of a variant, and hands it to the variant.
	 */
	public function record(SizeVariant $variant, string $checksum, string $original_checksum): PhotoVersionChecksum
	{
		$row = PhotoVersionChecksum::query()->updateOrCreate(
			['size_variant_id' => $variant->id],
			['checksum' => $checksum, 'original_checksum' => $original_checksum],
		);
		$variant->setRelation('version_checksum', $row);

		return $row;
	}

	/**
	 * The photo one of whose files has one of these hashes (FR-136-06): a
	 * file of its current version or its live video first, a file of an
	 * older version otherwise.
	 *
	 * @param string[] $checksums
	 *
	 * @return array{0:Photo|null,1:bool} the photo, and whether only an older version matched
	 */
	public function duplicateOf(array $checksums): array
	{
		$current = $this->photoWithAny($checksums, false);
		if ($current !== null) {
			return [$current, false];
		}
		$older = $this->photoWithAny($checksums, true);

		return [$older, $older !== null];
	}

	/**
	 * @param string[] $checksums
	 */
	private function photoWithAny(array $checksums, bool $older_versions): ?Photo
	{
		return Photo::query()->where(function (EloquentBuilder $query) use ($checksums, $older_versions): void {
			foreach ($checksums as $checksum) {
				$query->orWhereIn('photos.id', $this->photosWith($checksum, $older_versions));
			}
			if (!$older_versions) {
				$query->orWhereIn('live_photo_checksum', $checksums);
			}
		})->first();
	}

	/**
	 * IDs of the photos one of whose files is this one: of the current
	 * version, or of the older ones only. Pending versions and a sold
	 * original detached from its photo match nothing.
	 */
	public function photosWith(string $checksum, bool $older_versions = false): Builder
	{
		$table = PhotoVersionChecksum::TABLE;

		return $this->rows($older_versions ? '>' : '=')
			->where(fn (Builder $query): Builder => $query
				->where($table . '.checksum', '=', $checksum)
				->orWhere($table . '.original_checksum', '=', $checksum));
	}

	/**
	 * IDs of the photos whose current file, as stored, is this one: they share it on disk.
	 */
	public function photosStoring(string $checksum): Builder
	{
		return $this->rows('=')->where(PhotoVersionChecksum::TABLE . '.checksum', '=', $checksum);
	}

	private function rows(string $version_operator): Builder
	{
		return PhotoVersionChecksum::query()->toBase()
			->join('size_variants', 'size_variants.id', '=', PhotoVersionChecksum::TABLE . '.size_variant_id')
			->whereNotNull('size_variants.photo_id')
			->where('size_variants.version', $version_operator, SizeVariant::CURRENT_VERSION)
			->select('size_variants.photo_id');
	}
}
