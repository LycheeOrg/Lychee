<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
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

namespace Tests\Unit\Actions\Photo\Pipes\Init;

use App\Actions\Photo\Pipes\Init\FindLivePartner;
use App\DTO\ImportMode;
use App\DTO\ImportParam;
use App\DTO\PhotoCreate\InitDTO;
use App\Enum\UserUploadTrustLevel;
use App\Image\Files\NativeLocalFile;
use App\Metadata\Extractor;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Services\Image\FileExtensionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\AbstractTestCase;

/**
 * Feature 137 (FR-137-05, S-137-21 … 24): the other half of a live photo is
 * one of the uploader's own photos.
 */
class FindLivePartnerTest extends AbstractTestCase
{
	use DatabaseTransactions;

	private const string CONTENT_ID = 'E905E6C6-C747-4805-942F-9904A0281F02';

	private User $owner;
	private Album $album;

	protected function setUp(): void
	{
		parent::setUp();
		$this->owner = User::factory()->create();
		$this->album = Album::factory()->as_root()->owned_by($this->owner)->create();
	}

	public function testTheOwnersStillFindsTheVideo(): void
	{
		$video = $this->video_of($this->owner, $this->album);

		self::assertSame($video->id, $this->run_pipe($this->state())?->id);
	}

	public function testTheOwnersVideoFindsTheStill(): void
	{
		$still = $this->still_of($this->owner, $this->album);

		self::assertSame($still->id, $this->run_pipe($this->state(mime_type: 'video/quicktime'))?->id);
	}

	/** S-137-21: an upload into another user's album never takes the album owner's video. */
	public function testAnotherUsersStillFindsNothing(): void
	{
		$this->video_of($this->owner, $this->album);

		self::assertNull($this->run_pipe($this->state(uploader: User::factory()->create())));
	}

	/** S-137-22: nor attaches a video to the album owner's still. */
	public function testAnotherUsersVideoFindsNothing(): void
	{
		$this->still_of($this->owner, $this->album);

		self::assertNull($this->run_pipe($this->state(uploader: User::factory()->create(), mime_type: 'video/quicktime')));
	}

	/**
	 * S-137-23: a guest's upload is owned by the album owner, but the guest
	 * owns nothing, whatever `guest_upload_trust_level` says.
	 */
	public function testAGuestUploadFindsNothing(): void
	{
		$this->video_of($this->owner, $this->album);

		self::assertNull($this->run_pipe($this->state(guest: true)));
	}

	/** The uploader's own half is found even when another user's half with the same content id is in the album. */
	public function testTheUploadersOwnHalfWins(): void
	{
		$other = User::factory()->create();
		$this->video_of($this->owner, $this->album);
		$own = $this->video_of($other, $this->album);

		self::assertSame($own->id, $this->run_pipe($this->state(uploader: $other))?->id);
	}

	/** S-137-24: outside an album, another user's unsorted video is not a partner either. */
	public function testAnotherUsersUnsortedVideoFindsNothing(): void
	{
		$this->video_of($this->owner, null);

		self::assertNull($this->run_pipe($this->state(album: null, uploader: User::factory()->create())));
	}

	public function testAnAdminPairsAnyPhoto(): void
	{
		$video = $this->video_of($this->owner, $this->album);
		$admin = User::factory()->may_administrate()->create();

		self::assertSame($video->id, $this->run_pipe($this->state(uploader: $admin))?->id);
	}

	/** Pairing does not depend on the trust level: the still is held for approval like any upload (S-137-15). */
	public function testTheOwnersUploadThatIsNotTrustedStillPairs(): void
	{
		$video = $this->video_of($this->owner, $this->album);
		foreach ([UserUploadTrustLevel::CHECK, UserUploadTrustLevel::MONITOR, UserUploadTrustLevel::TRUST_BUT_VERIFY] as $trust) {
			self::assertSame($video->id, $this->run_pipe($this->state(trust: $trust))?->id, $trust->value);
		}
	}

	private function video_of(User $owner, ?Album $album): Photo
	{
		$factory = Photo::factory()->owned_by($owner);

		return ($album === null ? $factory : $factory->in($album))->create([
			'mime_type' => 'video/quicktime',
			'live_photo_content_id' => self::CONTENT_ID,
		]);
	}

	private function still_of(User $owner, Album $album): Photo
	{
		return Photo::factory()->owned_by($owner)->in($album)->create(['live_photo_content_id' => self::CONTENT_ID]);
	}

	private function run_pipe(InitDTO $state): ?Photo
	{
		$pipe = new FindLivePartner(resolve(FileExtensionService::class));

		return $pipe->handle($state, fn (InitDTO $s): InitDTO => $s)->live_partner;
	}

	private function state(
		Album|false|null $album = false,
		?User $uploader = null,
		UserUploadTrustLevel $trust = UserUploadTrustLevel::TRUSTED,
		string $mime_type = 'image/jpeg',
		bool $guest = false,
	): InitDTO {
		$state = new InitDTO(
			parameters: new ImportParam(
				import_mode: new ImportMode(guest_upload: $guest),
				intended_owner_id: ($uploader ?? $this->owner)->id,
				upload_trust_level: $trust,
			),
			source_file: \Mockery::mock(NativeLocalFile::class),
			album: $album === false ? $this->album : $album,
		);
		$state->exif_info = new Extractor();
		$state->exif_info->mime_type = $mime_type;
		$state->exif_info->live_photo_content_id = self::CONTENT_ID;

		return $state;
	}
}
