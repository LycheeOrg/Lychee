<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Requests\Webhook;

use App\Assets\Features;
use App\Http\Requests\AbstractEmptyRequest;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Request for listing all webhook configurations.
 */
class IndexWebhookRequest extends AbstractEmptyRequest
{
	/**
	 * Only administrators may manage webhooks, and the webhook feature must be enabled.
	 */
	public function authorize(): bool
	{
		if (Features::inactive('webhook')) {
			return false;
		}

		/** @var User|null $user */
		$user = Auth::user();

		return $user?->may_administrate === true;
	}
}
