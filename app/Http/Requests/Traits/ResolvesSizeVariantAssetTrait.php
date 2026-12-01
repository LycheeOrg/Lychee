<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Traits;

use App\Constants\PhotoAlbum;
use App\Enum\SizeVariantType;
use App\Models\Scopes\NotTrashedScope;
use App\Models\SizeVariant;
use App\Models\User;
use App\Services\TemporaryLinkSigner;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Shared by the binary image routes `GET /api/v3/Asset/...` (Feature 056)
 * and `GET /api/v3/Faces/{face_id}/photo/{variant}` (Feature 093,
 * ADR-093-01): the temporary-link signature check (ADR-0008) and the size
 * variant fallback walk.
 */
trait ResolvesSizeVariantAssetTrait
{
	protected const MAC_HEADER = 'X-Mac';

	protected const MAC_ATTRIBUTE = 'temporary_link_mac';

	/** Attribute selected by {@link self::resolveSizeVariant()} when given an album. */
	protected const IS_IN_ALBUM_ATTRIBUTE = 'is_in_album';

	protected ?string $mac = null;

	/**
	 * Set to true only when a required temporary-link signature is absent,
	 * malformed, invalid, expired, or in the future (FR-056-04's failure
	 * path) — i.e. when the caller failed to authenticate at all, as opposed
	 * to authenticating but being denied by PhotoPolicy.
	 * Drives the request's `failedAuthorization()` 401-vs-403 choice
	 * (FR-056-05), since the inherited `Auth::check()`-based mechanism
	 * cannot express this endpoint's required mapping.
	 */
	protected bool $signature_check_failed = false;

	/**
	 * Resolve the size variant row of `$photo_id` for `$type`.
	 *
	 * The requested type may simply never have been generated for this
	 * photo (e.g. a `small2x` variant when the source is too small to
	 * warrant a 2x thumbnail) - walk the same fallback chain
	 * PhotoAssetController::fallback() uses for a missing *file*
	 * (SizeVariantType::fallbackType()) so a missing DB *row* degrades
	 * the same way instead of 404ing outright. The controller then
	 * continues that exact chain from whichever type we resolve to here
	 * if that type's file also turns out to be missing on disk.
	 *
	 * The rows of the whole chain are read in one query. With
	 * `$membership_album_id`, that query also selects whether the photo is
	 * cataloged in that album (`photo_album`), as the boolean attribute
	 * {@link self::IS_IN_ALBUM_ATTRIBUTE} of the returned model: a selected
	 * column rather than a filter, so a photo outside the album still
	 * resolves and can be told apart from a missing row (Feature 102,
	 * FR-102-02).
	 *
	 * @throws ModelNotFoundException
	 */
	protected function resolveSizeVariant(string $photo_id, SizeVariantType $type, ?string $membership_album_id = null): SizeVariant
	{
		$chain = [$type];
		for ($next = $type->fallbackType(); $next !== null; $next = $next->fallbackType()) {
			$chain[] = $next;
		}

		// SizeVariant must stay a real model: Watermarker::get_path() and
		// the controller rely on its enum casts (type, storage_disk). We
		// still limit the hydrated columns to only what those two call
		// sites read.
		$query = SizeVariant::query()
			->select(['id', 'photo_id', 'type', 'short_path', 'short_path_watermarked', 'storage_disk'])
			->where('photo_id', '=', $photo_id)
			->whereIn('type', $chain);
		// The files of a photo waiting in the trash are not served (Feature 119, FR-119-03).
		NotTrashedScope::exclude($query->getQuery(), 'size_variants.photo_id');

		if ($membership_album_id !== null) {
			$membership = DB::table(PhotoAlbum::PHOTO_ALBUM)
				->where(PhotoAlbum::ALBUM_ID, '=', $membership_album_id)
				->where(PhotoAlbum::PHOTO_ID, '=', $photo_id);
			$query->selectRaw('exists(' . $membership->toSql() . ') as ' . self::IS_IN_ALBUM_ATTRIBUTE, $membership->getBindings())
				->withCasts([self::IS_IN_ALBUM_ATTRIBUTE => 'boolean']);
		}

		$rows = $query->get();
		foreach ($chain as $candidate) {
			$size_variant = $rows->first(fn (SizeVariant $row) => $row->type === $candidate);
			if ($size_variant !== null) {
				return $size_variant;
			}
		}

		throw new ModelNotFoundException()->setModel(SizeVariant::class);
	}

	/**
	 * Determines whether `$user` must additionally present a valid
	 * temporary-link signature to be authorized (ADR-0008).
	 *
	 * `false` for every caller — guests included — when
	 * `temporary_image_link_enabled` is off (Q-056-05): disabling the
	 * feature drops the extra signature requirement outright rather than
	 * locking guests out, so a disabled-feature guest relies solely on the
	 * ordinary `AlbumPolicy`/`PhotoPolicy` check like any other caller.
	 * Otherwise, guests are only ever authorized via a valid temporary link
	 * (FR-056-05) — there's no session to fall back on. For authenticated
	 * users, this mirrors
	 * {@link \App\Services\UrlGenerator::shouldNotUseSignedUrl()}'s
	 * generation-time predicate, re-purposed for validation.
	 */
	protected function signatureRequired(?User $user): bool
	{
		if (!$this->configs()->getValueAsBool('temporary_image_link_enabled')) {
			return false;
		}

		if ($user === null) {
			return true;
		}

		if ($user->may_administrate) {
			return $this->configs()->getValueAsBool('temporary_image_link_when_admin');
		}

		return $this->configs()->getValueAsBool('temporary_image_link_when_logged_in');
	}

	/**
	 * Validates the temporary-link signature: the feature must be globally
	 * enabled, the header must be present (FR-056-04), and the code must
	 * verify against the current time step (or its one-step grace window —
	 * see {@link TemporaryLinkSigner}), which is what bounds its freshness;
	 * there is no separate timestamp/TTL check to make here any more.
	 */
	public function isSignatureValid(): bool
	{
		if (!$this->configs()->getValueAsBool('temporary_image_link_enabled')) {
			return false;
		}

		if ($this->mac === null) {
			return false;
		}

		return new TemporaryLinkSigner()->verify($this->mac);
	}
}
