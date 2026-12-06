<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers;

use App\Http\Middleware\LoginWithMagicLink;
use App\Http\Requests\Session\RequestMagicLinkRequest;
use App\Mail\MagicLinkLogin;
use App\Models\User;
use App\Repositories\ConfigManager;
use App\Services\Auth\MagicLinkSigner;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use function Safe\preg_replace;

/**
 * Sends magic sign-in links (Feature 130, API-130-01, ADR-130-01).
 *
 * The answer is 204 whether or not a mail goes out (NFR-130-01); the mail is
 * sent after the response, so its duration does not show either.
 * {@see LoginWithMagicLink} signs in when the link is opened.
 */
class MagicLinkController extends Controller
{
	/** At most one mail per account within this many seconds (FR-130-08). */
	public const COOLDOWN_SECONDS = 60;

	public function __construct(
		private readonly MagicLinkSigner $signer,
		private readonly ConfigManager $configs,
	) {
	}

	public function request(RequestMagicLinkRequest $request): void
	{
		$ip = (string) $request->ip();
		$user = $this->findRecipient($request->email, $ip);
		if ($user === null) {
			return;
		}

		if (!Cache::add(self::cooldownKey($user), true, self::COOLDOWN_SECONDS)) {
			$this->logNotSent('cooldown', $ip);

			return;
		}

		$mail = new MagicLinkLogin(
			url: $this->link($request->album_id, $this->signer->issue($user)),
			username: $user->username,
			site_title: $this->configs->getValueAsString('site_title'),
			lifetime_minutes: intdiv($this->signer->lifetimeInSeconds(), 60),
		);

		dispatch(fn () => self::send($user, $mail, $ip))->afterResponse();
	}

	/**
	 * The eligible account carrying `$email`, or `null` (logged with the reason).
	 *
	 * `users.email` is unique, so at most one account matches; the comparison
	 * is the database's, as for email login (Feature 091).
	 */
	private function findRecipient(string $email, string $ip): ?User
	{
		$user = User::query()->where('email', '=', $email)->first();
		if ($user === null) {
			$this->logNotSent('unknown', $ip);

			return null;
		}

		if (!$this->signer->isEligible($user)) {
			$this->logNotSent('ineligible', $ip);

			return null;
		}

		return $user;
	}

	private static function send(User $user, MagicLinkLogin $mail, string $ip): void
	{
		try {
			Mail::to((string) $user->email)->send($mail);
			Log::channel('login')->notice(__METHOD__ . ':' . __LINE__ . ' -- Magic link sent for user (' . $user->id . ') requested from ' . $ip);
		} catch (\Throwable $e) {
			Log::channel('login')->error(__METHOD__ . ':' . __LINE__ . ' -- Magic link mail for user (' . $user->id . ') failed: ' . get_class($e) . ': ' . $e->getMessage());
		}
	}

	private function logNotSent(string $reason, string $ip): void
	{
		Log::channel('login')->notice(__METHOD__ . ':' . __LINE__ . ' -- Magic link not sent (' . $reason . ') requested from ' . $ip);
	}

	/**
	 * The gallery or album URL carrying the token, on {@see self::publicRoot()} (FR-130-07).
	 *
	 * Never on the request's host: `route()` would follow a forged `Host`
	 * header and send the token to another server.
	 */
	private function link(?string $album_id, string $token): string
	{
		$album = $album_id === null ? [] : ['albumId' => $album_id];

		return self::publicRoot() . route('gallery', $album + [LoginWithMagicLink::QUERY_PARAMETER => $token], false);
	}

	/**
	 * `app.url` and the install path `app.dir_url` (`route(..., false)` drops
	 * the request's base path), on https when `APP_FORCE_HTTPS` is set:
	 * `URL::forceScheme()` does not reach a literal `app.url`.
	 */
	private static function publicRoot(): string
	{
		$root = rtrim((string) config('app.url'), '/') . (string) config('app.dir_url');
		$forced_https = config('features.force_https') === true;

		return $forced_https ? preg_replace('#^http://#i', 'https://', $root) : $root;
	}

	/**
	 * One cooldown per account (FR-130-08): every spelling the database matches
	 * to the account (case, accents) shares it.
	 */
	public static function cooldownKey(User $user): string
	{
		return 'magic_link_cooldown:' . $user->id;
	}
}
