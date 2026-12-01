<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Contact;

use App\Http\Requests\BaseApiRequest;

class StoreContactMessageRequest extends BaseApiRequest
{
	public protected(set) string $name = '';
	public protected(set) string $email = '';
	public protected(set) string $message_body = '';
	public protected(set) string $security_answer = '';
	public protected(set) bool $consent_agreed = false;

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			'name' => ['required', 'string', 'max:255'],
			'email' => ['required', 'string', 'max:255'],
			'message' => ['required', 'string', 'min:10', 'max:5000'],
			'security_answer' => ['sometimes', 'nullable', 'string'],
			'consent_agreed' => ['sometimes', 'boolean'],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$this->name = $values['name'];
		$this->email = $values['email'];
		$this->message_body = $values['message'];
		$this->security_answer = $values['security_answer'] ?? '';
		$this->consent_agreed = self::toBoolean($values['consent_agreed'] ?? false);
	}
}
