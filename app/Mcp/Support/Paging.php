<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Support;

/**
 * Pagination for MCP tools (Feature 125, NFR-125-02).
 *
 * v3 returns album lists whole; the tools slice them with the gallery page
 * size so a result stays small for the model's context.
 */
final class Paging
{
	/**
	 * One page of a list that v3 returns whole.
	 *
	 * @template T
	 *
	 * @param array<int,T> $items
	 *
	 * @return array{0:array<int,T>,1:array{page:int,per_page:int,total:int,has_more:bool}}
	 */
	public static function slice(array $items, int $page, int $per_page): array
	{
		$per_page = max(1, $per_page);
		$total = count($items);

		return [
			array_slice($items, ($page - 1) * $per_page, $per_page),
			['page' => $page, 'per_page' => $per_page, 'total' => $total, 'has_more' => $page * $per_page < $total],
		];
	}
}
