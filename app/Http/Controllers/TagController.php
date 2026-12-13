<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Tag\DeleteTag;
use App\Actions\Tag\EditTag;
use App\Actions\Tag\GetTagWithPhotosAndAlbums;
use App\Actions\Tag\ListTags;
use App\Actions\Tag\MergeTag;
use App\Http\Requests\Tags\DeleteTagRequest;
use App\Http\Requests\Tags\EditTagRequest;
use App\Http\Requests\Tags\GetTagRequest;
use App\Http\Requests\Tags\ListTagRequest;
use App\Http\Requests\Tags\MergeTagRequest;
use App\Http\Resources\Tags\TagsResource;
use App\Http\Resources\Tags\TagWithPhotosAndAlbumsResource;
use Illuminate\Routing\Controller;

class TagController extends Controller
{
	public function list(ListTagRequest $request, ListTags $list_tags): TagsResource
	{
		return $list_tags->do();
	}

	public function get(GetTagRequest $request, GetTagWithPhotosAndAlbums $get_tag_with_photos_and_albums): TagWithPhotosAndAlbumsResource
	{
		$tag = $request->tag;

		return $get_tag_with_photos_and_albums->do($tag);
	}

	public function edit(EditTagRequest $request, EditTag $edit_tag): void
	{
		$tag = $request->tag;
		$name = $request->name;

		$edit_tag->do($tag, $name);
	}

	public function delete(DeleteTagRequest $request, DeleteTag $delete_tag): void
	{
		$tags = $request->tags;

		if (count($tags) === 0) {
			return;
		}

		$delete_tag->do($tags);
	}

	public function merge(MergeTagRequest $request, MergeTag $merge_tag): void
	{
		$merge_tag->do($request->tag, $request->destination_tag);
	}
}
