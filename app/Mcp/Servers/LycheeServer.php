<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Servers;

use App\Mcp\Tools\CopyPhotosTool;
use App\Mcp\Tools\CreateAlbumTool;
use App\Mcp\Tools\GetAlbumTool;
use App\Mcp\Tools\GetPhotoImageTool;
use App\Mcp\Tools\GetPhotoTool;
use App\Mcp\Tools\ListAlbumsTool;
use App\Mcp\Tools\ListPeopleTool;
use App\Mcp\Tools\ListTagsTool;
use App\Mcp\Tools\MovePhotosTool;
use App\Mcp\Tools\RenamePhotoTool;
use App\Mcp\Tools\SearchTool;
use App\Mcp\Tools\SetPhotoDescriptionTool;
use App\Mcp\Tools\SetPhotoHighlightedTool;
use App\Mcp\Tools\SetPhotoRatingTool;
use App\Mcp\Tools\SetPhotoTagsTool;
use App\Metadata\Versions\InstalledVersion;
use Laravel\Mcp\Server;

/**
 * Lychee MCP server (Feature 125, ADR-125-01, ADR-125-02).
 *
 * Every tool acts as the user of the API token and runs the validation,
 * authorization and action of the matching REST route.
 */
class LycheeServer extends Server
{
	protected string $name = 'Lychee';

	protected string $instructions = <<<'MARKDOWN'
		Lychee is a photo library. You act as the user who owns the API token and see only what that user may see.

		Ids: albums and photos have 24-character ids. Smart albums use fixed ids: `unsorted` (photos in no album),
		`highlighted`, `recent`, `on_this_day`, `untagged`, `unrated`, `one_star` … `five_stars`, `best_pictures`,
		`my_rated_pictures`, `my_best_pictures`. Some are disabled by the administrator.
		Start with `list_albums`, then `get_album` to browse. Album lists are paginated: pass `page` (1-based) and read
		`has_more`. An album's photos come in date buckets: `get_album` lists them (`bucket_id`, `label`, `count`) with the
		first photos (`photos_truncated` when there are more); call it again with a `bucket_id` for every photo of that
		bucket. `search` returns a limited number of photos (`photos_truncated` when there are more): narrow the query,
		for example with `date:`, to see the rest.

		Search (`search` tool): space-separated terms, all must match. A plain word matches titles, descriptions and
		locations; `word*` matches a prefix; quote phrases ("new york"). Modifiers: `title:`, `description:`,
		`location:`, `tag:`, `make:`, `model:`, `lens:`, `type:` (image, video, raw, live), `date:` with an operator
		(`date:>=2024-01-01`, `date:2023-07`), `rating:` (`rating:>=4`, `rating:own:5`, `rating:avg:>3`), `ratio:`
		(landscape, portrait, square or a number), `color:` (name or hex), `aperture:`, `iso:`, `shutter:`, `focal:`.

		Use `get_photo` for full metadata and `get_photo_image` to look at a photo. Write tools change the library
		immediately: confirm with the user before bulk changes.
		MARKDOWN;

	/**
	 * @var array<int,class-string<Server\Tool>>
	 */
	protected array $tools = [
		ListAlbumsTool::class,
		GetAlbumTool::class,
		SearchTool::class,
		GetPhotoTool::class,
		GetPhotoImageTool::class,
		ListTagsTool::class,
		ListPeopleTool::class,
		RenamePhotoTool::class,
		SetPhotoDescriptionTool::class,
		SetPhotoTagsTool::class,
		SetPhotoRatingTool::class,
		SetPhotoHighlightedTool::class,
		CreateAlbumTool::class,
		MovePhotosTool::class,
		CopyPhotosTool::class,
	];

	protected function boot(): void
	{
		$this->version = resolve(InstalledVersion::class)->getVersion()->toString();
	}
}
