<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * Space used by the albums of one user, as computed by
 * {@link \App\Actions\Statistics\Spaces::getFullSpacePerUser()}.
 */
final readonly class UserSpaceUsage
{
	/**
	 * @param int    $id       the user id
	 * @param string $username the user name
	 * @param int    $size     bytes used by the size variants of the user's albums
	 */
	public function __construct(
		public int $id,
		public string $username,
		public int $size,
	) {
	}
}
