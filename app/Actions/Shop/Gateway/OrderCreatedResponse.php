<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Shop\Gateway;

use Omnipay\Common\Message\ResponseInterface;

class OrderCreatedResponse implements ResponseInterface
{
	public function __construct(
		public string $transaction_reference,
	) {
	}

	public function getRequest(): never
	{
		throw new \Exception('Not implemented');
	}

	public function isSuccessful(): bool
	{
		return true;
	}

	public function isRedirect(): bool
	{
		return false;
	}

	public function isCancelled(): bool
	{
		return false;
	}

	public function getMessage(): never
	{
		throw new \Exception('Not implemented');
	}

	public function getCode(): never
	{
		throw new \Exception('Not implemented');
	}

	public function getTransactionReference(): string
	{
		return $this->transaction_reference;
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