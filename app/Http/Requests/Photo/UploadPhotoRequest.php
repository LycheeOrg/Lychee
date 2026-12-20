<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Photo;

use App\Contracts\Http\Requests\HasAbstractAlbum;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Enum\FileStatus;
use App\Enum\SmartAlbumType;
use App\Http\Requests\BaseApiRequest;
use App\Http\Requests\Traits\Authorize\AuthorizeCanEditAlbumTrait;
use App\Http\Requests\Traits\HasChunkSequenceTrait;
use App\Http\Resources\Editable\UploadMetaResource;
use App\Policies\AlbumPolicy;
use App\Rules\AlbumIDRule;
use App\Rules\DescriptionRule;
use App\Rules\ExtensionRule;
use App\Rules\FilenameRule;
use App\Rules\FileUuidRule;
use App\Rules\TitleRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UploadPhotoRequest extends BaseApiRequest implements HasAbstractAlbum
{
	use AuthorizeCanEditAlbumTrait;
	use HasChunkSequenceTrait;

	public protected(set) ?AbstractAlbum $album = null;

	protected ?int $file_last_modified_time = null;
	// protected UploadedFile $file;
	public protected(set) UploadedFile $file_chunk;
	public protected(set) UploadMetaResource $meta;
	protected int $file_size;
	public protected(set) ?bool $apply_watermark = null;
	public protected(set) ?string $title = null;
	public protected(set) ?string $description = null;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return Gate::check(AlbumPolicy::CAN_UPLOAD, [AbstractAlbum::class, $this->album]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['present', new AlbumIDRule(true)],
			RequestAttribute::FILE_LAST_MODIFIED_TIME => 'sometimes|nullable|numeric',
			RequestAttribute::FILE_ATTRIBUTE => ['required', 'file'],
			'file_name' => ['required', new FilenameRule()],
			'uuid_name' => ['present', new FileUuidRule(), $this->chunkSequenceRule()],
			'extension' => ['present', new ExtensionRule()],
			'chunk_number' => 'required|integer|min:1',
			'total_chunks' => 'required|integer|gte:chunk_number',
			'apply_watermark' => 'sometimes|boolean',
			RequestAttribute::TITLE_ATTRIBUTE => ['sometimes', 'nullable', new TitleRule()],
			RequestAttribute::DESCRIPTION_ATTRIBUTE => ['sometimes', 'nullable', new DescriptionRule()],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		// Feature 129, FR-129-09: the Highlighted smart album is no upload target.
		if ($values[RequestAttribute::ALBUM_ID_ATTRIBUTE] === SmartAlbumType::HIGHLIGHTED->value) {
			throw ValidationException::withMessages([RequestAttribute::ALBUM_ID_ATTRIBUTE => 'Photos cannot be uploaded into the highlighted album.']);
		}
		$this->album = $this->album_factory->findNullalbleAbstractAlbumOrFail($values[RequestAttribute::ALBUM_ID_ATTRIBUTE], false);
		// Convert the File Last Modified to seconds instead of milliseconds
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
		// Process apply_watermark parameter (optional boolean)
		if (isset($values['apply_watermark'])) {
			$this->apply_watermark = self::toBoolean($values['apply_watermark']);
		}
		// Store optional user-supplied title and description
		$this->title = $values[RequestAttribute::TITLE_ATTRIBUTE] ?? null;
		$this->description = $values[RequestAttribute::DESCRIPTION_ATTRIBUTE] ?? null;
	}

	public function file_last_modified_time(): ?int
	{
		return $this->file_last_modified_time !== null ? intval($this->file_last_modified_time / 1000) : null;
	}
}
