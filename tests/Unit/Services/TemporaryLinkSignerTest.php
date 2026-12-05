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

use App\Models\Configs;
use App\Models\User;
use App\Services\TemporaryLinkSigner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\AbstractTestCase;

/**
 * Unit tests for TemporaryLinkSigner (Feature 056, FR-056-04).
 *
 * Pure unit-testable: no HTTP/Laravel request plumbing, just a rotating
 * code derived from a full HMAC-SHA256 digest keyed by config('app.key').
 */
class TemporaryLinkSignerTest extends AbstractTestCase
{
	use DatabaseTransactions;

	public function testValidCodeVerifies(): void
	{
		$signer = new TemporaryLinkSigner();

		$code = $signer->sign();

		self::assertTrue($signer->verify($code));
	}

	public function testTamperedCodeFails(): void
	{
		$signer = new TemporaryLinkSigner();

		$code = $signer->sign();
		$tampered = substr($code, 0, -1) . (str_ends_with($code, '1') ? '2' : '1');

		self::assertFalse($signer->verify($tampered));
	}

	public function testUnrelatedCodeFails(): void
	{
		$signer = new TemporaryLinkSigner();

		self::assertFalse($signer->verify('000000000000'));
	}

	/**
	 * Feature 121, FR-121-06/09, S-121-23: one rule for `/Asset`, `/image` and the URLs.
	 */
	public function testNotRequiredWhenTemporaryLinksAreDisabled(): void
	{
		$this->setTemporaryLinks(enabled: false, when_logged_in: true, when_admin: true);

		$signer = new TemporaryLinkSigner();

		self::assertFalse($signer->isRequiredFor(null));
		self::assertFalse($signer->isRequiredFor(User::factory()->make()));
		self::assertFalse($signer->isRequiredFor(User::factory()->may_administrate()->make()));
	}

	public function testRequiredForGuests(): void
	{
		$this->setTemporaryLinks(enabled: true, when_logged_in: false, when_admin: false);

		self::assertTrue(new TemporaryLinkSigner()->isRequiredFor(null));
	}

	public function testLoggedInUserFollowsWhenLoggedIn(): void
	{
		$signer = new TemporaryLinkSigner();
		$user = User::factory()->make();

		$this->setTemporaryLinks(enabled: true, when_logged_in: false, when_admin: true);
		self::assertFalse($signer->isRequiredFor($user));

		$this->setTemporaryLinks(enabled: true, when_logged_in: true, when_admin: false);
		self::assertTrue($signer->isRequiredFor($user));
	}

	public function testAdminFollowsWhenAdminOnly(): void
	{
		$signer = new TemporaryLinkSigner();
		$admin = User::factory()->may_administrate()->make();

		$this->setTemporaryLinks(enabled: true, when_logged_in: false, when_admin: true);
		self::assertTrue($signer->isRequiredFor($admin));

		$this->setTemporaryLinks(enabled: true, when_logged_in: true, when_admin: false);
		self::assertFalse($signer->isRequiredFor($admin));
	}

	private function setTemporaryLinks(bool $enabled, bool $when_logged_in, bool $when_admin): void
	{
		Configs::set('temporary_image_link_enabled', $enabled);
		Configs::set('temporary_image_link_when_logged_in', $when_logged_in);
		Configs::set('temporary_image_link_when_admin', $when_admin);
	}
}
