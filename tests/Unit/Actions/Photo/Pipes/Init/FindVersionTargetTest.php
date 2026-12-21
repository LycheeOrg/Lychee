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

namespace Tests\Unit\Actions\Photo\Pipes\Init;

use App\Actions\Photo\Pipes\Init\FindVersionTarget;
use App\Actions\Photo\Trash;
use App\DTO\ImportMode;
use App\DTO\ImportParam;
use App\DTO\PhotoCreate\InitDTO;
use App\Enum\UserUploadTrustLevel;
use App\Image\Files\NativeLocalFile;
use App\Metadata\Extractor;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Repositories\ConfigManager;
use App\Services\Image\FileExtensionService;
use App\Services\Telemetry\TraceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LycheeVerify\Contract\VerifyInterface;
use Tests\AbstractTestCase;
use Tests\Constants\FreeVerifyier;
use Tests\Constants\SupporterVerifyier;

/**
 * Feature 134 (FR-134-01 … 04, S-134-05 … 07, S-134-09, S-134-13 … 16).
 */
class FindVersionTargetTest extends AbstractTestCase
{
	use DatabaseTransactions;

	private User $owner;
	private Album $album;
	private Photo $photo;

	protected function setUp(): void
	{
		parent::setUp();
		$this->owner = User::factory()->create();
		$this->album = Album::factory()->as_root()->owned_by($this->owner)->create();
		$this->photo = Photo::factory()->owned_by($this->owner)->in($this->album)->create(['title' => 'IMG_1']);
	}

	public function testTheOwnersTrustedUploadFindsThePhoto(): void
	{
		self::assertSame($this->photo->id, $this->run_pipe($this->state('IMG_1'))?->id);
	}

	public function testNothingWithoutTheSetting(): void
	{
		self::assertNull($this->run_pipe($this->state('IMG_1'), enabled: false));
	}

	/** SE is enough (Q-134-06 B): every other case runs on SE. */
	public function testNothingOnTheFreeEdition(): void
	{
		self::assertNull($this->run_pipe($this->state('IMG_1'), verify: new FreeVerifyier()));
	}

	public function testNothingOutsideARegularAlbum(): void
	{
		self::assertNull($this->run_pipe($this->state('IMG_1', album: null)));
	}

	public function testTheNameIsComparedExactly(): void
	{
		self::assertNull($this->run_pipe($this->state('img_1')));
		self::assertNull($this->run_pipe($this->state('IMG_10')));
	}

	/**
	 * A web upload keeps the extension in the title, an import does not:
	 * names are compared without their media extension on both sides.
	 */
	public function testMediaExtensionsAreIgnoredOnBothSides(): void
	{
		$web = Photo::factory()->owned_by($this->owner)->in($this->album)->create(['title' => 'IMG_2.JPG']);
		$raw = Photo::factory()->owned_by($this->owner)->in($this->album)->create(['title' => 'DSC1.NEF']);

		self::assertSame($this->photo->id, $this->run_pipe($this->state('IMG_1.jpeg'))?->id, 'web upload over an imported title');
		self::assertSame($web->id, $this->run_pipe($this->state('IMG_2'))?->id, 'import over a web title');
		self::assertSame($web->id, $this->run_pipe($this->state('IMG_2.jpg'))?->id, 'other case of the extension');
		self::assertSame($raw->id, $this->run_pipe($this->state('DSC1.jpg'))?->id, 'export over the RAW');
	}

	public function testOnlyMediaExtensionsAreDropped(): void
	{
		$photo = Photo::factory()->owned_by($this->owner)->in($this->album)->create(['title' => 'Holiday.2024']);

		self::assertSame($photo->id, $this->run_pipe($this->state('Holiday.2024.jpg'))?->id);
		self::assertNull($this->run_pipe($this->state('Holiday.jpg')));
	}

	public function testTheRawFileNameIsTheName(): void
	{
		$state = $this->state('converted-tmp-name');
		$state->raw_source_file = $this->file('IMG_1');

		self::assertSame($this->photo->id, $this->run_pipe($state)?->id);
	}

	public function testTheNameIsCutLikeATitle(): void
	{
		$long = str_repeat('a', 120);
		$photo = Photo::factory()->owned_by($this->owner)->in($this->album)->create(['title' => str_repeat('a', 100)]);

		self::assertSame($photo->id, $this->run_pipe($this->state($long))?->id);
	}

	public function testATrashedPhotoIsNoCandidate(): void
	{
		resolve(Trash::class)->everywhere([$this->photo->id]);

		self::assertNull($this->run_pipe($this->state('IMG_1')));
	}

	public function testAPhotoOfAnotherKindIsNoCandidate(): void
	{
		self::assertNull($this->run_pipe($this->state('IMG_1', mime_type: 'video/mp4')));
	}

	public function testAPhotoInAnotherAlbumIsNoCandidate(): void
	{
		$other = Album::factory()->as_root()->owned_by($this->owner)->create();

		self::assertNull($this->run_pipe($this->state('IMG_1', album: $other)));
	}

	public function testTwoCandidatesGiveNone(): void
	{
		Photo::factory()->owned_by($this->owner)->in($this->album)->create(['title' => 'IMG_1']);

		self::assertNull($this->run_pipe($this->state('IMG_1')));
	}

	public function testAnotherUsersUploadGivesNone(): void
	{
		$guest = User::factory()->create();

		self::assertNull($this->run_pipe($this->state('IMG_1', uploader: $guest)));
	}

	/**
	 * A guest's upload is owned by the album owner and may be trusted
	 * (`guest_upload_trust_level`): it still never replaces a photo.
	 */
	public function testATrustedGuestUploadGivesNone(): void
	{
		self::assertNull($this->run_pipe($this->state('IMG_1', guest: true)));
	}

	public function testAnAdminVersionsAnyPhoto(): void
	{
		$admin = User::factory()->may_administrate()->create();

		self::assertSame($this->photo->id, $this->run_pipe($this->state('IMG_1', uploader: $admin))?->id);
	}

	public function testAnUploadThatIsNotTrustedGivesNone(): void
	{
		foreach ([UserUploadTrustLevel::CHECK, UserUploadTrustLevel::MONITOR, UserUploadTrustLevel::TRUST_BUT_VERIFY] as $trust) {
			self::assertNull($this->run_pipe($this->state('IMG_1', trust: $trust)), $trust->value);
		}
	}

	public function testALivePartnerGivesNone(): void
	{
		$state = $this->state('IMG_1');
		$state->live_partner = $this->photo;

		self::assertNull($this->run_pipe($state));
	}

	private function run_pipe(InitDTO $state, bool $enabled = true, ?VerifyInterface $verify = null): ?Photo
	{
		$config_manager = \Mockery::mock(ConfigManager::class);
		$config_manager->shouldReceive('getValueAsBool')->with('photo_versioning_enabled')->andReturn($enabled);
		$pipe = new FindVersionTarget($config_manager, $verify ?? new SupporterVerifyier(), resolve(FileExtensionService::class), resolve(TraceService::class));

		return $pipe->handle($state, fn (InitDTO $s): InitDTO => $s)->version_target;
	}

	private function state(
		string $name,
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
			source_file: $this->file($name),
			album: $album === false ? $this->album : $album,
		);
		$state->exif_info = new Extractor();
		$state->exif_info->mime_type = $mime_type;

		return $state;
	}

	private function file(string $basename): NativeLocalFile
	{
		$file = \Mockery::mock(NativeLocalFile::class);
		$file->shouldReceive('getOriginalBasename')->andReturn($basename);

		return $file;
	}
}
