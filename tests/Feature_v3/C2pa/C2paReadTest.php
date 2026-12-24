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

namespace Tests\Feature_v3\C2pa;

use App\Actions\Photo\C2pa\SaveC2paVerdict;
use App\Constants\PhotoAlbum as PA;
use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Enum\CullStatus;
use App\Metadata\C2pa\C2paVerdict;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\PhotoC2pa;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use function Safe\file_get_contents;
use function Safe\json_decode;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Feature 138, FR-138-11, FR-138-20 (S-138-12): `GET /Albums/{album_id}/{photo_id}/c2pa`.
 *
 * `album4` is public, owned by `userLocked`, and holds `photo4`.
 */
class C2paReadTest extends BaseApiWithDataTest
{
	/** @var array<string,string> */
	private array $culling_before = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->culling_before = Configs::query()->whereIn('key', ['culling_enabled', 'rejected_photos_visibility'])->pluck('value', 'key')->all();
		$this->store($this->photo4, 'trusted', C2paTrustList::OFFICIAL);
	}

	protected function tearDown(): void
	{
		Configs::set('c2pa_enabled', true);
		Configs::set('c2pa_visibility', 'owner');
		foreach ($this->culling_before as $key => $value) {
			Configs::set($key, $value);
		}
		parent::tearDown();
	}

	public function testTheOwnerSeesTheCredentials(): void
	{
		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertOk($response);
		$response->assertJsonPath('verdict.state', 'trusted');
		$response->assertJsonPath('verdict.trust_list', 'official');
		$response->assertJsonPath('verdict.is_upload_check', true);
		$response->assertJsonPath('verdict.is_file_modified', false);
		$response->assertJsonPath('verdict.signer', 'C2PA Signer');
		$response->assertJsonPath('verdict.issuer', 'C2PA Test Signing Cert');
		$response->assertJsonPath('verdict.signed_at', null);
		$response->assertJsonPath('verdict.generator', 'Lychee test fixture 1.0');
		$response->assertJsonPath('verdict.source_type', 'digitalCapture');
		$response->assertJsonPath('verdict.is_ai_generated', false);
		$response->assertJsonPath('verdict.actions', ['c2pa.created', 'c2pa.cropped']);
		$response->assertJsonPath('verdict.ingredients_count', 0);
		$response->assertJsonPath('verdict.failure_codes', []);
		$response->assertJsonPath('verdict.checked_at', fn ($time) => is_string($time) && strtotime($time) !== false);
		// The raw report stays on the server.
		$response->assertJsonMissingPath('verdict.report');
		$response->assertJsonMissingPath('verdict.validator_version');
	}

	public function testInvalidCredentialsNameTheFailure(): void
	{
		$this->store($this->photo4, 'invalid');

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertOk($response);
		$response->assertJsonPath('verdict.state', 'invalid');
		$response->assertJsonPath('verdict.trust_list', null);
		$response->assertJsonPath('verdict.failure_codes', fn ($codes) => in_array('assertion.dataHash.mismatch', $codes, true));
	}

	public function testFlagsOfABackfilledAndRewrittenFile(): void
	{
		resolve(SaveC2paVerdict::class)->do(self::originalId($this->photo4), new C2paVerdict(C2paState::INVALID, report: self::recorded('invalid')), is_upload_check: false, is_file_modified: true);

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertOk($response);
		$response->assertJsonPath('verdict.is_upload_check', false);
		$response->assertJsonPath('verdict.is_file_modified', true);
	}

	public function testGenerativeAiIsSpelledOut(): void
	{
		$this->store($this->photo4, 'ai');

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertOk($response);
		$response->assertJsonPath('verdict.source_type', 'trainedAlgorithmicMedia');
		$response->assertJsonPath('verdict.is_ai_generated', true);
	}

	public function testOtherUsersAndGuestsAtLevelOwner(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertForbidden($response);

		auth()->logout();
		$response = $this->getJsonV3($this->uri($this->album4->id, $this->photo4));
		$this->assertUnauthorized($response);
	}

	public function testGuestsAtLevelGuest(): void
	{
		Configs::set('c2pa_visibility', 'guest');

		$response = $this->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertOk($response);
		$response->assertJsonPath('verdict.state', 'trusted');
	}

	public function testLoggedInUsersAtLevelAuthenticated(): void
	{
		Configs::set('c2pa_visibility', 'authenticated');

		$this->assertOk($this->actingAs($this->userMayUpload1)->getJsonV3($this->uri($this->album4->id, $this->photo4)));

		auth()->logout();
		$this->assertUnauthorized($this->getJsonV3($this->uri($this->album4->id, $this->photo4)));
	}

	public function testOnlyAdminsAtLevelAdmin(): void
	{
		Configs::set('c2pa_visibility', 'admin');

		$this->assertForbidden($this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4)));
		$this->assertOk($this->actingAs($this->admin)->getJsonV3($this->uri($this->album4->id, $this->photo4)));
	}

	/**
	 * In an album without owner, `owner` is the photo owner (as FR-132-07).
	 */
	public function testUnsortedAtLevelOwnerIsThePhotoOwner(): void
	{
		$this->store($this->photoUnsorted, 'valid');

		$response = $this->actingAs($this->userMayUpload1)->getJsonV3($this->uri('unsorted', $this->photoUnsorted));

		$this->assertOk($response);
		$response->assertJsonPath('verdict.state', 'valid');
	}

	public function testPhotoNotInTheAlbumIsForbidden(): void
	{
		Configs::set('c2pa_visibility', 'guest');

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo1));

		$this->assertForbidden($response);
	}

	/**
	 * A photo waiting for moderation is in the album but not in its listing:
	 * only its owner and admins read its credentials.
	 */
	public function testPhotoWaitingForModerationIsForbiddenToVisitors(): void
	{
		Configs::set('c2pa_visibility', 'guest');
		Photo::query()->whereKey($this->photo4->id)->update(['is_validated' => false]);
		$uri = $this->uri($this->album4->id, $this->photo4);

		$this->assertUnauthorized($this->getJsonV3($uri));
		$this->assertForbidden($this->actingAs($this->userMayUpload1)->getJsonV3($uri));
		$this->assertOk($this->actingAs($this->userLocked)->getJsonV3($uri));
		$this->assertOk($this->actingAs($this->admin)->getJsonV3($uri));
	}

	/**
	 * Neither is a reject the instance hides from this viewer (FR-129-18).
	 */
	public function testRejectHiddenFromVisitorsIsForbiddenToGuests(): void
	{
		Configs::set('c2pa_visibility', 'guest');
		Configs::set('culling_enabled', true);
		Configs::set('rejected_photos_visibility', 'hidden_from_visitors');
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->photo4->id)->update(['cull_status' => CullStatus::REJECTED->value]);
		$uri = $this->uri($this->album4->id, $this->photo4);

		$this->assertUnauthorized($this->getJsonV3($uri));
		$this->assertOk($this->actingAs($this->userMayUpload1)->getJsonV3($uri));
	}

	/** On the timeline and in a search v8 names no album of the photo: admins need none (FR-138-09). */
	public function testAdminsReadThroughAnyAlbum(): void
	{
		$this->assertOk($this->actingAs($this->admin)->getJsonV3($this->uri('timeline', $this->photo4)));
		$this->assertOk($this->actingAs($this->admin)->getJsonV3($this->uri('unsorted', $this->photo4)));
	}

	/**
	 * The photo is only known by its id: an unknown one is not in the album.
	 */
	public function testUnknownPhotoIsNotInTheAlbum(): void
	{
		Configs::set('c2pa_visibility', 'guest');

		$response = $this->actingAs($this->userLocked)->getJsonV3('Albums/' . $this->album4->id . '/' . str_repeat('a', 24) . '/c2pa');

		$this->assertForbidden($response);
	}

	public function testUnknownAlbumIsNotFound(): void
	{
		$response = $this->actingAs($this->userLocked)->getJsonV3('Albums/' . str_repeat('a', 24) . '/' . $this->photo4->id . '/c2pa');

		$this->assertNotFound($response);
	}

	public function testMalformedIdsAreRefused(): void
	{
		$response = $this->actingAs($this->userLocked)->getJsonV3('Albums/' . $this->album4->id . '/not-an-id/c2pa');

		$this->assertUnprocessable($response);
	}

	public function testWithTheSwitchOffItIsForbiddenForAdminsToo(): void
	{
		// FR-138-20, D15: the rows are kept, nobody reads them.
		Configs::set('c2pa_enabled', false);

		$response = $this->actingAs($this->admin)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertForbidden($response);
		self::assertNotNull(PhotoC2pa::query()->find(self::originalId($this->photo4)));
	}

	public function testV8Only(): void
	{
		Config::set('features.v8', false);

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		self::assertContains($response->getStatusCode(), [403, 404]);
	}

	/**
	 * Works with ids: the photo is never loaded, the album only for the
	 * access check, and not at all for admins (as `GetLightroomEditRequest`).
	 */
	public function testLoadsNoPhotoAndNoAlbumForAdmins(): void
	{
		$photos = 0;
		$albums = 0;
		Photo::retrieved(function () use (&$photos): void { $photos++; });
		Album::retrieved(function () use (&$albums): void { $albums++; });

		$this->assertOk($this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4)));
		self::assertSame(0, $photos, 'no photo model for the owner');

		$albums = 0;
		$this->assertOk($this->actingAs($this->admin)->getJsonV3($this->uri($this->album4->id, $this->photo4)));
		self::assertSame(0, $photos, 'no photo model for an admin');
		self::assertSame(0, $albums, 'no album model for an admin');
	}

	public function testUncheckedPhotoGivesNull(): void
	{
		PhotoC2pa::query()->whereKey(self::originalId($this->photo4))->delete();

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertOk($response);
		$response->assertJsonPath('verdict', null);
	}

	public function testPhotoThatCouldNotBeCheckedGivesNull(): void
	{
		resolve(SaveC2paVerdict::class)->do(self::originalId($this->photo4), C2paVerdict::failed(C2paFailure::UNREADABLE), is_upload_check: true, is_file_modified: false);

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertOk($response);
		$response->assertJsonPath('verdict', null);
	}

	public function testPhotoWithoutManifestSaysNone(): void
	{
		resolve(SaveC2paVerdict::class)->do(self::originalId($this->photo4), new C2paVerdict(C2paState::NONE), is_upload_check: true, is_file_modified: false);

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertOk($response);
		$response->assertJsonPath('verdict.state', 'none');
		$response->assertJsonPath('verdict.signer', null);
		$response->assertJsonPath('verdict.actions', []);
	}

	public function testHostileManifestTextIsCut(): void
	{
		// NFR-138-07.
		$this->store($this->photo4, 'hostile');

		$response = $this->actingAs($this->userLocked)->getJsonV3($this->uri($this->album4->id, $this->photo4));

		$this->assertOk($response);
		self::assertSame(255, mb_strlen($response->json('verdict.signer')));
		$response->assertJsonPath('verdict.actions', ['c2pa.edited', 'c2pa.created']);
		$response->assertJsonPath('verdict.failure_codes', ['signingCredential.untrusted']);
	}

	/** D16: the verdict of an upload sits on the ORIGINAL it became. */
	private static function originalId(Photo $photo): int
	{
		return $photo->size_variants->getOriginal()->id;
	}

	private function uri(string $album_id, Photo $photo): string
	{
		return 'Albums/' . $album_id . '/' . $photo->id . '/c2pa';
	}

	private function store(Photo $photo, string $report, ?C2paTrustList $trust_list = null): void
	{
		$recorded = self::recorded($report);
		$state = C2paState::from(strtolower($recorded['validation_state']));
		resolve(SaveC2paVerdict::class)->do(self::originalId($photo), new C2paVerdict($state, $trust_list, $recorded), is_upload_check: true, is_file_modified: false);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function recorded(string $name): array
	{
		return json_decode(file_get_contents(base_path('tests/Samples/c2pa/reports/' . $name . '.json')), true);
	}
}
