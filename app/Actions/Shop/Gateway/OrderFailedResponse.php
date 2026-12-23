<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Shop\Gateway;

use Omnipay\Common\Message\ResponseInterface;

class OrderFailedResponse implements ResponseInterface
{
	private readonly string $message;

	/**
	 * @param array<string,mixed> $details the gateway's error payload
	 */
	public function __construct(
		array $details,
	) {
		$error_details = $details['details'][0] ?? null;
		$this->message = $error_details !== null
			? ($error_details['issue'] . ' ' . $error_details['description'] . ' (' . ($details['debug_id'] ?? '') . ')') :
			($details['error'] ?? 'Unknown error');
	}

	public function getRequest(): never
	{
		throw new \Exception('Not implemented');
	}

	public function isSuccessful(): bool
	{
		return false;
	}

	public function isRedirect(): bool
	{
		return false;
	}

	public function isCancelled(): bool
	{
		return false;
	}

	public function getMessage(): string
	{
		return $this->message;
	}

	public function getCode(): never
	{
		throw new \Exception('Not implemented');
	}

	public function getTransactionReference(): never
	{
		throw new \Exception('Not implemented');
	}

	public function getData(): never
	{
		throw new \Exception('Not implemented');
	}

	public function send(): self
	{
		return $this;
	}
}