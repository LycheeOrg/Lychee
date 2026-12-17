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

use App\DTO\MagicLinkToken;
use App\Models\Configs;
use App\Services\Auth\MagicLinkSigner;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\ConfiguresMagicLink;

/**
 * Feature 130, FR-130-09, FR-130-10, NFR-130-02, S-130-10 … S-130-19:
 * the `magic_link_login` middleware on the `gallery` web route.
 */
class MagicLinkLoginMiddlewareTest extends BaseApiWithDataTest
{
	use ConfiguresMagicLink;

	protected function setUp(): void
	{
		parent::setUp();
		// The middleware throttles per IP in the cache.
		Cache::flush();
		$this->configureMagicLink();
	}

	protected function tearDown(): void
	{
		Configs::set('magic_link_enabled', '0');
		$this->resetPro();
		parent::tearDown();
	}

	/**
	 * S-130-10: signed in, not remembered, token removed from the URL.
	 */
	public function testSignsInOnTheGallery(): void
	{
		$response = $this->get('/gallery?magic_link=' . $this->tokenFor());

		$response->assertRedirect(route('gallery'));
		$this->assertAuthenticatedAs($this->userMayUpload1);
		self::assertFalse(Auth::viaRemember());
		$response->assertCookieMissing(Auth::guard('web')->getRecallerName());
	}

	/**
	 * S-130-11: lands on the album, other query parameters kept.
	 */
	public function testSignsInOnTheAlbum(): void
	{
		$response = $this->get('/gallery/' . $this->album1->id . '?foo=bar&magic_link=' . $this->tokenFor());

		$response->assertRedirect(route('gallery', ['albumId' => $this->album1->id]) . '?foo=bar');
		$this->assertAuthenticatedAs($this->userMayUpload1);
	}

	/**
	 * S-130-12, FR-130-10: the link works more than once.
	 */
	public function testLinkWorksTwice(): void
	{
		$token = $this->tokenFor();

		$this->get('/gallery?magic_link=' . $token)->assertRedirect(route('gallery'));
		$this->assertAuthenticatedAs($this->userMayUpload1);

		Auth::logout();
		$this->assertGuest();

		$this->get('/gallery?magic_link=' . $token)->assertRedirect(route('gallery'));
		$this->assertAuthenticatedAs($this->userMayUpload1);
	}

	/**
	 * S-130-18: replaces the user signed in before.
	 */
	public function testReplacesSignedInUser(): void
	{
		$this->actingAs($this->userMayUpload2);

		$this->get('/gallery?magic_link=' . $this->tokenFor())->assertRedirect(route('gallery'));

		$this->assertAuthenticatedAs($this->userMayUpload1);
	}

	/**
	 * S-130-13.
	 */
	public function testExpiredLink(): void
	{
		$token = $this->tokenFor();
		$this->travel(301)->seconds();

		$this->assertRejected('/gallery?magic_link=' . $token, route('gallery'));
	}

	/**
	 * S-130-13: the rejection keeps the album and the other parameters.
	 */
	public function testRejectionKeepsTheAlbum(): void
	{
		$this->assertRejected(
			'/gallery/' . $this->album1->id . '?foo=bar&magic_link=garbage',
			route('gallery', ['albumId' => $this->album1->id]) . '?foo=bar'
		);
	}

	/**
	 * S-130-14.
	 */
	public function testTamperedLink(): void
	{
		$token = MagicLinkToken::tryParse($this->tokenFor());
		$forged = new MagicLinkToken(user_id: $this->admin->id, expires_at: $token->expires_at, mac: $token->mac);

		$this->assertRejected('/gallery?magic_link=' . $forged->toString(), route('gallery'));
	}

	/**
	 * S-130-14: an array in place of the token.
	 */
	public function testArrayParameter(): void
	{
		$this->assertRejected('/gallery?magic_link[]=' . $this->tokenFor(), route('gallery'));
	}

	/**
	 * S-130-15.
	 */
	public function testEmailChanged(): void
	{
		$token = $this->tokenFor();
		$this->userMayUpload1->email = 'changed@example.com';
		$this->userMayUpload1->save();

		$this->assertRejected('/gallery?magic_link=' . $token, route('gallery'));
	}

	/**
	 * S-130-16.
	 */
	public function testLdapAccount(): void
	{
		$token = $this->tokenFor();
		$this->userMayUpload1->is_ldap = true;
		$this->userMayUpload1->save();

		$this->assertRejected('/gallery?magic_link=' . $token, route('gallery'));
	}

	/**
	 * S-130-17.
	 */
	public function testFeatureInactive(): void
	{
		$token = $this->tokenFor();
		Configs::set('magic_link_enabled', '0');

		$this->assertRejected('/gallery?magic_link=' . $token, route('gallery'));
	}

	/**
	 * S-130-19: 10 tokens per IP per minute, the 11th is not even checked.
	 */
	public function testThrottledPerIp(): void
	{
		for ($i = 0; $i < 10; $i++) {
			$this->get('/gallery?magic_link=garbage');
		}

		$this->assertRejected('/gallery?magic_link=' . $this->tokenFor(), route('gallery'));
	}

	/**
	 * Without the parameter the middleware does nothing.
	 */
	public function testWithoutParameter(): void
	{
		$this->get('/gallery')->assertOk();
		$this->assertGuest();
	}

	private function tokenFor(): string
	{
		return resolve(MagicLinkSigner::class)->issue($this->userMayUpload1);
	}

	private function assertRejected(string $uri, string $target): void
	{
		$response = $this->get($uri);

		$response->assertRedirect($target . (str_contains($target, '?') ? '&' : '?') . 'magic_link_status=invalid');
		$this->assertGuest();
	}
}
