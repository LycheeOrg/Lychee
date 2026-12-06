<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * We don't care for unhandled exceptions in tests.
 * It is the nature of a test to throw an exception.
 * Without this suppression we had 100+ Linter warning in this file which
 * don't help anything.
 *
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Unit\Services;

use App\Services\MailConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * Feature 130, FR-130-02, S-130-20: when mail counts as configured.
 */
class MailConfigurationTest extends AbstractTestCase
{
	public function testNotConfiguredWithoutSenderAddress(): void
	{
		config([
			'mail.default' => 'smtp',
			'mail.mailers.smtp.host' => 'smtp.example.com',
			'mail.from.address' => null,
		]);

		self::assertFalse(resolve(MailConfiguration::class)->isConfigured());
	}

	/**
	 * @param array<string,mixed> $settings
	 */
	#[DataProvider('mailers')]
	public function testMailer(string $mailer, array $settings, bool $debug, bool $expected): void
	{
		config(array_merge([
			'mail.default' => $mailer,
			'mail.from.address' => 'lychee@example.com',
			'mail.mailers.smtp.host' => null,
			'mail.mailers.sendmail.path' => null,
			'services.mailgun.domain' => null,
			'services.mailgun.secret' => null,
			'services.postmark.token' => null,
			'services.ses.key' => null,
			'services.ses.secret' => null,
			'app.debug' => $debug,
		], $settings));

		self::assertSame($expected, resolve(MailConfiguration::class)->isConfigured());
	}

	/**
	 * @return array<string,array{0:string,1:array<string,mixed>,2:bool,3:bool}>
	 */
	public static function mailers(): array
	{
		return [
			'smtp with host' => ['smtp', ['mail.mailers.smtp.host' => 'smtp.example.com'], false, true],
			'smtp without host' => ['smtp', [], false, false],
			'smtp with empty host' => ['smtp', ['mail.mailers.smtp.host' => ''], false, false],
			'sendmail with path' => ['sendmail', ['mail.mailers.sendmail.path' => '/usr/sbin/sendmail -bs -i'], false, true],
			'sendmail without path' => ['sendmail', [], false, false],
			'mailgun with domain and secret' => ['mailgun', ['services.mailgun.domain' => 'mg.example.com', 'services.mailgun.secret' => 's3cr3t'], false, true],
			'mailgun without secret' => ['mailgun', ['services.mailgun.domain' => 'mg.example.com'], false, false],
			'postmark with token' => ['postmark', ['services.postmark.token' => 't0k3n'], false, true],
			'postmark without token' => ['postmark', [], false, false],
			'ses with key and secret' => ['ses', ['services.ses.key' => 'k3y', 'services.ses.secret' => 's3cr3t'], false, true],
			'ses without secret' => ['ses', ['services.ses.key' => 'k3y'], false, false],
			'log in debug mode' => ['log', [], true, true],
			'log outside debug mode' => ['log', [], false, false],
			'array' => ['array', [], true, false],
			'failover' => ['failover', [], true, false],
			'undefined mailer' => ['nope', [], true, false],
		];
	}
}
