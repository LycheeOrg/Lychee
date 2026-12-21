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
use App\Services\Image\FileExtensionService;

/**
 * Try to link live photo components together.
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
			if ($state->exif_info->live_photo_content_id !== null) {
				$state->live_partner = Photo::query()
					->leftJoin(PA::PHOTO_ALBUM, PA::PHOTO_ID, '=', 'id')
					->where('live_photo_content_id', '=', $state->exif_info->live_photo_content_id)
					->when($state->album?->id !== null, fn ($q) => $q->where(PA::ALBUM_ID, '=', $state->album->id))
					->when($state->album?->id === null, fn ($q) => $q->whereNull(PA::ALBUM_ID))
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
			// @codeCoverageIgnoreStart
		} catch (IllegalOrderOfOperationException $e) {
			throw LycheeAssertionError::createFromUnexpectedException($e);
		}
		// @codeCoverageIgnoreEnd
	}

	protected function getSpanName(): string
	{
		return 'photo.find_live_partner';
	}
}

