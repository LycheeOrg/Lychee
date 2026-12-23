<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Pipes\Version;

use App\DTO\PhotoCreate\VersionDTO;
use App\Services\Telemetry\TraceService;

/**
 * Feature 134: a step of the new-version pipeline of {@see \App\Actions\Photo\Create}.
 */
abstract class AbstractVersionPipe
{
	/**
	 * @param \Closure(VersionDTO $state): VersionDTO $next
	 */
	public function handle(VersionDTO $state, \Closure $next): VersionDTO
	{
		$trace = app(TraceService::class);

		return $trace->traceMethod($this->getSpanName(), fn (): VersionDTO => $this->execute($state, $next));
	}

	abstract protected function getSpanName(): string;

	/**
	 * @param \Closure(VersionDTO $state): VersionDTO $next
	 */
	abstract protected function execute(VersionDTO $state, \Closure $next): VersionDTO;
}
