<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Maintenance;

use App\Contracts\Http\Requests\RequestAttribute;
use App\Http\Requests\BaseApiRequest;
use App\Models\Configs;
use App\Policies\SettingsPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CleaningRequest extends BaseApiRequest
{
	/**
	 * The directory to clean. As a property, it no longer overrides Laravel's
	 * {@see \Illuminate\Http\Request::path()}, which the getter used to shadow.
	 */
	public protected(set) string $path;

	public function rules(): array
	{
		return [
			RequestAttribute::SINGLE_PATH_ATTRIBUTE => [
				'required',
				'string',
				Rule::in([
					'filesystems.disks.extract-jobs.root',
					'filesystems.disks.image-jobs.root',
					'filesystems.disks.image-upload.root']),
			],
		];
	}

	protected function processValidatedValues(array $values, array $files): void
	{
		$this->path = config($values[RequestAttribute::SINGLE_PATH_ATTRIBUTE]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function authorize(): bool
	{
		return Gate::check(SettingsPolicy::CAN_EDIT, Configs::class);
	}
}
