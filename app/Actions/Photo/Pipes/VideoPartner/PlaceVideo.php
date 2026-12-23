<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\VideoPartner;

use App\Actions\Diagnostics\Pipes\Checks\BasicPermissionCheck;
use App\Assets\Features;
use App\Contracts\PhotoCreate\VideoPartnerPipe;
use App\DTO\PhotoCreate\VideoPartnerDTO;
use App\Enum\StorageDiskType;
use App\Exceptions\ConfigurationException;
use App\Exceptions\Handler;
use App\Exceptions\MediaFileOperationException;
use App\Image\Files\FlysystemFile;
use App\Image\StreamStat;
use Illuminate\Support\Facades\Storage;
use function Safe\mkdir;
use function Safe\symlink;

/**
 * Puts the uploaded video next to the original of its still, on the target
 * disk, the same way as a stand-alone upload would.
 *
 * The video is always a file that has just been uploaded: a video that is
 * a photo already keeps its file where it is and gives its row to the
 * still ({@see \App\Actions\Photo\LiveVideo::adopt()}, Feature 137, FR-137-13).
 *
 * @throws MediaFileOperationException
 * @throws ConfigurationException
 */
class PlaceVideo implements VideoPartnerPipe
{
	public function handle(VideoPartnerDTO $state, \Closure $next): VideoPartnerDTO
	{
		$disk = Storage::disk(StorageDiskType::LOCAL->value);
		if (Features::active('use-s3')) {
			// @codeCoverageIgnoreStart
			$disk = Storage::disk(StorageDiskType::S3->value);
			// @codeCoverageIgnoreEnd
		}
		$video_target_file = new FlysystemFile($disk, $state->video_path);

		try {
			// The code is very similar to
			// AddStandaloneStrategy::putSourceIntoFinalDestination()
			// except that we can skip the part about normalization of
			// orientation, because we don't support that for videos.
			if ($state->shall_import_via_symlink) {
				if (!$video_target_file->isLocalFile()) {
					throw new ConfigurationException('Symlinking is only supported on local filesystems');
				}
				$target_path = $video_target_file->toLocalFile()->getPath();
				$source_path = $state->video_file->getRealPath();
				// For symlinks we must manually create a non-existing
				// parent directory.
				// This mimics the behaviour of Flysystem for regular files.
				$target_directory = pathinfo($target_path, PATHINFO_DIRNAME);
				if (!is_dir($target_directory)) {
					$umask = \umask(0);
					mkdir($target_directory, BasicPermissionCheck::getConfiguredDirectoryPerm(), true);
					\umask($umask);
				}
				symlink($source_path, $target_path);
				$state->stream_stat = StreamStat::createFromLocalFile($state->video_file);
			} else {
				$state->stream_stat = $video_target_file->write($state->video_file->read(), true);
				$state->video_file->close();
				$video_target_file->close();
				if ($state->shall_delete_imported) {
					// This may throw an exception, if the original has been
					// readable, but is not writable
					// In this case, the media file will have been copied, but
					// cannot be "moved".
					try {
						$state->video_file->delete();
					} catch (MediaFileOperationException $e) {
						// If deletion failed, we do not cancel the whole
						// import, but fall back to copy-semantics and
						// log the exception
						Handler::reportSafely($e);
					}
				}
			}
		} catch (\ErrorException $e) {
			throw new MediaFileOperationException('Could move/copy/symlink source file to final destination', $e);
		}

		return $next($state);
	}
}
