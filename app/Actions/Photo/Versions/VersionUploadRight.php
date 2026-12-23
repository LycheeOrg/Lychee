<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\Versions;

use App\Enum\UserUploadTrustLevel;
use App\Models\Photo;
use App\Models\User;
use App\Repositories\ConfigManager;
use LycheeVerify\Contract\VerifyInterface;

/**
 * Feature 134 (FR-134-20, Q-134-20 B, ADR-134-01): who may upload a file as a
 * new version of a photo. SE and `photo_versioning_enabled`, as for a
 * same-name upload; then an administrator, or the photo's owner whose uploads
 * are trusted. Editors through a share may manage versions, not add one.
 */
readonly class VersionUploadRight
{
	public function __construct(
		private ConfigManager $config_manager,
		private VerifyInterface $verify,
	) {
	}

	public function allows(?User $user, Photo $photo): bool
	{
		return $user !== null && $this->isEnabled() && $this->mayReplaceImage($user, $photo);
	}

	private function isEnabled(): bool
	{
		return $this->verify->is_supporter() && $this->config_manager->getValueAsBool('photo_versioning_enabled');
	}

	private function mayReplaceImage(User $user, Photo $photo): bool
	{
		if ($user->may_administrate === true) {
			return true;
		}

		return $photo->owner_id === $user->id && $user->upload_trust_level === UserUploadTrustLevel::TRUSTED;
	}
}
