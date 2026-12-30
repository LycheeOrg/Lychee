<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Policies;

use App\Constants\AccessPermissionConstants as APC;
use App\Constants\QueryLimits;
use App\Contracts\Models\AbstractAlbum;
use App\Enum\C2paAccess;
use App\Enum\FacePermissionMode;
use App\Enum\LightroomAccess;
use App\Enum\MetricsAccess;
use App\Enum\SmartAlbumType;
use App\Enum\VisibilityLevel;
use App\Exceptions\ConfigurationKeyMissingException;
use App\Exceptions\Internal\QueryBuilderException;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\BaseAlbumImpl;
use App\Models\Extensions\BaseAlbum;
use App\Models\Photo;
use App\Models\User;
use App\Repositories\ConfigManager;
use App\Services\OwnedPhotoCheck;
use App\SmartAlbums\BaseSmartAlbum;
use App\SmartAlbums\HighlightedAlbum;
use App\SmartAlbums\TimelineAlbum;
use Illuminate\Support\Facades\Session;
use LycheeVerify\Contract\VerifyInterface;

class AlbumPolicy extends BasePolicy
{
	public const UNLOCKED_ALBUMS_SESSION_KEY = 'unlocked_albums';

	public const IS_OWNER = 'isOwner';
	public const CAN_SEE = 'canSee';
	public const CAN_ACCESS = 'canAccess';
	public const CAN_ACCESS_FULL_PHOTO = 'canAccessFullPhoto';
	public const CAN_ACCESS_MAP = 'canAccessMap';
	public const CAN_DOWNLOAD = 'canDownload';
	public const CAN_DELETE = 'canDelete';
	public const CAN_TRANSFER = 'canTransfer';
	public const CAN_CHANGE_PROTECTION_POLICY = 'canChangeProtectionPolicy';
	public const CAN_UPLOAD = 'canUpload';
	public const CAN_EDIT = 'canEdit';
	public const CAN_MOVE = 'canMove';
	public const CAN_MOVE_ALBUM = 'canMoveAlbum';
	public const CAN_MOVE_ALBUMS_ID = 'canMoveAlbumsById';
	public const CAN_MOVE_CONTENT_ID = 'canMoveContentById';
	public const CAN_EDIT_ID = 'canEditById';
	public const CAN_DELETE_ID = 'canDeleteById';
	public const CAN_SHARE = 'canShare';
	public const CAN_SHARE_WITH_USERS = 'canShareWithUsers';
	public const CAN_IMPORT_FROM_SERVER = 'canImportFromServer';
	public const CAN_IMPORT_INTO = 'canImportInto';
	public const CAN_SHARE_ID = 'canShareById';
	public const CAN_READ_METRICS = 'canReadMetrics';
	public const CAN_MAKE_PURCHASABLE = 'canMakePurchasable';
	public const CAN_HIGHLIGHT = 'canHighlight';
	public const CAN_CULL = 'canCull';
	public const CAN_SEE_CULLING = 'canSeeCulling';
	public const CAN_SEE_HIGHLIGHT = 'canSeeHighlight';
	public const CAN_SEE_LIGHTROOM = 'canSeeLightroom';
	public const CAN_EXPORT_LIGHTROOM_PRESET = 'canExportLightroomPreset';
	public const CAN_SEE_C2PA = 'canSeeC2pa';
	public const CAN_READ_COMMENTS = 'canReadComments';
	public const CAN_COMMENT = 'canComment';
	public const CAN_VIEW_ALBUM_PEOPLE = 'canViewAlbumPeople';
	public const CAN_TRIGGER_SCAN_ON_ALBUM = 'canTriggerScanOnAlbum';
	public const CAN_ASSIGN_FACE_IN_ALBUM = 'canAssignFaceInAlbum';
	public const CAN_BATCH_FACE_OPS = 'canBatchFaceOps';

	/**
	 * This ensures that current album is owned by current user.
	 */
	public function isOwner(?User $user, BaseAlbum|BaseAlbumImpl $album): bool
	{
		return $user !== null && $album->owner_id === $user->id;
	}

	/**
	 * Checks whether the currentuser can see said album.
	 *
	 * Note, at the moment this check is only needed for built-in smart
	 * albums.
	 * Hence, the method is only provided for them.
	 *
	 * Smart albums that require upload rights are also shown to users who
	 * own at least one photo (Feature 118, FR-118-16).
	 *
	 * @return bool true, if the album is visible
	 */
	public function canSee(?User $user, BaseSmartAlbum $smart_album): bool
	{
		// if $user is null then we require that the album is public.
		if ($user?->may_upload === true || $smart_album->public_permissions() !== null) {
			return true;
		}

		if ($user === null) {
			return false;
		}

		// We do not require upload rights for all albums
		$require_upload_rights = SmartAlbumType::from($smart_album->id)->require_upload_rights();

		return !$require_upload_rights || app(OwnedPhotoCheck::class)->ownsAnyPhoto($user);
	}

	/**
	 * Checks whether current user can access the album.
	 *
	 * A real albums (i.e. albums that are stored in the DB) is called
	 * _accessible_ if the current user is allowed to browse into it, i.e. if
	 * the current user may open it and see its content.
	 * An album is _accessible_ if any of the following conditions hold
	 * (OR-clause)
	 *
	 *  - the user is an admin
	 *  - the user is the owner of the album
	 *  - the album is shared with the user
	 *  - the album is public AND no password is set
	 *  - the album is public AND has been unlocked
	 *
	 * In other cases, the following holds:
	 *  - the root album is accessible by everybody
	 *  - the built-in smart albums are accessible, if
	 *     - the user is authenticated and is granted the right of uploading, or
	 *     - the album is public
	 */
	public function canAccess(?User $user, ?AbstractAlbum $album): bool
	{
		if ($album === null) {
			return true;
		}

		if ($album instanceof TimelineAlbum) {
			return $this->canAccessTimeline($user);
		}

		if (!$album instanceof BaseAlbum) {
			/** @var BaseSmartAlbum $album */
			return $this->canSee($user, $album);
		}

		if ($this->isOwner($user, $album)) {
			return true;
		}

		if ($album->current_user_permissions() !== null) {
			return true;
		}

		return $album->public_permissions() !== null && $this->isPubliclyOpen($album);
	}

	/**
	 * The public permission of the album has no password, or the album has
	 * been unlocked: only then do the public grants count.
	 */
	private function isPubliclyOpen(BaseAlbum $album): bool
	{
		return $album->public_permissions()?->password === null || $this->isUnlocked($album);
	}

	/**
	 * Checks whether the current user can access {@see TimelineAlbum} -
	 * reproduces {@see \App\Http\Requests\Timeline\IdOrDatedTimelineRequest::authorize()}'s
	 * exact predicate, which is unrelated to (and deliberately does not
	 * reuse) the upload-or-ownership {@see self::canSee()} rule every other
	 * built-in smart album goes through: an authenticated user always may,
	 * a guest only if `timeline_photos_public` is on - either way gated by
	 * the instance-wide `timeline_page_enabled` switch.
	 */
	private function canAccessTimeline(?User $user): bool
	{
		$config_manager = app(ConfigManager::class);

		if ($user === null && !$config_manager->getValueAsBool('timeline_photos_public')) {
			return false;
		}

		return $config_manager->getValueAsBool('timeline_page_enabled');
	}

	/**
	 * Check if user can access the map.
	 * Note that this is not used to determine the visibility of the header button because
	 * 1. Admin will always return true.
	 * 2. We also check if there are pictures with location data to be display in the album.
	 */
	public function canAccessMap(?User $user, ?AbstractAlbum $album): bool
	{
		$config_manager = app(ConfigManager::class);
		if (!$config_manager->getValueAsBool('map_display')) {
			return false;
		}

		if ($user === null && !$config_manager->getValueAsBool('map_display_public')) {
			return false;
		}

		return $this->canAccess($user, $album);
	}

	/**
	 * Check if current user can download the album.
	 *
	 * @throws ConfigurationKeyMissingException
	 */
	public function canDownload(?User $user, ?AbstractAlbum $abstract_album): bool
	{
		// The root album always uses the global setting
		if ($abstract_album === null) {
			$config_manager = app(ConfigManager::class);

			return $config_manager->getValueAsBool('grants_download');
		}

		// Check if user can access the album first.
		if (!$this->canAccess($user, $abstract_album)) {
			return false;
		}

		// User is logged in
		// Or User can download.
		if (!$abstract_album instanceof BaseAlbum) {
			return $user !== null || $abstract_album->public_permissions()?->grants_download === true;
		}

		return $this->isOwner($user, $abstract_album) ||
			$abstract_album->current_user_permissions()?->grants_download === true ||
			$abstract_album->public_permissions()?->grants_download === true;
	}

	/**
	 * Check if user is allowed to upload in current albumn.
	 *
	 * The owner needs the upload right too (Feature 118, FR-118-13);
	 * an upload grant works for its recipient whatever their own rights.
	 *
	 * @param User $user
	 *
	 * @throws ConfigurationKeyMissingException
	 */
	public function canUpload(?User $user, ?AbstractAlbum $abstract_album = null): bool
	{
		// Feature 129, FR-129-09: highlights live on album rows.
		if ($abstract_album instanceof HighlightedAlbum) {
			return false;
		}

		// The upload right on the root album is directly determined by the user's capabilities.
		if ($abstract_album === null || !$abstract_album instanceof BaseAlbum) {
			return $user->may_upload ?? false;
		}

		return ($this->isOwner($user, $abstract_album) && $user?->may_upload === true) ||
			$this->hasUploadGrant($user, $abstract_album);
	}

	/**
	 * Check whether the user may import from server into the given album
	 * (Feature 118, FR-118-15): their own album or one carrying an upload
	 * grant. The root is allowed: the albums created are the user's.
	 * Unlike {@see self::canUpload()}, the owner needs no upload right:
	 * the server path is the grant (FR-118-14).
	 */
	public function canImportInto(User $user, ?AbstractAlbum $abstract_album = null): bool
	{
		if (!$abstract_album instanceof BaseAlbum) {
			return $abstract_album === null;
		}

		return $this->isOwner($user, $abstract_album) || $this->hasUploadGrant($user, $abstract_album);
	}

	/**
	 * A user, group or public permission on the album grants upload. The
	 * public one counts for whoever can access the album: the password guards
	 * the access only, so a share or an unlock opens the public grant alike.
	 */
	private function hasUploadGrant(?User $user, BaseAlbum $album): bool
	{
		return $album->current_user_permissions()?->grants_upload === true ||
			($album->public_permissions()?->grants_upload === true && $this->canAccess($user, $album));
	}

	/**
	 * Checks whether the album is editable by the current user.
	 *
	 * An album is called _editable_ if the current user is allowed to edit
	 * the album's properties.
	 * This also covers adding new photos to an album.
	 * An album is _editable_ if any of the following conditions hold
	 * (OR-clause)
	 *
	 *  - the user is an admin
	 *  - the user has the edit right (`may_edit`, Feature 118) and is the owner of the album
	 *  - a user or group permission on the album grants edit
	 *  - the public permission grants edit and the user can access the album:
	 *    a password-protected one must be unlocked or shared with the user
	 *
	 * Note about built-in smart albums:
	 * The built-in smart albums (highlighted, public, recent, unsorted) do not
	 * have any editable properties.
	 * Hence, it is pointless whether a smart album is editable or not.
	 * In order to silently ignore/skip this condition for smart albums,
	 * this method always returns `true` for a smart album.
	 *
	 * @param AbstractAlbum|null $album the album; `null` designates the root album
	 */
	public function canEdit(User $user, AbstractAlbum|null $album): bool
	{
		// The root album and smart albums get a pass
		if ($album === null || $album instanceof BaseSmartAlbum) {
			return $user->may_edit;
		}

		if ($album instanceof BaseAlbum) {
			return ($this->isOwner($user, $album) && $user->may_edit) ||
				$album->current_user_permissions()?->grants_edit === true ||
				($album->public_permissions()?->grants_edit === true && $this->canAccess($user, $album));
		}

		return false;
	}

	/**
	 * Checks whether the user may move or copy the *content* of the album
	 * (its photos and sub-albums) out of it.
	 * This does not allow moving the album itself, see {@link AlbumPolicy::canMoveAlbum()}.
	 *
	 * Separate from {@link AlbumPolicy::canEdit()}: the content is movable if
	 *  - the user is the owner of the album and has the edit right, or
	 *  - a user or group permission on the album grants move.
	 *
	 * Public permissions never grant move.
	 * The root album and smart albums follow the edit right, like canEdit.
	 *
	 * @param AbstractAlbum|null $album the album; `null` designates the root album
	 */
	public function canMove(User $user, AbstractAlbum|null $album): bool
	{
		if ($album === null || $album instanceof BaseSmartAlbum) {
			return $user->may_edit;
		}

		if ($album instanceof BaseAlbum) {
			return ($this->isOwner($user, $album) && $user->may_edit) ||
				$album->current_user_permissions()?->grants_move === true;
		}

		return false;
	}

	/**
	 * Checks whether the album itself may be moved.
	 *
	 * Like {@link AlbumPolicy::canDelete()}, this is decided by the parent:
	 * an album is part of its parent's content, so moving it requires
	 *  - the user to own the album and have the edit right, or
	 *  - a user or group permission on the parent granting move.
	 *
	 * A root album has no parent: only its owner may move it.
	 */
	public function canMoveAlbum(User $user, ?AbstractAlbum $abstract_album = null): bool
	{
		if (!$abstract_album instanceof Album) {
			return false;
		}

		if ($this->isOwner($user, $abstract_album)) {
			return $user->may_edit;
		}

		if ($abstract_album->parent_id === null) {
			return false;
		}

		return AccessPermission::query()
			->where(APC::BASE_ALBUM_ID, '=', $abstract_album->parent_id)
			->where(
				fn ($query) => $query->where(APC::USER_ID, '=', $user->id)
					->orWhereIn(APC::USER_GROUP_ID, $user->user_groups->pluck('id'))
			)
			->where(APC::GRANTS_MOVE, '=', true)
			->exists();
	}

	/**
	 * Check if user is allowed to USE delete in current albumn.
	 *
	 * @throws ConfigurationKeyMissingException
	 */
	public function canDelete(User $user, ?AbstractAlbum $abstract_album = null): bool
	{
		if ($abstract_album instanceof BaseSmartAlbum) {
			return $user->may_edit;
		}

		if (!$abstract_album instanceof Album) {
			return $user->may_edit;
		}

		if ($this->isOwner($user, $abstract_album)) {
			return $user->may_edit;
		}

		return AccessPermission::query()
			->where(APC::BASE_ALBUM_ID, '=', $abstract_album->parent_id)
			->where(
				fn ($query) => $query->where(APC::USER_ID, '=', $user->id)
					->orWhereIn(APC::USER_GROUP_ID, $user->user_groups->pluck('id'))
			)
			->where(APC::GRANTS_DELETE, '=', true)
			->count() >= 1;
	}

	/**
	 * Check if user is allowed to USE transfer in current album.
	 *
	 * Handing an album over gives another user access to it:
	 * owner with the share right (Feature 118, FR-118-04).
	 *
	 * @throws ConfigurationKeyMissingException
	 */
	public function canTransfer(User $user, ?AbstractAlbum $base_album = null): bool
	{
		if (!$base_album instanceof BaseAlbum) {
			return false;
		}

		return $user->may_share && $this->isOwner($user, $base_album);
	}

	/**
	 * Checks whether the user may change the protection policy of the album:
	 * public visibility, link requirement, password, NSFW flag and the grants
	 * of the public share.
	 *
	 * This is a sharing decision, so it is reserved to the owner with the
	 * share right, like sharing with users (Feature 118, FR-118-03).
	 * Smart albums have no owner: only admins (via `before()`).
	 */
	public function canChangeProtectionPolicy(User $user, ?AbstractAlbum $abstract_album = null): bool
	{
		if (!$abstract_album instanceof BaseAlbum) {
			return false;
		}

		return $user->may_share && $this->isOwner($user, $abstract_album);
	}

	/**
	 * Checks whether the album-user has the full photo access.
	 *
	 * A user, group or public permission on the album grants it. The public
	 * one counts for whoever can access the album: the password guards the
	 * access only, so a share or an unlock opens the public grant alike.
	 */
	public function canAccessFullPhoto(?User $user, ?AbstractAlbum $abstract_album): bool
	{
		if ($abstract_album === null || $abstract_album instanceof BaseSmartAlbum) {
			$config_manager = app(ConfigManager::class);

			return $config_manager->getValueAsBool('grants_full_photo_access');
		}

		/** @var BaseAlbum $abstract_album */
		if ($this->isOwner($user, $abstract_album)) {
			return true;
		}

		return $abstract_album->current_user_permissions()?->grants_full_photo_access === true ||
			($abstract_album->public_permissions()?->grants_full_photo_access === true && $this->canAccess($user, $abstract_album));
	}

	/**
	 * Checks whether the designated albums are editable by the current user.
	 *
	 * See {@link AlbumQueryPolicy::isEditable()} for the definition
	 * when an album is editable.
	 *
	 * This method is mostly only useful during deletion of albums, when no
	 * album models are loaded for efficiency reasons.
	 * If an album model is required anyway (because it shall be edited),
	 * then first load the album once and use
	 * {@link AlbumQueryPolicy::isEditable()}
	 * instead in order to avoid several DB requests.
	 *
	 * @param array<int,string> $album_ids
	 *
	 * @throws QueryBuilderException
	 */
	public function canEditById(User $user, array $album_ids): bool
	{
		$album_ids = $this->uniquify($album_ids);
		$num_albums = count($album_ids);

		if ($num_albums === 0) {
			return $user->may_edit;
		}

		if (
			BaseAlbumImpl::query()
				->whereIn('id', $album_ids)
				->where('owner_id', '=', $user->id)
				->count() === $num_albums
		) {
			return $user->may_edit;
		}

		return $this->countGrantedById($user, $album_ids, APC::GRANTS_EDIT) === $num_albums;
	}

	/**
	 * Checks whether the designated albums may be deleted by the current user.
	 *
	 * An album is part of its parent's content, so, like
	 * {@link AlbumPolicy::canDelete()}, each album is deletable if
	 *  - the user owns it and has the edit right, or
	 *  - a user or group permission on its parent grants delete.
	 *
	 * An album without parent (root, tag, person album) can only be deleted
	 * by its owner.
	 *
	 * @param array<int,string> $album_ids
	 *
	 * @throws QueryBuilderException
	 */
	public function canDeleteById(User $user, array $album_ids): bool
	{
		return $this->hasGrantOnParentsById($user, $album_ids, APC::GRANTS_DELETE);
	}

	/**
	 * Checks whether the designated albums themselves may be moved:
	 * aggregate counterpart of {@link AlbumPolicy::canMoveAlbum()}, the move
	 * grant on each parent.
	 *
	 * @param array<int,string> $album_ids
	 */
	public function canMoveAlbumsById(User $user, array $album_ids): bool
	{
		return $this->hasGrantOnParentsById($user, $album_ids, APC::GRANTS_MOVE);
	}

	/**
	 * Checks whether the user may delete the *content* (photos) of every
	 * designated album. Used for deleting photos, with the albums containing
	 * them.
	 *
	 * @param array<int,string> $album_ids
	 *
	 * @throws QueryBuilderException
	 */
	public function canDeleteContentById(User $user, array $album_ids): bool
	{
		return $this->hasGrantOnAllById($user, $album_ids, APC::GRANTS_DELETE);
	}

	/**
	 * Checks whether the user may move the *content* (photos, sub-albums) out of
	 * every designated album: aggregate counterpart of
	 * {@link AlbumPolicy::canMove()} for regular, tag and person albums.
	 *
	 * @param array<int,string> $album_ids
	 */
	public function canMoveContentById(User $user, array $album_ids): bool
	{
		return $this->hasGrantOnAllById($user, $album_ids, APC::GRANTS_MOVE);
	}

	/**
	 * True when every designated album is either owned by the user (who then
	 * needs the edit right) or has a parent on which a user or group
	 * permission carries $grant. Albums without parent: owner only.
	 *
	 * Two queries per chunk of {@link QueryLimits::ID_CHUNK_SIZE} albums.
	 *
	 * @param array<int,string> $album_ids
	 */
	private function hasGrantOnParentsById(User $user, array $album_ids, string $grant): bool
	{
		$album_ids = array_values($this->uniquify($album_ids));

		if ($album_ids === []) {
			return $user->may_edit;
		}

		$rows = collect(array_chunk($album_ids, QueryLimits::ID_CHUNK_SIZE))->flatMap(
			fn (array $chunk) => BaseAlbumImpl::query()
				->leftJoin('albums', 'albums.id', '=', 'base_albums.id')
				->whereIn('base_albums.id', $chunk)
				->select(['base_albums.id', 'base_albums.owner_id', 'albums.parent_id'])
				->toBase()
				->get()
		);

		if ($rows->count() !== count($album_ids)) {
			return false;
		}

		$foreign = $rows->filter(fn ($row): bool => (int) $row->owner_id !== $user->id);
		if ($foreign->count() < $rows->count() && !$user->may_edit) {
			return false;
		}

		if ($foreign->contains(fn ($row): bool => $row->parent_id === null)) {
			return false;
		}

		/** @var array<int,string> $parent_ids */
		$parent_ids = $foreign->pluck('parent_id')->unique()->values()->all();

		return $parent_ids === [] || $this->countGrantedById($user, $parent_ids, $grant) === count($parent_ids);
	}

	/**
	 * True when every designated album is either owned by the user (who then
	 * needs the edit right) or carries $grant in a user or group
	 * permission. Two queries per chunk of {@link QueryLimits::ID_CHUNK_SIZE} albums.
	 *
	 * @param array<int,string> $album_ids
	 */
	private function hasGrantOnAllById(User $user, array $album_ids, string $grant): bool
	{
		$album_ids = array_values($this->uniquify($album_ids));

		if ($album_ids === []) {
			return $user->may_edit;
		}

		$owned_ids = [];
		foreach (array_chunk($album_ids, QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			$owned_ids = array_merge($owned_ids, BaseAlbumImpl::query()
				->whereIn('id', $chunk)
				->where('owner_id', '=', $user->id)
				->pluck('id')
				->all());
		}

		if ($owned_ids !== [] && !$user->may_edit) {
			return false;
		}

		$foreign_ids = array_values(array_diff($album_ids, $owned_ids));

		return $foreign_ids === [] || $this->countGrantedById($user, $foreign_ids, $grant) === count($foreign_ids);
	}

	/**
	 * Number of the designated albums on which a user or group permission of
	 * $user carries $grant.
	 *
	 * Albums are counted per chunk of {@link QueryLimits::ID_CHUNK_SIZE}: the
	 * chunks do not overlap and each counts distinct albums, so the sum stays
	 * right when one album matches several groups. Groups are matched through
	 * a subquery that binds the user id only, whatever the number of groups
	 * of the user (FR-112-11).
	 *
	 * @param array<int,string> $album_ids
	 */
	private function countGrantedById(User $user, array $album_ids, string $grant): int
	{
		$count = 0;
		foreach (array_chunk(array_values(array_unique($album_ids)), QueryLimits::ID_CHUNK_SIZE) as $chunk) {
			$count += AccessPermission::query()
				->whereIn(APC::BASE_ALBUM_ID, $chunk)
				->where(
					fn ($query) => $query->where(APC::USER_ID, '=', $user->id)
						->orWhereIn(APC::USER_GROUP_ID, fn ($groups) => $groups
							->select('user_group_id')
							->from('users_user_groups')
							->where('user_id', '=', $user->id))
				)
				->where($grant, '=', true)
				->distinct()
				->count(APC::BASE_ALBUM_ID);
		}

		return $count;
	}

	/**
	 * Check if user can share selected album with to public.
	 */
	public function canShare(?User $user, ?AbstractAlbum $abstract_album): bool
	{
		// should not be the case, but well.
		if ($abstract_album === null) {
			return true;
		}

		$config_manager = app(ConfigManager::class);
		if ($config_manager->getValueAsBool('share_button_visible')) {
			return true;
		}

		if (!$abstract_album instanceof BaseAlbum) {
			return false;
		}

		return $this->isOwner($user, $abstract_album);
	}

	/**
	 * Check if user can share selected album with another user.
	 */
	public function canShareWithUsers(User $user, AbstractAlbum|BaseAlbumImpl|null $abstract_album): bool
	{
		if ($user->may_share !== true) {
			return false;
		}

		// If this is null, this means that we are looking at the list: it holds
		// the user's own shares, possibly none. No album query, so that the root
		// rights stay query-free (Feature 062, Feature 118 FR-118-05).
		if ($abstract_album === null) {
			return true;
		}

		if (!$abstract_album instanceof BaseAlbum && !$abstract_album instanceof BaseAlbumImpl) {
			return false;
		}

		return $this->isOwner($user, $abstract_album);
	}

	/**
	 * Check if user can share selected albums with other users.
	 * Only an owner with the share right can share (Feature 118, FR-118-02).
	 *
	 * @param array<int,string> $album_ids
	 *
	 * @throws ConfigurationKeyMissingException
	 */
	public function canShareById(User $user, array $album_ids): bool
	{
		if (!$user->may_share) {
			return false;
		}

		$album_ids = $this->uniquify($album_ids);
		$num_albums = count($album_ids);

		if ($num_albums === 0) {
			return false;
		}

		return BaseAlbumImpl::query()
			->whereIn('id', $album_ids)
			->where('owner_id', '=', $user->id)
			->count() === $num_albums;
	}

	/**
	 * Admins skip every check except import from server,
	 * which also needs a server path (Feature 115, FR-115-03).
	 *
	 * @param string $ability
	 */
	public function before(?User $user, $ability): ?bool
	{
		if ($ability === self::CAN_IMPORT_FROM_SERVER) {
			return null;
		}

		// Feature 129: these hold for regular albums only (and cull on Pro
		// only), admins included, so they decide for admins themselves.
		if (in_array($ability, [self::CAN_HIGHLIGHT, self::CAN_CULL, self::CAN_SEE_CULLING], true)) {
			return null;
		}

		// Feature 132: Supporter Edition, `lightroom_enabled` and the export
		// level `none` stop admins too (FR-132-07, FR-132-08, D4).
		if (in_array($ability, [self::CAN_SEE_LIGHTROOM, self::CAN_EXPORT_LIGHTROOM_PRESET], true)) {
			return null;
		}

		// Feature 138: `c2pa_enabled` off stops admins too (FR-138-09, D15).
		if ($ability === self::CAN_SEE_C2PA) {
			return null;
		}

		// Feature 133: Pro, the instance switch and the album switch stop
		// admins too (FR-133-01, D10).
		if (in_array($ability, [self::CAN_READ_COMMENTS, self::CAN_COMMENT], true)) {
			return null;
		}

		return parent::before($user, $ability);
	}

	/**
	 * Check whether user can import from server (Feature 115, FR-115-03,
	 * amended by Feature 118, FR-118-14).
	 *
	 * The feature must not be disabled in the .env config and the user must
	 * have a server path: set by the server owner only, it is the grant.
	 */
	public function canImportFromServer(User $user): bool
	{
		return config('features.disable-import-from-server', true) === false &&
			$user->server_path !== null;
	}

	// The following methods are not to be called by Gate.

	/**
	 * Pushes an album onto the stack of unlocked albums.
	 */
	public function unlock(BaseAlbum|BaseAlbumImpl $album): void
	{
		Session::push(self::UNLOCKED_ALBUMS_SESSION_KEY, $album->id);
	}

	/**
	 * Check whether the given album has previously been unlocked.
	 */
	public function isUnlocked(BaseAlbum|BaseAlbumImpl $album): bool
	{
		return in_array($album->id, self::getUnlockedAlbumIDs(), true);
	}

	/**
	 * @return string[]
	 */
	public static function getUnlockedAlbumIDs(): array
	{
		$unlocked_album_ids = Session::get(self::UNLOCKED_ALBUMS_SESSION_KEY, []);
		// We sort the array to ensure that the order of the IDs is consistent,
		// which can be important for caching or comparison purposes.
		sort($unlocked_album_ids);

		return $unlocked_album_ids;
	}

	/**
	 * Remove root and smart albums, as they get a pass.
	 * Make IDs unique as otherwise count will fail.
	 *
	 * @param array<int,string> $album_ids
	 *
	 * @return array<int,string>
	 */
	private function uniquify(array $album_ids): array
	{
		return array_diff(
			array_unique($album_ids),
			array_keys(SmartAlbumType::values()),
			[null]
		);
	}

	/**
	 * Check whether the user can read the metrics of the album.
	 */
	public function canReadMetrics(?User $user, AbstractAlbum $album): bool
	{
		if (!$album instanceof BaseAlbum) {
			return false;
		}

		$config_manager = app(ConfigManager::class);
		$access_level = $config_manager->getValueAsEnum('metrics_access', MetricsAccess::class);

		return match ($access_level) {
			MetricsAccess::PUBLIC => true,
			MetricsAccess::LOGGED_IN => $user !== null,
			MetricsAccess::OWNER => $user !== null && $album->owner_id === $user->id,
			MetricsAccess::ADMIN => $user?->may_administrate === true,
			default => false,
		};
	}

	/**
	 * Whether the user may highlight photos in the album (Feature 129, FR-129-07, ADR-129-02).
	 *
	 * Regular albums only. The user must access the album (a locked album must be
	 * unlocked) and either edit it (admin, owner with `may_edit`, `grants_edit`)
	 * or hold `grants_highlight` through their own, a group's or the public permission.
	 */
	public function canHighlight(?User $user, ?AbstractAlbum $album): bool
	{
		return $this->mayWritePerAlbumState($user, $album, APC::GRANTS_HIGHLIGHT);
	}

	/**
	 * Whether the user may set cull statuses and colour labels in the album
	 * (Feature 129, FR-129-07, FR-129-15): Pro and `culling_enabled` only
	 * (FR-129-21), regular albums only, the user accesses the album and either
	 * edits it or holds `grants_cull`.
	 */
	public function canCull(?User $user, ?AbstractAlbum $album): bool
	{
		return $this->isPro() && app(ConfigManager::class)->getValueAsBool('culling_enabled') && $this->mayWritePerAlbumState($user, $album, APC::GRANTS_CULL);
	}

	/**
	 * Whether the user receives the album's cull statuses and colour labels
	 * (Feature 129, FR-129-08): a regular album they may access, and the
	 * `culling_visibility` setting names them (Q-129-32 B): anyone, logged-in
	 * users, or users who may edit the album. Admins always. No grant counts:
	 * `grants_cull` and `grants_highlight` are write rights only. Every
	 * edition: only setting the values needs Pro (FR-129-15, Q-129-28). While
	 * `culling_enabled` is off nobody does, admins included (FR-129-21).
	 */
	public function canSeeCulling(?User $user, ?AbstractAlbum $album): bool
	{
		if (!$album instanceof Album || !app(ConfigManager::class)->getValueAsBool('culling_enabled')) {
			return false;
		}

		if ($user?->may_administrate === true) {
			return true;
		}

		if (!$this->canAccess($user, $album)) {
			return false;
		}

		$visibility = app(ConfigManager::class)->getValueAsEnum('culling_visibility', VisibilityLevel::class) ?? VisibilityLevel::EDITOR;

		return match ($visibility) {
			VisibilityLevel::ANONYMOUS => true,
			VisibilityLevel::AUTHENTICATED => $user !== null,
			VisibilityLevel::EDITOR => $user !== null && $this->canEdit($user, $album),
		};
	}

	/**
	 * Whether the user sees highlights in the album: the ⚑ flag and the
	 * highlighted filter, display only (Feature 129, FR-129-08, Q-129-37 A).
	 * The `highlight_visibility` setting names them (Q-129-36 A): anyone who
	 * may access the album, logged-in users, or users who may edit it
	 * ({@see self::canEdit()}: `may_edit` for smart albums and the root).
	 * Admins always, through {@see BasePolicy::before()}.
	 */
	public function canSeeHighlight(?User $user, ?AbstractAlbum $album): bool
	{
		if (!$this->canAccess($user, $album)) {
			return false;
		}

		$visibility = app(ConfigManager::class)->getValueAsEnum('highlight_visibility', VisibilityLevel::class) ?? VisibilityLevel::EDITOR;

		return match ($visibility) {
			VisibilityLevel::ANONYMOUS => true,
			VisibilityLevel::AUTHENTICATED => $user !== null,
			VisibilityLevel::EDITOR => $user !== null && $this->canEdit($user, $album),
		};
	}

	/**
	 * Shared rule of {@see self::canHighlight()} and {@see self::canCull()}:
	 * a regular album the user accesses, which they edit or hold `$grant` on.
	 *
	 * @param APC::GRANTS_HIGHLIGHT|APC::GRANTS_CULL $grant
	 */
	private function mayWritePerAlbumState(?User $user, ?AbstractAlbum $album, string $grant): bool
	{
		if (!$album instanceof Album) {
			return false;
		}

		if ($user?->may_administrate === true) {
			return true;
		}

		return $this->canAccess($user, $album) && $this->editsOrHolds($user, $album, $grant);
	}

	/**
	 * Whether the user edits the album ({@see self::canEdit()}: owner with
	 * `may_edit`, `grants_edit`) or holds `$grant` through their own, a group's
	 * or the public permission: edit implies highlight and cull (FR-129-07).
	 *
	 * @param APC::GRANTS_HIGHLIGHT|APC::GRANTS_CULL $grant
	 */
	private function editsOrHolds(?User $user, BaseAlbum $album, string $grant): bool
	{
		if ($user !== null && $this->canEdit($user, $album)) {
			return true;
		}

		$own = $album->current_user_permissions();
		$public = $album->public_permissions();

		return match ($grant) {
			APC::GRANTS_HIGHLIGHT => $own?->grants_highlight === true || $public?->grants_highlight === true,
			APC::GRANTS_CULL => $own?->grants_cull === true || $public?->grants_cull === true,
		};
	}

	/**
	 * Whether the user may see the Lightroom edits of the album's photos
	 * (Feature 132, FR-132-07): Supporter Edition, `lightroom_enabled` on,
	 * the album accessible, and the `lightroom_visibility` level passed.
	 * Admins pass every level.
	 *
	 * In an album without owner (smart albums, Unsorted) `owner` means the
	 * photo owner (Q-132-05 A): with `$photo_id` it is checked, without it
	 * the album-level right is true for any logged-in user and the caller
	 * checks the photo. Admins need no album (the Lightroom requests load
	 * none for them).
	 */
	public function canSeeLightroom(?User $user, ?AbstractAlbum $album, ?string $photo_id = null): bool
	{
		return $this->lightroomLevelAllows($user, $album, $photo_id, 'lightroom_visibility');
	}

	/**
	 * Whether the user may export a Lightroom edit as a preset (Feature 132,
	 * FR-132-08): they may see it, and the `lightroom_preset_export` level
	 * passes; `none` stops everyone, admins included (D4).
	 */
	public function canExportLightroomPreset(?User $user, ?AbstractAlbum $album, ?string $photo_id = null): bool
	{
		return $this->canSeeLightroom($user, $album, $photo_id) &&
			$this->lightroomLevelAllows($user, $album, $photo_id, 'lightroom_preset_export');
	}

	private function lightroomLevelAllows(?User $user, ?AbstractAlbum $album, ?string $photo_id, string $setting): bool
	{
		$config_manager = app(ConfigManager::class);
		if (!app(VerifyInterface::class)->check() || !$config_manager->getValueAsBool('lightroom_enabled')) {
			return false;
		}

		$is_admin = $user?->may_administrate === true;
		if (!$is_admin && !$this->canAccess($user, $album)) {
			return false;
		}

		$level = $config_manager->getValueAsEnum($setting, LightroomAccess::class) ?? LightroomAccess::OWNER;
		// Ownership only matters at level `owner`, and not for admins.
		$is_owner = $level === LightroomAccess::OWNER && !$is_admin && $this->ownsAlbumOrPhoto($user, $album, $photo_id);

		return $level->allows($user !== null, $is_owner, $is_admin);
	}

	/**
	 * The album owner; in an album without owner, the photo owner (Q-132-05 A),
	 * read by id (only its `owner_id`).
	 */
	private function ownsAlbumOrPhoto(?User $user, ?AbstractAlbum $album, ?string $photo_id): bool
	{
		if ($user === null) {
			return false;
		}

		if ($album instanceof BaseAlbum) {
			return $album->owner_id === $user->id;
		}

		if ($photo_id === null) {
			return true;
		}

		$owner_id = Photo::query()->whereKey($photo_id)->value('owner_id');

		return $owner_id !== null && intval($owner_id) === $user->id;
	}

	/**
	 * Whether the user may see the Content Credentials of the album's photos
	 * (Feature 138, FR-138-09): `c2pa_enabled` on, the album accessible, and
	 * the `c2pa_visibility` level passed. No edition is required.
	 *
	 * In an album without owner (smart albums, Unsorted), the `owner` level
	 * means the photo owner: without a photo id the ability passes for any
	 * logged-in user and the request that names the photo checks it. Admins
	 * need no album (the read request loads none for them) and pass every
	 * level while the switch is on (D15).
	 */
	public function canSeeC2pa(?User $user, ?AbstractAlbum $album, ?string $photo_id = null): bool
	{
		$config_manager = app(ConfigManager::class);
		if (!$config_manager->getValueAsBool('c2pa_enabled')) {
			return false;
		}

		$is_admin = $user?->may_administrate === true;
		if (!$is_admin && !$this->canAccess($user, $album)) {
			return false;
		}

		$level = C2paAccess::tryFrom($config_manager->getValueAsString('c2pa_visibility')) ?? C2paAccess::OWNER;
		// Ownership only matters at level `owner`, and not for admins.
		$is_owner = $level === C2paAccess::OWNER && !$is_admin && $this->ownsAlbumOrPhoto($user, $album, $photo_id);

		return $level->allows($user !== null, $is_owner, $is_admin);
	}

	private function isPro(): bool
	{
		return app(VerifyInterface::class)->is_pro();
	}

	// ── Album comments (Feature 133, ADR-133-01) ─────────────────────────

	/**
	 * Whether the user may read the comments of the album (FR-133-07).
	 */
	public function canReadComments(?User $user, ?AbstractAlbum $album): bool
	{
		return $this->takesComments($album) && $this->mayJoinComments($user, $album);
	}

	/**
	 * Whether the user may write a comment in the album (FR-133-05): the
	 * same people who read them (ADR-133-01).
	 */
	public function canComment(?User $user, ?AbstractAlbum $album): bool
	{
		return $this->takesComments($album) && $this->mayJoinComments($user, $album);
	}

	/**
	 * A regular album with comments turned on, on Pro with the instance
	 * switch on (FR-133-01 … 04). An album on Default (`null`) follows
	 * `comments_default`; On and Off win over it (Q-133-12 B).
	 *
	 * @phpstan-assert-if-true Album $album
	 */
	private function takesComments(?AbstractAlbum $album): bool
	{
		$configs = app(ConfigManager::class);

		return $album instanceof Album &&
			$this->isPro() &&
			$configs->getValueAsBool('comments_enabled') &&
			($album->is_comments_enabled ?? $configs->getValueAsBool('comments_default'));
	}

	/**
	 * Admins; logged-in users who may access the album; guests who may
	 * access it while the album lets them in (Q-133-02, Q-133-03, Q-133-13).
	 */
	private function mayJoinComments(?User $user, Album $album): bool
	{
		if ($user?->may_administrate === true) {
			return true;
		}

		if ($user === null && !$this->letsGuestsIn($album)) {
			return false;
		}

		return $this->canAccess($user, $album);
	}

	/**
	 * `comments_guest_enabled` is the guests' off switch; an album on Default
	 * (`null`) follows `comments_guest_default`, On and Off win over it
	 * (Q-133-13 A).
	 */
	private function letsGuestsIn(Album $album): bool
	{
		$configs = app(ConfigManager::class);

		return $configs->getValueAsBool('comments_guest_enabled') &&
			($album->is_guest_comments_enabled ?? $configs->getValueAsBool('comments_guest_default'));
	}

	/**
	 * Check whether the user can make the album purchasable.
	 * Only admins can do that, so we return false here.
	 * Admin case is handled by the before() method in BasePolicy.
	 */
	public function canMakePurchasable(User $user): bool
	{
		return false;
	}

	// ── AI Vision / Face gates ────────────────────────────────────────────

	/**
	 * Resolve the current FacePermissionMode from configuration.
	 */
	private function getFaceMode(): FacePermissionMode
	{
		return app(ConfigManager::class)->getValueAsEnum('ai_vision_face_permission_mode', FacePermissionMode::class) ?? FacePermissionMode::RESTRICTED;
	}

	/**
	 * Return false if AI Vision is not enabled (ai_vision_enabled + ai_vision_face_enabled).
	 * Admin bypass is already handled by BasePolicy::before().
	 */
	private function isFaceEnabled(): bool
	{
		$cfg = app(ConfigManager::class);

		return $cfg->getValueAsBool('ai_vision_enabled') && $cfg->getValueAsBool('ai_vision_face_enabled');
	}

	/**
	 * Check whether the given album is owned by the user.
	 * Smart albums and null album have no owner concept.
	 */
	private function isAlbumOwner(?User $user, ?AbstractAlbum $album): bool
	{
		return $album instanceof BaseAlbum && $this->isOwner($user, $album);
	}

	/**
	 * Check whether the current user may view the people listing for an album.
	 *
	 * Permission matrix (admin handled by before()):
	 *   public              → album access (canAccess)
	 *   private             → logged-in user
	 *   privacy-preserving  → album owner only
	 *   restricted          → album owner only
	 */
	public function canViewAlbumPeople(?User $user, ?AbstractAlbum $album): bool
	{
		if (!$this->isFaceEnabled()) {
			return false;
		}

		return match ($this->getFaceMode()) {
			FacePermissionMode::PUBLIC => $this->canAccess($user, $album),
			FacePermissionMode::PRIVATE => $user !== null,
			FacePermissionMode::PRIVACY_PRESERVING,
			FacePermissionMode::RESTRICTED => $this->isAlbumOwner($user, $album),
		};
	}

	/**
	 * Check whether the current user may trigger a face scan on photos in an album.
	 *
	 * Permission matrix (admin handled by before()):
	 *   public              → logged-in user
	 *   private             → logged-in user
	 *   privacy-preserving  → album owner only
	 *   restricted          → album owner only
	 */
	public function canTriggerScanOnAlbum(?User $user, ?AbstractAlbum $album): bool
	{
		if (!$this->isFaceEnabled()) {
			return false;
		}

		return match ($this->getFaceMode()) {
			FacePermissionMode::PUBLIC => $user !== null,
			FacePermissionMode::PRIVATE => $user !== null,
			FacePermissionMode::PRIVACY_PRESERVING,
			FacePermissionMode::RESTRICTED => $this->isAlbumOwner($user, $album),
		};
	}

	/**
	 * Check whether the current user may assign faces in an album.
	 *
	 * Permission matrix (admin handled by before()):
	 *   public              → logged-in user
	 *   private             → logged-in user
	 *   privacy-preserving  → album owner only
	 *   restricted          → admin only
	 */
	public function canAssignFaceInAlbum(?User $user, ?AbstractAlbum $album): bool
	{
		if (!$this->isFaceEnabled()) {
			return false;
		}

		return match ($this->getFaceMode()) {
			FacePermissionMode::PUBLIC => $user !== null,
			FacePermissionMode::PRIVATE => $user !== null,
			FacePermissionMode::PRIVACY_PRESERVING => $this->isAlbumOwner($user, $album),
			FacePermissionMode::RESTRICTED => false,
		};
	}

	/**
	 * Check whether the current user may perform batch face operations in an album.
	 * When album is null (cross-photo cluster operations), ownership cannot be checked;
	 * PUBLIC/PRIVATE allow any logged-in user, PRIVACY_PRESERVING/RESTRICTED are admin-only via before().
	 *
	 * Permission matrix (admin handled by before()):
	 *   public              → logged-in user
	 *   private             → logged-in user
	 *   privacy-preserving  → album owner only
	 *   restricted          → admin only
	 *   null album          → logged-in user (PUBLIC/PRIVATE) or admin only (PRIVACY_PRESERVING/RESTRICTED)
	 */
	public function canBatchFaceOps(?User $user, ?AbstractAlbum $album): bool
	{
		if (!$this->isFaceEnabled()) {
			return false;
		}

		if ($album === null) {
			return match ($this->getFaceMode()) {
				FacePermissionMode::PUBLIC => $user !== null,
				FacePermissionMode::PRIVATE => $user !== null,
				FacePermissionMode::PRIVACY_PRESERVING,
				FacePermissionMode::RESTRICTED => false, // admin only via before()
			};
		}

		return match ($this->getFaceMode()) {
			FacePermissionMode::PUBLIC => $user !== null,
			FacePermissionMode::PRIVATE => $user !== null,
			FacePermissionMode::PRIVACY_PRESERVING => $this->isAlbumOwner($user, $album),
			FacePermissionMode::RESTRICTED => false,
		};
	}
}
