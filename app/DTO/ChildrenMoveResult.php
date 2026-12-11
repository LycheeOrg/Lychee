<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Result of appending the sub-albums of the source albums to the target
 * during {@link \App\Actions\Album\Merge::do()}.
 */
final class ChildrenMoveResult
{
	/**
	 * @param bool $target_gains_children whether the target gained at least one child
	 * @param bool $moved_descendants     whether one of the moved children has descendants of its own
	 */
	public function __construct(
		public readonly bool $target_gains_children,
		public readonly bool $moved_descendants,
	) {
	}
}
