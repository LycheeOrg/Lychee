<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo\Versions;

use App\Actions\Photo\Versions\VersionUploadRight;
use App\Contracts\Http\Requests\HasPhoto;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Enum\FileStatus;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\HasChunkSequenceTrait;
use App\Http\Resources\Editable\UploadMetaResource;
use App\Models\Photo;
use App\Models\User;
use App\Rules\ExtensionRule;
use App\Rules\FilenameRule;
use App\Rules\FileUuidRule;
use App\Rules\RandomIDRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * Feature 134 (FR-134-20, API-134-05): one chunk of a file uploaded as the new
 * version of a photo, chunked like `POST /Photo`.
 */
class UploadPhotoVersionRequest extends BaseApiRequest implements HasPhoto
{
	use HasChunkSequenceTrait;

	public protected(set) ?Photo $photo = null;
	public protected(set) UploadedFile $file_chunk;
	public protected(set) UploadMetaResource $meta;
	protected ?int $file_last_modified_time = null;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		/** @var User|null $user */
		$user = Auth::user();

		return resolve(VersionUploadRight::class)->allows($user, $this->photo);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::PHOTO_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::FILE_LAST_MODIFIED_TIME => 'sometimes|nullable|numeric',
			RequestAttribute::FILE_ATTRIBUTE => ['required', 'file'],
			'file_name' => ['required', new FilenameRule()],
			'uuid_name' => ['present', new FileUuidRule(), $this->chunkSequenceRule()],
			'extension' => ['present', new ExtensionRule()],
			'chunk_number' => 'required|integer|min:1',
			'total_chunks' => 'required|integer|gte:chunk_number',
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		// Not found once in the trash (Feature 119, `NotTrashedScope`).
		$this->photo = Photo::query()->findOrFail($values[RequestAttribute::PHOTO_ID_ATTRIBUTE]);
		$val = $values[RequestAttribute::FILE_LAST_MODIFIED_TIME] ?? null;
		$this->file_last_modified_time = $val !== null ? intval($val) : null;
		$this->file_chunk = $files[RequestAttribute::FILE_ATTRIBUTE];
		$this->meta = new UploadMetaResource(
			file_name: $values['file_name'],
			extension: $values['extension'] ?? null,
			uuid_name: $values['uuid_name'] ?? null,
			stage: FileStatus::UPLOADING,
			chunk_number: $values['chunk_number'],
			total_chunks: $values['total_chunks'],
		);
	}

	/**
	 * The file's last modification time in seconds (sent in milliseconds).
	 */
	public function file_last_modified_time(): ?int
	{
		return $this->file_last_modified_time !== null ? intval($this->file_last_modified_time / 1000) : null;
	}
}
