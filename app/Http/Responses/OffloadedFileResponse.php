<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Responses;

use function Safe\realpath;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * A file response the web server sends when {@see XAccelRedirect::isEnabled()}
 * (Feature 127, ADR-127-01), streamed by PHP otherwise.
 *
 * Headers, `304` and errors are decided by PHP as for any
 * {@see BinaryFileResponse}. A successful response then gets
 * `X-Accel-Redirect` with the file's real path and an empty body: the web
 * server answers `Range` and later conditional requests itself, from the
 * original request.
 */
class OffloadedFileResponse extends BinaryFileResponse
{
	public function prepare(Request $request): static
	{
		parent::prepare($request);

		if (!XAccelRedirect::isEnabled() || !$this->isSuccessful()) {
			return $this;
		}

		$this->setStatusCode(self::HTTP_OK);
		$this->headers->remove('Content-Range');
		$this->headers->set('Content-Length', '0');
		$this->headers->set('X-Accel-Redirect', XAccelRedirect::headerValue(realpath($this->file->getPathname())));
		$this->offset = 0;
		$this->maxlen = 0;

		return $this;
	}
}
