<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\VideoPartner;

use App\Contracts\PhotoCreate\VideoPartnerPipe;
use App\DTO\PhotoCreate\VideoPartnerDTO;
use App\Enum\ModerationEvent;
use App\Enum\ModerationSource;
use App\Enum\UserUploadTrustLevel;
use App\Services\ModerationHistory;

/**
 * Feature 137 (FR-137-05, Q-137-05 A): a video uploaded by a user whose
 * uploads need approval (`check`) makes an approved still wait for approval
 * again, with a `held` / `upload` moderation event (Feature 089).
 *
 * Runs in the transaction of the attach, before it: the video is never
 * shown before an admin approves it, and a failure undoes the hold with the
 * attach. `Shared\Save` persists the flag. A still that is already waiting
 * keeps waiting, with no second event.
 */
class HoldForApproval implements VideoPartnerPipe
{
	public function __construct(
		private readonly ModerationHistory $moderation_history,
	) {
	}

	public function handle(VideoPartnerDTO $state, \Closure $next): VideoPartnerDTO
	{
		if ($state->upload_trust_level === UserUploadTrustLevel::CHECK && $state->photo->is_validated) {
			$state->photo->is_validated = false;
			$this->moderation_history->record([$state->photo->id], ModerationEvent::HELD, ModerationSource::UPLOAD);
		}

		return $next($state);
	}
}
