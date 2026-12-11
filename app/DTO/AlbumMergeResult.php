<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Outcome of the transaction of {@link \App\Actions\Album\Merge::do()}:
 * what moved, so the listeners can be notified once it is committed.
 */
final class AlbumMergeResult
{
	/**
	 * @param string[]           $photo_ids the photos re-linked to the target, each once
	 * @param ChildrenMoveResult $children  the outcome of moving the sub-albums
	 */
	public function __construct(
		public readonly array $photo_ids,
		public readonly ChildrenMoveResult $children,
	) {
	}
}
