<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Traits;

use App\Rules\ChunkSequenceRule;
use Illuminate\Contracts\Validation\Validator;

/**
 * Chunked uploads (`POST /Photo`, `POST /Photo::version`): the chunks of one
 * file arrive in order, one at a time (see {@link ChunkSequenceRule}).
 *
 * The class validates `uuid_name` with {@link HasChunkSequenceTrait::chunkSequenceRule()}
 * and calls {@link HasChunkSequenceTrait::completeChunkUpload()} once the chunk is appended.
 */
trait HasChunkSequenceTrait
{
	private ?ChunkSequenceRule $chunk_sequence_rule = null;

	/**
	 * {@inheritDoc}
	 *
	 * If some other field fails validation after ChunkSequenceRule already
	 * acquired its mutex, release it immediately instead of leaving it held
	 * for its full TTL while the controller never runs.
	 */
	public function withValidator(Validator $validator): void
	{
		$validator->after(function (Validator $validator): void {
			if ($validator->errors()->isNotEmpty()) {
				$this->chunkSequenceRule()->releaseWithoutCommit();
			}
		});
	}

	private function chunkSequenceRule(): ChunkSequenceRule
	{
		return $this->chunk_sequence_rule ??= new ChunkSequenceRule();
	}

	/**
	 * Records that $chunk_number has been durably appended to the staging
	 * file, releasing the mutex acquired by ChunkSequenceRule during
	 * validation. Must be called exactly once, immediately after the
	 * controller has appended the chunk's bytes to the staging file.
	 */
	public function completeChunkUpload(string $uuid_name, int $chunk_number, bool $is_last_chunk): void
	{
		$this->chunkSequenceRule()->completeAppend($uuid_name, $chunk_number, $is_last_chunk);
	}
}
