<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Version;

use App\Actions\Photo\Versions\DiscardPendingVersion;
use App\DTO\PhotoCreate\VersionDTO;

/**
 * Feature 134 (FR-134-05, S-134-30): pending rows found under the file lock
 * belong to an interrupted upload; they go before a new pending set is written.
 */
class DiscardLeftoverPendingSet extends AbstractVersionPipe
{
	public function __construct(
		private readonly DiscardPendingVersion $pending_cleanup,
	) {
	}

	protected function execute(VersionDTO $state, \Closure $next): VersionDTO
	{
		$this->pending_cleanup->do($state->photo->id);

		return $next($state);
	}

	protected function getSpanName(): string
	{
		return 'photo.version.discard_leftover_pending_set';
	}
}
