<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\DTO;

use App\Enum\MessageType;

class DiagnosticData
{
	/**
	 * Create a Diagnostic Info.
	 *
	 * @param class-string $from
	 * @param string[]     $details
	 */
	public function __construct(
		public MessageType $type,
		public string $message,
		public string $from,
		public array $details = [],
	) {
	}

	/**
	 * Quick static builder.
	 *
	 * @param class-string $from
	 * @param string[]     $details
	 */
	public static function error(string $message, string $from, array $details = []): self
	{
		return new self(MessageType::ERROR, $message, $from, $details);
	}

	/**
	 * Quick static builder.
	 *
	 * @param class-string $from
	 * @param string[]     $details
	 */
	public static function warn(string $message, string $from, array $details = []): self
	{
		return new self(MessageType::WARNING, $message, $from, $details);
	}

	/**
	 * Quick static builder.
	 *
	 * @param class-string $from
	 * @param string[]     $details
	 */
	public static function info(string $message, string $from, array $details = []): self
	{
		return new self(MessageType::INFO, $message, $from, $details);
	}
}
