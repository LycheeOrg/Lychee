<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Traits;

use App\Constants\FileSystem;
use App\Http\Resources\Editable\UploadMetaResource;
use App\Image\Files\NativeLocalFile;
use App\Image\Files\ProcessableJobFile;
use App\Image\Files\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Chunked uploads (`POST /Photo`, `POST /Photo::version`): each chunk is
 * appended to a staging file; the last one hands the whole file to a job.
 */
trait ReceivesUploadChunksTrait
{
	/**
	 * Appends a chunk to the staging file named in $meta (named on the first chunk).
	 *
	 * @param \Closure(string,int,bool):void $complete records the chunk as appended (`completeChunkUpload`)
	 *
	 * @return NativeLocalFile|null the staging file once the last chunk is in, null before
	 */
	private function appendChunk(UploadMetaResource $meta, UploadedFile $chunk, \Closure $complete): ?NativeLocalFile
	{
		$meta->extension ??= '.' . pathinfo($meta->file_name, PATHINFO_EXTENSION);
		$meta->uuid_name ??= strtr(base64_encode(random_bytes(12)), '+/', '-_') . $meta->extension;

		$is_last_chunk = $meta->chunk_number >= $meta->total_chunks;

		$final = new NativeLocalFile(Storage::disk(FileSystem::IMAGE_UPLOAD)->path($meta->uuid_name));
		$final->append($chunk->read());
		$complete($meta->uuid_name, $meta->chunk_number, $is_last_chunk);

		return $is_last_chunk ? $final : null;
	}

	/**
	 * Moves the staged file to where the processing jobs read it, under its original name.
	 */
	private function toJobFile(NativeLocalFile $final, string $file_name): ProcessableJobFile
	{
		$processable_file = new ProcessableJobFile($final->getOriginalExtension(), $file_name);
		$processable_file->write($final->read());

		$final->close();
		$final->delete();
		$processable_file->close();

		return $processable_file;
	}
}
