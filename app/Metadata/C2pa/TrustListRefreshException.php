<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Metadata\C2pa;

/**
 * A C2PA trust list could not be refreshed; the lists in use were left as
 * they were (Feature 138, FR-138-07).
 */
final class TrustListRefreshException extends \RuntimeException
{
	/**
	 * @param string $source the URL or the name of the list
	 * @param string $reason what went wrong, for the operator
	 */
	public function __construct(
		public readonly string $source,
		public readonly string $reason,
	) {
		parent::__construct($source . ': ' . $reason);
	}
}
