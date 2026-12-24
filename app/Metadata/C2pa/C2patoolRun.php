<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Metadata\C2pa;

/**
 * How one run of `c2patool` ended (Feature 138).
 */
final readonly class C2patoolRun
{
	public function __construct(
		public ?int $exit_code,
		public string $output,
		public string $error_output,
		public bool $is_timed_out = false,
	) {
	}

	public static function timedOut(): self
	{
		return new self(exit_code: null, output: '', error_output: '', is_timed_out: true);
	}

	/**
	 * The tool could not be started, e.g. because PHP disables `proc_open`.
	 */
	public static function notStarted(string $reason): self
	{
		return new self(exit_code: null, output: '', error_output: $reason);
	}
}
