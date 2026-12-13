<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Resources\Models;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Reply to a visitor who submitted the contact form.
 */
#[TypeScript()]
class ContactMessageSubmitResource extends Data
{
	/**
	 * @param bool   $success whether the message was stored
	 * @param string $message text shown to the visitor
	 */
	public function __construct(
		public bool $success,
		public string $message,
	) {
	}
}
