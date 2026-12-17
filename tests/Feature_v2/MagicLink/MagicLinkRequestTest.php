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

namespace Tests\Feature_v2\MagicLink;

use App\Http\Controllers\MagicLinkController;
use App\Mail\MagicLinkLogin;
use App\Models\Configs;
use App\Services\Auth\MagicLinkSigner;
use Illuminate\Bus\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use LycheeVerify\Contract\Status;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\ConfiguresMagicLink;

/**
 * Feature 130, FR-130-04 … FR-130-06, FR-130-08, NFR-130-01: `POST Auth::magic-link`.
 */
class MagicLinkRequestTest extends BaseApiWithDataTest
{
	use ConfiguresMagicLink;

	protected function setUp(): void
	{
		parent::setUp();
		// The endpoint is throttled per IP and the cooldown lives in the cache.
		Cache::flush();
		Mail::fake();
		$this->configureMagicLink();
	}

	protected function tearDown(): void
	{
		Configs::set('magic_link_enabled', '0');
		$this->resetPro();
		parent::tearDown();
	}

	/**
	 * S-130-01: one mail to the account's address, with a link to the gallery that signs in that account.
	 */
	public function testSendsLinkToTheGallery(): void
	{
		$email = $this->userMayUpload1->email;

		$this->assertNoContent($this->postJson('Auth::magic-link', ['email' => $email]));

		Mail::assertSentCount(1);
		Mail::assertSent(MagicLinkLogin::class, function (MagicLinkLogin $mail) use ($email): bool {
			self::assertTrue($mail->hasTo($email));
			self::assertSame($this->userMayUpload1->username, $mail->username);
			self::assertSame(5, $mail->lifetime_minutes);
			self::assertStringStartsWith(self::appUrl() . '/gallery?magic_link=', $mail->url);

			self::assertTrue($this->userMayUpload1->is(resolve(MagicLinkSigner::class)->check($this->tokenOf($mail->url))));

			return true;
		});
	}

	/**
	 * S-130-02: the link opens the album the form was opened from.
	 */
	public function testSendsLinkToTheAlbum(): void
	{
		$this->assertNoContent($this->postJson('Auth::magic-link', [
			'email' => $this->userMayUpload1->email,
			'album_id' => $this->album1->id,
		]));

		Mail::assertSent(MagicLinkLogin::class, function (MagicLinkLogin $mail): bool {
			self::assertStringStartsWith(self::appUrl() . '/gallery/' . $this->album1->id . '?magic_link=', $mail->url);

			return true;
		});
	}

	/**
	 * S-130-23, FR-130-07: the link is built on `app.url`, never on the request's host.
	 */
	public function testLinkIgnoresTheRequestHost(): void
	{
		config(['app.url' => 'https://photos.example']);

		$this->assertNoContent($this->json('POST', 'http://evil.example/api/v2/Auth::magic-link', ['email' => $this->userMayUpload1->email]));

		Mail::assertSent(MagicLinkLogin::class, function (MagicLinkLogin $mail): bool {
			self::assertStringStartsWith('https://photos.example/gallery?magic_link=', $mail->url);

			return true;
		});
	}

	/**
	 * S-130-27, FR-130-07: on an `APP_DIR` install the link keeps the install path.
	 */
	public function testLinkKeepsTheInstallPath(): void
	{
		config(['app.url' => 'https://photos.example', 'app.dir_url' => '/lychee']);

		// Served under /lychee: the request's base path is /lychee.
		$this->assertNoContent($this->withServerVariables(['SCRIPT_NAME' => '/lychee/index.php', 'SCRIPT_FILENAME' => public_path('index.php')])
			->json('POST', 'https://photos.example/lychee/api/v2/Auth::magic-link', ['email' => $this->userMayUpload1->email]));

		Mail::assertSent(MagicLinkLogin::class, function (MagicLinkLogin $mail): bool {
			self::assertStringStartsWith('https://photos.example/lychee/gallery?magic_link=', $mail->url);

			return true;
		});
	}

	/**
	 * S-130-28, FR-130-07: `APP_FORCE_HTTPS` applies to the link even when `app.url` says http.
	 */
	public function testLinkFollowsForcedHttps(): void
	{
		config(['app.url' => 'http://photos.example', 'features.force_https' => true]);

		$this->assertNoContent($this->postJson('Auth::magic-link', ['email' => $this->userMayUpload1->email]));

		Mail::assertSent(MagicLinkLogin::class, function (MagicLinkLogin $mail): bool {
			self::assertStringStartsWith('https://photos.example/gallery?magic_link=', $mail->url);

			return true;
		});
	}

	/**
	 * S-130-24, FR-130-04: a non-string album id is a validation error, not a server error.
	 */
	public function testAlbumIdMustBeAString(): void
	{
		$this->assertUnprocessable($this->postJson('Auth::magic-link', ['email' => $this->userMayUpload1->email, 'album_id' => ['x']]));

		Mail::assertNothingSent();
	}

	/**
	 * S-130-08, FR-130-08: the cooldown belongs to the account, so every spelling the database matches shares it.
	 */
	public function testCooldownIsPerAccount(): void
	{
		$this->assertNoContent($this->postJson('Auth::magic-link', ['email' => $this->userMayUpload1->email]));

		self::assertTrue(Cache::has(MagicLinkController::cooldownKey($this->userMayUpload1)));
	}

	/**
	 * S-130-03.
	 */
	public function testUnknownAddressSendsNothing(): void
	{
		$this->assertNoContent($this->postJson('Auth::magic-link', ['email' => 'nobody@example.com']));

		Mail::assertNothingSent();
	}

	/**
	 * S-130-04, FR-130-05.
	 */
	public function testLdapAccountSendsNothing(): void
	{
		$this->userMayUpload1->is_ldap = true;
		$this->userMayUpload1->save();

		$this->assertNoContent($this->postJson('Auth::magic-link', ['email' => $this->userMayUpload1->email]));

		Mail::assertNothingSent();
	}

	/**
	 * S-130-06.
	 */
	public function testRefusedWithSettingOff(): void
	{
		Configs::set('magic_link_enabled', '0');

		$this->assertUnauthorized($this->postJson('Auth::magic-link', ['email' => $this->userMayUpload1->email]));

		Mail::assertNothingSent();
	}

	/**
	 * S-130-06.
	 */
	public function testRefusedWithoutPro(): void
	{
		$this->requirePro(Status::SUPPORTER_EDITION);

		$this->assertUnauthorized($this->postJson('Auth::magic-link', ['email' => $this->userMayUpload1->email]));
	}

	/**
	 * S-130-06.
	 */
	public function testRefusedWithoutMail(): void
	{
		config(['mail.from.address' => null]);

		$this->assertUnauthorized($this->postJson('Auth::magic-link', ['email' => $this->userMayUpload1->email]));
	}

	/**
	 * S-130-06.
	 */
	public function testRefusedWithoutV8(): void
	{
		config(['features.v8' => false]);

		$this->assertUnauthorized($this->postJson('Auth::magic-link', ['email' => $this->userMayUpload1->email]));
	}

	/**
	 * S-130-07.
	 */
	public function testInvalidInput(): void
	{
		$this->assertUnprocessable($this->postJson('Auth::magic-link', []));
		$this->assertUnprocessable($this->postJson('Auth::magic-link', ['email' => 'not an address']));
		$this->assertUnprocessable($this->postJson('Auth::magic-link', ['email' => str_repeat('a', 95) . '@example.com']));
		$this->assertUnprocessable($this->postJson('Auth::magic-link', ['email' => $this->userMayUpload1->email, 'album_id' => 'nope']));

		Mail::assertNothingSent();
	}

	/**
	 * S-130-08, FR-130-08: one mail per address per minute.
	 */
	public function testOneMailPerAddressPerMinute(): void
	{
		// Terminating callbacks pile up across requests of one test: send at once instead.
		resolve(Dispatcher::class)->withoutDispatchingAfterResponses();
		$email = $this->userMayUpload1->email;

		$this->assertNoContent($this->postJson('Auth::magic-link', ['email' => $email]));
		$this->assertNoContent($this->postJson('Auth::magic-link', ['email' => $email]));
		Mail::assertSentCount(1);

		$this->travel(61)->seconds();

		$this->assertNoContent($this->postJson('Auth::magic-link', ['email' => $email]));
		Mail::assertSentCount(2);
	}

	/**
	 * S-130-09, FR-130-08: 10 requests per hour per IP.
	 */
	public function testThrottledPerIp(): void
	{
		for ($i = 0; $i < 10; $i++) {
			$this->assertNoContent($this->postJson('Auth::magic-link', ['email' => 'nobody' . $i . '@example.com']));
		}

		$this->assertStatus($this->postJson('Auth::magic-link', ['email' => 'nobody@example.com']), 429);
	}

	/**
	 * FR-130-06: the mail names the site and the account, and holds the link and the lifetime.
	 */
	public function testMailContent(): void
	{
		$mail = new MagicLinkLogin(url: 'https://lychee.test/gallery?magic_link=1.2.abc', username: 'alice', site_title: 'My Photos', lifetime_minutes: 7);

		$mail->assertHasSubject('Sign in to My Photos');
		$mail->assertSeeInHtml('https://lychee.test/gallery?magic_link=1.2.abc', false);
		$mail->assertSeeInHtml('alice');
		$mail->assertSeeInHtml('7 minutes');
		$mail->assertSeeInText('https://lychee.test/gallery?magic_link=1.2.abc');
	}

	private static function appUrl(): string
	{
		return rtrim((string) config('app.url'), '/');
	}

	private function tokenOf(string $url): string
	{
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

		return (string) $query['magic_link'];
	}
}
