<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\Rights;

use App\Assets\Features;
use App\Contracts\Models\AbstractAlbum;
use App\Models\Album;
use App\Policies\AlbumPolicy;
use App\SmartAlbums\HighlightedAlbum;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class AlbumRightsResource extends Data
{
	public bool $can_edit = false;
	public bool $can_share = false;
	public bool $can_share_with_users = false;
	public bool $can_download = false;
	public bool $can_upload = false;
	public bool $can_move = false;
	public bool $can_move_content = false;
	public bool $can_merge = false;
	public bool $can_delete = false;
	public bool $can_transfer = false;
	public bool $can_access_original = false;
	public bool $can_pasword_protect = false;
	public bool $can_import_from_server = false;
	public bool $can_make_purchasable = false;
	public bool $can_view_album_people = false;
	public bool $can_trigger_scan = false;
	public bool $can_assign_face = false;
	public bool $can_batch_face_ops = false;
	public bool $can_highlight = false;
	public bool $can_cull = false;
	public bool $can_see_highlight = false;
	// Feature 132 (FR-132-09): Lightroom edits of the album's photos.
	public bool $can_see_lightroom = false;
	public bool $can_export_lightroom_preset = false;
	// Feature 138 (FR-138-10): Content Credentials of the album's photos.
	public bool $can_see_c2pa = false;
	// Feature 133 (FR-133-11): album comments.
	public bool $can_read_comments = false;
	public bool $can_comment = false;

	/**
	 * Given an album, returns the access rights associated to it.
	 */
	public function __construct(
		?AbstractAlbum $abstract_album,
	) {
		$this->can_edit = Gate::check(AlbumPolicy::CAN_EDIT, [AbstractAlbum::class, $abstract_album]);
		$this->can_share = Gate::check(AlbumPolicy::CAN_SHARE, [AbstractAlbum::class, $abstract_album]);
		$this->can_share_with_users = Gate::check(AlbumPolicy::CAN_SHARE_WITH_USERS, [AbstractAlbum::class, $abstract_album]);
		$this->can_download = Gate::check(AlbumPolicy::CAN_DOWNLOAD, [AbstractAlbum::class, $abstract_album]);
		// Feature 129, FR-129-09: no upload into the Highlighted smart album, admins included.
		$this->can_upload = !$abstract_album instanceof HighlightedAlbum && Gate::check(AlbumPolicy::CAN_UPLOAD, [AbstractAlbum::class, $abstract_album]);
		$this->can_delete = Gate::check(AlbumPolicy::CAN_DELETE, [AbstractAlbum::class, $abstract_album]);
		// The move grant on an album covers its content.
		// can_move: this album may be moved (grant on its parent).
		// can_move_content: its photos and sub-albums may be moved out (grant on the album;
		// smart albums follow the upload privilege).
		// can_merge: its content leaves it and it is deleted.
		$this->can_move = Gate::check(AlbumPolicy::CAN_MOVE_ALBUM, [AbstractAlbum::class, $abstract_album]);
		$this->can_move_content = Gate::check(AlbumPolicy::CAN_MOVE, [AbstractAlbum::class, $abstract_album]);
		$this->can_merge = $abstract_album instanceof Album && $this->can_move_content && $this->can_delete;
		$this->can_transfer = Gate::check(AlbumPolicy::CAN_TRANSFER, [AbstractAlbum::class, $abstract_album]);
		$this->can_access_original = Gate::check(AlbumPolicy::CAN_ACCESS_FULL_PHOTO, [AbstractAlbum::class, $abstract_album]);
		$this->can_pasword_protect = !request()->configs()->getValueAsBool('cache_enabled');
		$this->can_import_from_server = Gate::check(AlbumPolicy::CAN_IMPORT_FROM_SERVER, [AbstractAlbum::class]);
		$this->can_make_purchasable = $this->canMakePurchasable($abstract_album);
		// Feature 129, FR-129-07: per-album highlight and cull rights.
		$this->can_highlight = Gate::check(AlbumPolicy::CAN_HIGHLIGHT, [AbstractAlbum::class, $abstract_album]);
		$this->can_cull = Gate::check(AlbumPolicy::CAN_CULL, [AbstractAlbum::class, $abstract_album]);
		// Feature 129, Q-129-37 A: display only.
		$this->can_see_highlight = Gate::check(AlbumPolicy::CAN_SEE_HIGHLIGHT, [AbstractAlbum::class, $abstract_album]);
		$this->can_see_lightroom = Gate::check(AlbumPolicy::CAN_SEE_LIGHTROOM, [AbstractAlbum::class, $abstract_album]);
		$this->can_export_lightroom_preset = Gate::check(AlbumPolicy::CAN_EXPORT_LIGHTROOM_PRESET, [AbstractAlbum::class, $abstract_album]);
		$this->can_see_c2pa = Gate::check(AlbumPolicy::CAN_SEE_C2PA, [AbstractAlbum::class, $abstract_album]);
		$this->can_read_comments = Gate::check(AlbumPolicy::CAN_READ_COMMENTS, [AbstractAlbum::class, $abstract_album]);
		$this->can_comment = Gate::check(AlbumPolicy::CAN_COMMENT, [AbstractAlbum::class, $abstract_album]);

		if (Features::active('ai-vision')) {
			$this->can_view_album_people = Gate::check(AlbumPolicy::CAN_VIEW_ALBUM_PEOPLE, [AbstractAlbum::class, $abstract_album]);
			$this->can_trigger_scan = Gate::check(AlbumPolicy::CAN_TRIGGER_SCAN_ON_ALBUM, [AbstractAlbum::class, $abstract_album]);
			$this->can_assign_face = Gate::check(AlbumPolicy::CAN_ASSIGN_FACE_IN_ALBUM, [AbstractAlbum::class, $abstract_album]);
			$this->can_batch_face_ops = Gate::check(AlbumPolicy::CAN_BATCH_FACE_OPS, [AbstractAlbum::class, $abstract_album]);
		}
	}

	/**
	 * Check if the user can make the album purchasable.
	 * This requires the user to be a supporter and have the relevant permission.
	 */
	public function canMakePurchasable(?AbstractAlbum $abstract_album): bool
	{
		if (config('features.webshop') === false) {
			return false;
		}

		if (!$abstract_album instanceof Album) {
			return false;
		}

		if (request()->configs()->getValueAsBool('webshop_enabled') === false) {
			return false;
		}

		if (!request()->verify()->is_pro()) {
			return false;
		}

		return Gate::check(AlbumPolicy::CAN_MAKE_PURCHASABLE, [AbstractAlbum::class]);
	}
}
