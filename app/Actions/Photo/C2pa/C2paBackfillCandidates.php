<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\C2pa;

use App\Enum\C2paCheckMode;
use App\Enum\C2paState;
use App\Enum\SizeVariantType;
use App\Metadata\C2pa\TrustStore;
use App\Models\PhotoC2pa;
use App\Models\SizeVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * The stored files a Content Credentials check takes (Feature 138,
 * FR-138-16, FR-138-18), shared by the maintenance card and
 * `lychee:validate_c2pa`, as size variants (D16): the file of each photo not
 * checked yet, those that could not be checked (`failure` set), or, for a
 * re-check, those whose verdict a newer trust list can change.
 *
 * Only files of the current version (`CurrentVersionScope`) of photos out
 * of the trash (`NotTrashedScope`), as everywhere else.
 */
class C2paBackfillCandidates
{
	private const array CHECKED_TYPES = [SizeVariantType::ORIGINAL->value, SizeVariantType::RAW->value];

	public function __construct(
		private readonly TrustStore $trust_store,
	) {
	}

	/**
	 * One file per photo whose current ORIGINAL and RAW have no row (D17):
	 * its RAW when it has one, else its ORIGINAL (D2).
	 *
	 * @return Builder<SizeVariant>
	 */
	public function unchecked(): Builder
	{
		return SizeVariant::query()
			->where(fn (Builder $query) => $query
				->where('type', '=', SizeVariantType::RAW->value)
				->orWhere(fn (Builder $query) => $query
					->where('type', '=', SizeVariantType::ORIGINAL->value)
					->whereHas('photo', fn (Builder $photo) => $photo->whereDoesntHave('size_variants', fn (Builder $variant) => $variant->where('type', '=', SizeVariantType::RAW->value)))))
			->whereHas('photo', fn (Builder $photo) => $photo->whereDoesntHave('size_variants', fn (Builder $variant) => $variant->whereIn('type', self::CHECKED_TYPES)->has('c2pa')));
	}

	/**
	 * @return Builder<PhotoC2pa>
	 */
	public function failed(): Builder
	{
		return PhotoC2pa::query()->whereNotNull('failure')->whereHas('size_variant.photo');
	}

	/**
	 * Intact manifests checked against another revision of the trust list,
	 * whose file is still the one that was checked: a signer can have
	 * joined the list, or left it. A file Lychee rewrote keeps the verdict
	 * of its upload; a manifest that does not match its file stays invalid
	 * whatever the list.
	 *
	 * @return Builder<PhotoC2pa>
	 */
	public function recheckable(): Builder
	{
		$revision = $this->trust_store->revision();

		return PhotoC2pa::query()
			->whereIn('state', [C2paState::VALID->value, C2paState::TRUSTED->value])
			->where('is_file_modified', '=', false)
			->where(fn (Builder $query) => $query->whereNull('trust_revision')->orWhere('trust_revision', '!=', $revision))
			->whereHas('size_variant.photo');
	}

	/**
	 * The next `$limit` size variant ids: unchecked by id; failed ones tried
	 * least recently first (each try stamps the row, so files that keep
	 * failing never hold back the others); re-checks oldest check first.
	 *
	 * @return Collection<int,int>
	 */
	public function next(C2paCheckMode $mode, int $limit): Collection
	{
		$ids = match ($mode) {
			C2paCheckMode::UNCHECKED => $this->unchecked()->orderBy('id')->limit($limit)->pluck('id'),
			C2paCheckMode::FAILED => $this->failed()->orderBy('updated_at')->orderBy('size_variant_id')->limit($limit)->pluck('size_variant_id'),
			C2paCheckMode::RECHECK => $this->recheckable()->orderBy('updated_at')->orderBy('size_variant_id')->limit($limit)->pluck('size_variant_id'),
		};

		return $ids->map(fn (int|string $id): int => (int) $id)->values();
	}

	/**
	 * The files to check again, oldest check first, one batch at a time: a
	 * batch is read when it is asked for, after the last file of the one
	 * before, so none is taken twice whether or not its check succeeded.
	 *
	 * @return \Generator<int,Collection<int,int>>
	 */
	public function recheckBatches(int $size): \Generator
	{
		$last = null;
		while (true) {
			$rows = $this->recheckable()
				->when($last !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
					->where('updated_at', '>', $last?->getRawOriginal('updated_at'))
					->orWhere(fn (Builder $query) => $query
						->where('updated_at', '=', $last?->getRawOriginal('updated_at'))
						->where('size_variant_id', '>', $last?->size_variant_id))))
				->orderBy('updated_at')
				->orderBy('size_variant_id')
				->limit($size)
				->get(['size_variant_id', 'updated_at']);
			if ($rows->isEmpty()) {
				return;
			}
			$last = $rows->last();

			yield $rows->toBase()->map(fn (PhotoC2pa $row): int => $row->size_variant_id);
		}
	}

	/**
	 * Every candidate id, read lazily by id: safe while queued jobs already
	 * change the rows.
	 *
	 * @return LazyCollection<int,int>
	 */
	public function all(C2paCheckMode $mode): LazyCollection
	{
		return match ($mode) {
			C2paCheckMode::UNCHECKED => $this->unchecked()->select('id')->lazyById(500)->map(fn (SizeVariant $variant): int => $variant->id),
			C2paCheckMode::FAILED => $this->failed()->select('size_variant_id')->lazyById(500)->map(fn (PhotoC2pa $row): int => $row->size_variant_id),
			C2paCheckMode::RECHECK => $this->recheckable()->select('size_variant_id')->lazyById(500)->map(fn (PhotoC2pa $row): int => $row->size_variant_id),
		};
	}
}
