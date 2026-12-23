<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Metadata\C2pa;

use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;

/**
 * What the validation of one file's C2PA manifest gave (Feature 138,
 * DO-138-03): a state, or the reason the file could not be checked, never
 * both.
 */
final readonly class C2paVerdict
{
	/**
	 * @param C2paState|null           $state             `null` when the file could not be checked
	 * @param C2paTrustList|null       $trust_list        the list the signer chains to, for a trusted manifest
	 * @param array<string,mixed>|null $report            the validator's report; `null` without a manifest or above the size cap
	 * @param C2paFailure|null         $failure           why the file could not be checked
	 * @param string|null              $validator_version version of `c2patool`
	 * @param string|null              $trust_revision    revision of the official trust list used (D9)
	 */
	public function __construct(
		public ?C2paState $state,
		public ?C2paTrustList $trust_list = null,
		public ?array $report = null,
		public ?C2paFailure $failure = null,
		public ?string $validator_version = null,
		public ?string $trust_revision = null,
	) {
	}

	public static function failed(C2paFailure $failure, ?string $validator_version = null, ?string $trust_revision = null): self
	{
		return new self(state: null, failure: $failure, validator_version: $validator_version, trust_revision: $trust_revision);
	}
}
