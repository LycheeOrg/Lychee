<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Services;

/**
 * Whether Lychee can send mail (Feature 130, FR-130-02).
 *
 * Mail is configured when a sender address is set and the default mailer
 * has the settings its transport needs. The `log` transport only counts in
 * debug mode: on a server it would put sign-in links in the log files.
 * `array`, `failover` and unknown transports never count.
 */
class MailConfiguration
{
	public function isConfigured(): bool
	{
		return $this->isFilled('mail.from.address') && $this->isTransportConfigured();
	}

	private function isTransportConfigured(): bool
	{
		$mailer = config('mail.default');
		$transport = is_string($mailer) ? config('mail.mailers.' . $mailer . '.transport') : null;

		return match ($transport) {
			'smtp' => $this->isFilled('mail.mailers.' . $mailer . '.host'),
			'sendmail' => $this->isFilled('mail.mailers.' . $mailer . '.path'),
			'mailgun' => $this->isFilled('services.mailgun.domain') && $this->isFilled('services.mailgun.secret'),
			'postmark' => $this->isFilled('services.postmark.token'),
			'ses' => $this->isFilled('services.ses.key') && $this->isFilled('services.ses.secret'),
			'log' => config('app.debug') === true,
			default => false,
		};
	}

	private function isFilled(string $key): bool
	{
		$value = config($key);

		return is_string($value) && $value !== '';
	}
}
