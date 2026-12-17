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

namespace Tests\Feature_v3\Notification;

use App\Enum\SizeVariantType;
use App\Mail\PhotosAdded;
use App\Models\Configs;
use App\Models\SizeVariant;
use App\Notifications\PhotoAdded;
use Illuminate\Support\Facades\Mail;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Thumbs in the "photos added" e-mail (Feature 121, FR-121-08 C9, S-121-15).
 *
 * `userMayUpload1` is told about `subPhoto4`, which they see through `perm44`
 * (public). With the grant off they have no full-photo access, so the photo is
 * protected for them: the decision is made for the recipient, not for the
 * console process that sends the mail.
 */
class ProtectedPhotosAddedMailTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();
		Configs::set('grants_full_photo_access', '1');
		Configs::set('secure_image_link_enabled', '0');
		Configs::set('temporary_image_link_enabled', '0');
		Configs::set('new_photos_notification', '1');
		$this->userMayUpload1->email = 'recipient@example.com';
		$this->userMayUpload1->save();
		$this->userMayUpload1->notify(new PhotoAdded($this->subPhoto4));
	}

	protected function tearDown(): void
	{
		Configs::set('new_photos_notification', '0');
		parent::tearDown();
	}

	public function testThumbHidesThePathForARecipientWithoutFullPhotoAccess(): void
	{
		$this->setAlbumGrant(false);

		$html = $this->sentMail();

		self::assertStringContainsString('/image/', $html);
		self::assertStringNotContainsString($this->thumbPath(), $html);
	}

	public function testThumbKeepsItsStaticUrlWithFullPhotoAccess(): void
	{
		$this->setAlbumGrant(true);

		self::assertStringContainsString($this->thumbPath(), $this->sentMail());
	}

	private function setAlbumGrant(bool $granted): void
	{
		$this->perm44->grants_full_photo_access = $granted;
		$this->perm44->save();
	}

	private function thumbPath(): string
	{
		return SizeVariant::query()->where('photo_id', '=', $this->subPhoto4->id)->where('type', '=', SizeVariantType::THUMB)->value('short_path');
	}

	private function sentMail(): string
	{
		Mail::fake();
		$this->artisan('lychee:photos_added_notification')->assertExitCode(0);

		$html = null;
		Mail::assertSent(PhotosAdded::class, function (PhotosAdded $mail) use (&$html): bool {
			$html = $mail->render();

			return $mail->hasTo('recipient@example.com');
		});
		self::assertIsString($html);

		return $html;
	}
}
