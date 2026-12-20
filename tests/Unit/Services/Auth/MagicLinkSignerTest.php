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

namespace Tests\Unit\Services\Auth;

use App\DTO\MagicLinkToken;
use App\Enum\MagicLinkRejection;
use App\Exceptions\MagicLinkRejectedException;
use App\Models\Configs;
use App\Models\User;
use App\Services\Auth\MagicLinkSigner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LycheeVerify\Contract\Status;
use ParagonIE\ConstantTime\Base64;
use Tests\AbstractTestCase;
use Tests\Traits\ConfiguresMagicLink;

/**
 * Feature 130, FR-130-01, FR-130-05, FR-130-07, FR-130-10, NFR-130-03, ADR-130-01:
 * the gate, eligibility and the stateless HMAC token.
 */
class MagicLinkSignerTest extends AbstractTestCase
{
	use DatabaseTransactions;
	use ConfiguresMagicLink;

	private User $user;

	protected function setUp(): void
	{
		parent::setUp();
		$this->configureMagicLink();
		$this->user = User::factory()->create(['email' => 'alice@example.com']);
	}

	protected function tearDown(): void
	{
		$this->resetPro();
		parent::tearDown();
	}

	/**
	 * FR-130-01, S-130-06: active only with v8, Pro, the setting on and a mail configuration.
	 */
	public function testActiveWithEveryPrerequisite(): void
	{
		$signer = resolve(MagicLinkSigner::class);

		self::assertTrue($signer->isActive());
		self::assertSame([], $signer->unmetPrerequisites());
	}

	public function testInactiveWithSettingOff(): void
	{
		Configs::set('magic_link_enabled', '0');

		$signer = resolve(MagicLinkSigner::class);

		self::assertFalse($signer->isActive());
		self::assertSame([], $signer->unmetPrerequisites());
	}

	public function testInactiveWithoutV8(): void
	{
		config(['features.v8' => false]);

		$signer = resolve(MagicLinkSigner::class);

		self::assertFalse($signer->isActive());
		self::assertSame([MagicLinkSigner::NEEDS_V8], $signer->unmetPrerequisites());
	}

	public function testInactiveWithSupporterEdition(): void
	{
		$this->requirePro(Status::SUPPORTER_EDITION);

		$signer = resolve(MagicLinkSigner::class);

		self::assertFalse($signer->isActive());
		self::assertSame([MagicLinkSigner::NEEDS_PRO], $signer->unmetPrerequisites());
	}

	public function testInactiveWithFreeEdition(): void
	{
		$this->requirePro(Status::FREE_EDITION);

		self::assertFalse(resolve(MagicLinkSigner::class)->isActive());
	}

	public function testInactiveWithoutMail(): void
	{
		config(['mail.mailers.smtp.host' => null]);

		$signer = resolve(MagicLinkSigner::class);

		self::assertFalse($signer->isActive());
		self::assertSame([MagicLinkSigner::NEEDS_MAIL], $signer->unmetPrerequisites());
	}

	public function testLifetimeInSeconds(): void
	{
		Configs::set('magic_link_lifetime', '7');

		self::assertSame(420, resolve(MagicLinkSigner::class)->lifetimeInSeconds());
	}

	public function testIssuedTokenIsAccepted(): void
	{
		$signer = resolve(MagicLinkSigner::class);

		self::assertTrue($this->user->is($signer->check($signer->issue($this->user))));
	}

	/**
	 * FR-130-07: one base64url value of 64 characters, safe in a URL as is.
	 */
	public function testTokenIsOneBase64UrlValue(): void
	{
		self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{64}$/', resolve(MagicLinkSigner::class)->issue($this->user));
	}

	public function testTokenCarriesUserAndLifetime(): void
	{
		$this->freezeTime();

		$token = MagicLinkToken::tryParse(resolve(MagicLinkSigner::class)->issue($this->user));

		self::assertNotNull($token);
		self::assertSame($this->user->id, $token->user_id);
		self::assertSame(now()->timestamp + 300, $token->expires_at);
	}

	/**
	 * S-130-12, FR-130-10: a link works more than once.
	 */
	public function testTokenIsReusable(): void
	{
		$signer = resolve(MagicLinkSigner::class);
		$value = $signer->issue($this->user);

		self::assertTrue($this->user->is($signer->check($value)));
		self::assertTrue($this->user->is($signer->check($value)));
	}

	public function testTokenIsAcceptedUntilItExpires(): void
	{
		$signer = resolve(MagicLinkSigner::class);
		$value = $signer->issue($this->user);

		$this->travel(299)->seconds();

		self::assertTrue($this->user->is($signer->check($value)));
	}

	/**
	 * S-130-13.
	 */
	public function testExpiredTokenIsRejected(): void
	{
		$signer = resolve(MagicLinkSigner::class);
		$value = $signer->issue($this->user);

		$this->travel(300)->seconds();

		$this->assertRejected(MagicLinkRejection::EXPIRED, fn () => $signer->check($value));
	}

	public function testGarbageIsRejected(): void
	{
		$this->assertRejected(MagicLinkRejection::MALFORMED, fn () => resolve(MagicLinkSigner::class)->check('not-a-token'));
	}

	/**
	 * S-130-14: another account's id.
	 */
	public function testOtherUserIdIsRejected(): void
	{
		$other = User::factory()->create(['email' => 'bob@example.com']);
		$signer = resolve(MagicLinkSigner::class);
		$token = MagicLinkToken::tryParse($signer->issue($this->user));

		$forged = new MagicLinkToken(user_id: $other->id, expires_at: $token->expires_at, mac: $token->mac);

		$this->assertRejected(MagicLinkRejection::BAD_MAC, fn () => $signer->check($forged->toString()));
	}

	/**
	 * S-130-14: a later expiry.
	 */
	public function testLaterExpiryIsRejected(): void
	{
		$signer = resolve(MagicLinkSigner::class);
		$token = MagicLinkToken::tryParse($signer->issue($this->user));

		$forged = new MagicLinkToken(user_id: $token->user_id, expires_at: $token->expires_at + 3600, mac: $token->mac);

		$this->assertRejected(MagicLinkRejection::BAD_MAC, fn () => $signer->check($forged->toString()));
	}

	/**
	 * S-130-14: an altered MAC.
	 */
	public function testAlteredMacIsRejected(): void
	{
		$signer = resolve(MagicLinkSigner::class);
		$token = MagicLinkToken::tryParse($signer->issue($this->user));
		$mac = $token->mac;
		$mac[0] = $mac[0] === "\x00" ? "\x01" : "\x00";

		$forged = new MagicLinkToken(user_id: $token->user_id, expires_at: $token->expires_at, mac: $mac);

		$this->assertRejected(MagicLinkRejection::BAD_MAC, fn () => $signer->check($forged->toString()));
	}

	/**
	 * S-130-15, FR-130-10: changing the email cancels the link.
	 */
	public function testEmailChangeCancelsTheLink(): void
	{
		$signer = resolve(MagicLinkSigner::class);
		$value = $signer->issue($this->user);

		$this->user->email = 'alice@elsewhere.example';
		$this->user->save();

		$this->assertRejected(MagicLinkRejection::BAD_MAC, fn () => $signer->check($value));
	}

	/**
	 * S-130-16: deleted account.
	 */
	public function testDeletedUserIsRejected(): void
	{
		$signer = resolve(MagicLinkSigner::class);
		$value = $signer->issue($this->user);

		$this->user->delete();

		$this->assertRejected(MagicLinkRejection::UNKNOWN_USER, fn () => $signer->check($value));
	}

	/**
	 * S-130-16, FR-130-05: LDAP accounts are not eligible.
	 */
	public function testLdapUserIsRejected(): void
	{
		$signer = resolve(MagicLinkSigner::class);
		$value = $signer->issue($this->user);

		$this->user->is_ldap = true;
		$this->user->save();

		self::assertFalse($signer->isEligible($this->user));
		$this->assertRejected(MagicLinkRejection::INELIGIBLE, fn () => $signer->check($value));
	}

	public function testUserWithoutEmailIsNotEligible(): void
	{
		$signer = resolve(MagicLinkSigner::class);

		self::assertTrue($signer->isEligible(User::factory()->make(['email' => 'carol@example.com'])));
		self::assertFalse($signer->isEligible(User::factory()->make(['email' => null])));
		self::assertFalse($signer->isEligible(User::factory()->make(['email' => ''])));
	}

	/**
	 * NFR-130-03: the MAC input starts with its own prefix.
	 */
	public function testMacWithoutPrefixIsRejected(): void
	{
		$expires_at = now()->timestamp + 300;
		$payload = $this->user->id . '|' . $expires_at . '|' . $this->user->email;
		$mac = hash_hmac('sha256', $payload, $this->appKey(), true);

		$forged = new MagicLinkToken(user_id: $this->user->id, expires_at: $expires_at, mac: $mac);

		$this->assertRejected(MagicLinkRejection::BAD_MAC, fn () => resolve(MagicLinkSigner::class)->check($forged->toString()));
	}

	public function testMacWithPrefixIsAccepted(): void
	{
		$expires_at = now()->timestamp + 300;
		$payload = 'lychee-magic-link-v1|' . $this->user->id . '|' . $expires_at . '|' . $this->user->email;
		$mac = hash_hmac('sha256', $payload, $this->appKey(), true);

		$token = new MagicLinkToken(user_id: $this->user->id, expires_at: $expires_at, mac: $mac);

		self::assertTrue($this->user->is(resolve(MagicLinkSigner::class)->check($token->toString())));
	}

	public function testAppKeyChangeCancelsTheLink(): void
	{
		$signer = resolve(MagicLinkSigner::class);
		$value = $signer->issue($this->user);

		config(['app.key' => 'base64:' . Base64::encode(random_bytes(32))]);

		$this->assertRejected(MagicLinkRejection::BAD_MAC, fn () => $signer->check($value));
	}

	/**
	 * @param \Closure(): mixed $check
	 */
	private function assertRejected(MagicLinkRejection $expected, \Closure $check): void
	{
		try {
			$check();
		} catch (MagicLinkRejectedException $e) {
			self::assertSame($expected, $e->reason);

			return;
		}

		self::fail('The token was accepted.');
	}

	private function appKey(): string
	{
		$key = (string) config('app.key');

		return str_starts_with($key, 'base64:') ? Base64::decode(substr($key, 7)) : $key;
	}
}
