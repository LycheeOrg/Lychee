<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Tests\Traits;

use App\Models\Configs;

/**
 * Feature 130: sets every prerequisite of magic link login (FR-130-01).
 */
trait ConfiguresMagicLink
{
	use RequirePro;

	/**
	 * v8 on, Pro, `magic_link_enabled` on with a 5-minute lifetime, an SMTP mailer with a sender.
	 */
	protected function configureMagicLink(): void
	{
		config([
			'features.v8' => true,
			'mail.default' => 'smtp',
			'mail.mailers.smtp.host' => 'smtp.example.com',
			'mail.from.address' => 'lychee@example.com',
		]);
		Configs::set('magic_link_enabled', '1');
		Configs::set('magic_link_lifetime', '5');
		$this->requirePro();
	}
}
