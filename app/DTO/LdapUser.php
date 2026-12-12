<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\DTO;

/**
 * LDAP user data transfer object.
 *
 * Represents the minimal user information retrieved from LDAP during authentication.
 * Groups are NOT included here - they are queried separately during provisioning.
 */
final readonly class LdapUser
{
	/**
	 * @param string      $username     Unique LDAP identifier (uid/sAMAccountName) for login
	 * @param string      $user_dn      Distinguished Name from LDAP search
	 * @param string|null $email        Email address (nullable if LDAP attribute missing)
	 * @param string|null $display_name User-friendly name (nullable, fallback to username during provisioning)
	 */
	public function __construct(
		public string $username,
		public string $user_dn,
		public ?string $email = null,
		public ?string $display_name = null,
	) {
	}
}
