<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The magic sign-in link mail (Feature 130, DO-130-06, FR-130-06).
 */
class MagicLinkLogin extends Mailable
{
	/**
	 * @param string $url              the gallery or album URL carrying the token
	 * @param string $username         the account the link signs in
	 * @param string $site_title       `site_title`
	 * @param int    $lifetime_minutes `magic_link_lifetime`
	 */
	public function __construct(
		public readonly string $url,
		public readonly string $username,
		public readonly string $site_title,
		public readonly int $lifetime_minutes,
	) {
	}

	public function envelope(): Envelope
	{
		return new Envelope(subject: __('dialogs.login.magic_link_mail_subject', ['title' => $this->site_title]));
	}

	public function content(): Content
	{
		return new Content(markdown: 'emails.magic-link');
	}
}
