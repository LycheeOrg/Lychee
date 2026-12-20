/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * The `password` field of an Album::updateProtectionPolicy request.
 *
 * - Switch off: null, which removes the stored password.
 * - Switch on, password typed: that password, which replaces the stored one.
 * - Switch on, field empty: undefined (the key is left out), which keeps the stored password.
 *
 * Never send an empty string: the server turns it into null and removes the password.
 */
export function protectionPasswordPayload(is_password_required: boolean, typed_password: string): string | null | undefined {
	if (!is_password_required) {
		return null;
	}

	return typed_password === "" ? undefined : typed_password;
}
