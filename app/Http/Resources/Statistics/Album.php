<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Statistics;

use App\DTO\AlbumPhotoCount;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class Album extends Data
{
	public string $id;
	public string $username;
	public string $title;
	public bool $is_nsfw;
	public int $left;
	public int $right;
	public int $num_photos;
	public int $num_descendants;
	public int $size;

	/**
	 * @param AlbumPhotoCount $count_data the album and its number of photos
	 * @param int             $size       bytes used by the album, matched to it by id
	 */
	public function __construct(AlbumPhotoCount $count_data, int $size)
	{
		$this->id = $count_data->id;
		$this->username = $count_data->username;
		$this->title = $count_data->title;
		$this->is_nsfw = $count_data->is_nsfw;
		$this->left = $count_data->left;
		$this->right = $count_data->right;
		$this->num_photos = $count_data->num_photos;
		$this->num_descendants = $count_data->num_descendants;
		$this->size = $size;
	}
}
