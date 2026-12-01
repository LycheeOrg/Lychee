<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Settings;

use App\Contracts\Http\Requests\HasEditableConfigs;
use App\Contracts\Http\Requests\RequestAttribute;
use App\Http\Resources\Editable\EditableConfigResource;
use App\Rules\ConfigKeyRequireSupportRule;
use App\Rules\ConfigKeyRule;
use App\Rules\ConfigValueRule;
use App\Rules\OwnerConfigRule;
use Illuminate\Support\Collection;

class SetConfigsRequest extends GetAllConfigsRequest implements HasEditableConfigs
{
	/** @var Collection<int,EditableConfigResource> */
	public protected(set) Collection $editable_configs;

	/**
	 * Indicates if the validator should stop on the first rule failure.
	 * This is required because if the key is not valid then the value is irrelevant.
	 * ! Do not snakeify this one.
	 *
	 * @var bool
	 */
	protected $stopOnFirstFailure = true;

	/**
	 * {@inheritDoc}
	 */
	public function rules(): array
	{
		return [
			RequestAttribute::CONFIGS_ATTRIBUTE => ['required'],
			RequestAttribute::CONFIGS_ARRAY_KEY_ATTRIBUTE => [
				'required',
				new ConfigKeyRule($this->configs()),
				new ConfigKeyRequireSupportRule($this->verify()),
				new OwnerConfigRule($this->configs()),
			],
			RequestAttribute::CONFIGS_ARRAY_VALUE_ATTRIBUTE => ['present', new ConfigValueRule()],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function processValidatedValues(array $values, array $files): void
	{
		$editable_configs = [];
		foreach ($values[RequestAttribute::CONFIGS_ATTRIBUTE] as $config) {
			$editable_configs[] = new EditableConfigResource($config[RequestAttribute::CONFIGS_KEY_ATTRIBUTE], $config[RequestAttribute::CONFIGS_VALUE_ATTRIBUTE]);
		}
		$this->editable_configs = collect($editable_configs);
	}
}