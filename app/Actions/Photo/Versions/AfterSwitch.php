<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\Versions;

use App\Actions\Photo\Pipes\Shared\StoreLightroomEdit;
use App\Actions\Photo\Pipes\Version\ForgetPreviousImageData;
use App\DTO\PhotoCreate\VersionDTO;
use Illuminate\Pipeline\Pipeline;

/**
 * Feature 134 (FR-134-12, FR-134-16): once another version is current, still
 * under the photo's file lock, the faces, NSFW findings and palette of the
 * replaced image go and the Lightroom edit of the current one is written.
 *
 * Both write rows keyed by the photo only. Run after the lock, an earlier
 * switch could delete the findings, or overwrite the edit, of a later one.
 * Callers run it outside the failure cleanup of the switch: the new files are
 * current by then and must stay.
 */
final class AfterSwitch
{
	public static function run(VersionDTO $dto): VersionDTO
	{
		return app(Pipeline::class)
			->send($dto)
			->through([
				ForgetPreviousImageData::class,
				StoreLightroomEdit::class,
			])
			->thenReturn();
	}
}
