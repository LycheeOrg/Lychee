<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Tests\Traits;

use App\Enum\StorageDiskType;
use App\Models\Photo;
use App\Models\SizeVariant;
use Illuminate\Support\Facades\Storage;

/**
 * Uploads a sample as the admin and returns the new photo model
 * (Feature 126 tests work on the stored files).
 */
trait UploadsPhotoModel
{
	protected function uploadPhotoModel(string $filename): Photo
	{
		$before = Photo::query()->pluck('id')->all();
		$response = $this->actingAs($this->admin)->upload('Photo', filename: $filename, album_id: $this->album5->id);
		$this->assertCreated($response);

		return Photo::query()->with('size_variants')->whereNotIn('id', $before)->sole();
	}

	protected function originalPath(SizeVariant $variant): string
	{
		return Storage::disk(StorageDiskType::LOCAL->value)->path($variant->short_path);
	}
}
