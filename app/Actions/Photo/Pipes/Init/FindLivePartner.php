<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Init;

use App\Actions\Photo\LiveVideo;
use App\Constants\PhotoAlbum as PA;
use App\DTO\PhotoCreate\InitDTO;
use App\Exceptions\Internal\IllegalOrderOfOperationException;
use App\Exceptions\Internal\LycheeAssertionError;
use App\Models\Photo;
use App\Models\User;
use App\Services\Image\FileExtensionService;

/**
 * Try to link live photo components together.
 *
 * Feature 137 (FR-137-05): the other half is one of the uploader's own
 * photos, or any photo when an admin uploads. A guest owns no photo: their
 * upload is owned by the album owner, so it is never paired.
 */
class FindLivePartner extends AbstractInitPipe
{
	public function __construct(
		private readonly FileExtensionService $file_extension_service,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	protected function execute(InitDTO $state, \Closure $next): InitDTO
	{
		try {
			// find a potential partner which has the same content id
			if ($state->exif_info->live_photo_content_id !== null && !$state->import_mode->is_guest_upload) {
				$state->live_partner = Photo::query()
					->leftJoin(PA::PHOTO_ALBUM, PA::PHOTO_ID, '=', 'id')
					->where('live_photo_content_id', '=', $state->exif_info->live_photo_content_id)
					->when($state->album?->id !== null, fn ($q) => $q->where(PA::ALBUM_ID, '=', $state->album->id))
					->when($state->album?->id === null, fn ($q) => $q->whereNull(PA::ALBUM_ID))
					->when(!$this->isAdmin($state->intended_owner_id), fn ($q) => $q->where('photos.owner_id', '=', $state->intended_owner_id))
					// Feature 137, FR-137-05: a still that has no live video yet.
					->whereNotIn('photos.id', LiveVideo::photoIds())->first();
			}

			// if a potential partner has been found, ensure that it is of a
			// different kind then the uploaded media.
			if (
				$state->live_partner !== null && ((!$this->file_extension_service->isSupportedImageMimeType($state->exif_info->mime_type) || !$state->live_partner->isVideo()) && (!$this->file_extension_service->isSupportedVideoMimeType($state->exif_info->mime_type) || !$state->live_partner->isPhoto()))
			) {
				$state->live_partner = null;
			}

			return $next($state);
		} catch (IllegalOrderOfOperationException $e) {
			throw LycheeAssertionError::createFromUnexpectedException($e);
		}
	}

	private function isAdmin(int $user_id): bool
	{
		return User::query()->find($user_id)?->may_administrate === true;
	}

	protected function getSpanName(): string
	{
		return 'photo.find_live_partner';
	}
}

