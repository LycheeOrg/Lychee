<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Middleware;

use App\Enum\MagicLinkRejection;
use App\Exceptions\MagicLinkRejectedException;
use App\Models\User;
use App\Services\Auth\MagicLinkSigner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Signs in with a magic link (Feature 130, FR-130-09, ADR-130-01).
 *
 * On the `gallery` web route: a request carrying `?magic_link=` is redirected
 * to the same URL without it, signed in as the link's account when the token
 * holds, with `magic_link_status=invalid` otherwise. The session is never
 * remembered and replaces any account signed in before.
 */
readonly class LoginWithMagicLink
{
	public const QUERY_PARAMETER = 'magic_link';
	public const STATUS_PARAMETER = 'magic_link_status';

	/** Tokens checked per client IP within the decay window. */
	public const MAX_ATTEMPTS = 10;

	/** Length of the window during which tokens are counted, in seconds. */
	public const DECAY_SECONDS = 60;

	public function __construct(
		private MagicLinkSigner $signer,
	) {
	}

	public function handle(Request $request, \Closure $next): mixed
	{
		if (!$request->query->has(self::QUERY_PARAMETER)) {
			return $next($request);
		}

		$ip = (string) $request->ip();
		try {
			$user = $this->authenticate($request->query(self::QUERY_PARAMETER), $ip);
		} catch (MagicLinkRejectedException $e) {
			Log::channel('login')->error(__METHOD__ . ':' . __LINE__ . ' -- Magic link rejected (' . $e->reason->value . ') from ' . $ip);

			return $this->redirectWithout($request, [self::STATUS_PARAMETER => 'invalid']);
		}

		Auth::login($user);
		$request->session()->regenerate();
		Log::channel('login')->notice(__METHOD__ . ':' . __LINE__ . ' -- User (' . $user->id . ') has logged in via magic link from ' . $ip);

		return $this->redirectWithout($request, []);
	}

	/**
	 * The account the token signs in.
	 *
	 * @throws MagicLinkRejectedException when the feature is inactive, the IP is throttled or the token is refused
	 */
	private function authenticate(mixed $value, string $ip): User
	{
		if (!$this->signer->isActive()) {
			throw new MagicLinkRejectedException(MagicLinkRejection::INACTIVE);
		}

		if (RateLimiter::increment('magic_link_login:' . $ip, self::DECAY_SECONDS) > self::MAX_ATTEMPTS) {
			throw new MagicLinkRejectedException(MagicLinkRejection::THROTTLED);
		}

		return $this->signer->check(is_string($value) ? $value : '');
	}

	/**
	 * The current URL without the token, plus `$extra` query parameters.
	 *
	 * @param array<string,string> $extra
	 */
	private function redirectWithout(Request $request, array $extra): RedirectResponse
	{
		$query = Arr::except($request->query(), [self::QUERY_PARAMETER, self::STATUS_PARAMETER]) + $extra;

		return redirect($request->url() . ($query === [] ? '' : '?' . Arr::query($query)));
	}
}
