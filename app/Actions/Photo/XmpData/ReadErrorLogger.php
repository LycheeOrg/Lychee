<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Actions\Photo\XmpData;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * The logger handed to php-exif's XMP reader, which reports a file it failed
 * to read as a file without XMP and tells only its logger (Feature 132,
 * FR-132-12). Passes every record on and remembers whether one was a
 * warning or worse, so the backfill records the photo as unreadable.
 */
final class ReadErrorLogger extends AbstractLogger
{
	private const array ERROR_LEVELS = [
		LogLevel::WARNING,
		LogLevel::ERROR,
		LogLevel::CRITICAL,
		LogLevel::ALERT,
		LogLevel::EMERGENCY,
	];

	private bool $has_error = false;

	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @param mixed              $level
	 * @param string|\Stringable $message
	 * @param array<mixed>       $context
	 */
	public function log($level, string|\Stringable $message, array $context = []): void
	{
		$this->has_error = $this->has_error || in_array($level, self::ERROR_LEVELS, true);
		$this->logger->log($level, $message, $context);
	}

	/**
	 * Whether the reader reported a warning or worse.
	 */
	public function hasError(): bool
	{
		return $this->has_error;
	}
}
