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

namespace Tests\Feature_v3\Insights;

use App\Actions\Insights\CachedInsights;
use App\Actions\Insights\ComputeInsights;
use App\Actions\Insights\InsightsRevision;
use App\Actions\Insights\ResolveInsightsThumbs;
use App\Actions\Photo\SetHighlighted;
use App\Constants\PhotoAlbum as PA;
use App\DTO\Insights\InsightsPeriod;
use App\DTO\Insights\InsightsScope;
use App\Enum\CullStatus;
use App\Enum\RejectedPhotosVisibility;
use App\Enum\VisibilityLevel;
use App\Http\Resources\Insights\CapturePointData;
use App\Http\Resources\Insights\InsightsResource;
use App\Http\Resources\Insights\TimeSpanData;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LycheeVerify\Contract\Status;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Covers the public Insights scope (Feature 135, FR-135-01 … FR-135-07,
 * S-135-01 … S-135-11, ADR-135-01).
 *
 * Public set of the shared fixtures: photo4 (album4) and subPhoto4
 * (subAlbum4). Added here, owned by `$photographer`:
 *
 * | album          | access                              | photos                                   |
 * |----------------|-------------------------------------|------------------------------------------|
 * | pub            | public                              | q1 (highlighted here), q2, q10¹, q11², q13³ |
 * | pub_child      | public, child of pub                | q3                                       |
 * | priv           | private                             | q4, q2 (highlighted here)                |
 * | link           | public, link required               | q5                                       |
 * | locked         | public, password                    | q6                                       |
 * | nsfw           | public, sensitive                   | q7                                       |
 * | nsfw_child     | public, child of a sensitive album  | q8                                       |
 * | hidden_child   | public, child of a private album    | q9                                       |
 * | —              | —                                   | q12 (unsorted)                           |
 *
 * ¹ unvalidated, ² trashed, ³ rejected in pub.
 *
 * Counted (rejects shown): photo4, subPhoto4, q1, q2, q3, q13; albums:
 * album4, subAlbum4, pub, pub_child.
 */
class PublicInsightsTest extends BaseApiWithDataTest
{
	public int $computations = 0;
	private User $photographer;
	private Album $pub;
	private Album $priv;
	private Photo $q1;
	private Photo $q2;
	private Photo $q4;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireSe();
		Configs::set('insights_public', true);
		Cache::flush();

		$this->photographer = User::factory()->may_upload()->create();
		$this->pub = $this->album(public: true);
		$pub_child = $this->album(public: true, parent: $this->pub);
		$this->priv = $this->album(public: false);
		$link = $this->album(public: true, link_required: true);
		$locked = $this->album(public: true, password: true);
		$nsfw = $this->album(public: true, nsfw: true);
		$nsfw_child = $this->album(public: true, parent: $nsfw);
		$private_parent = $this->album(public: false);
		$hidden_child = $this->album(public: true, parent: $private_parent);

		$this->q1 = $this->photo($this->pub, '2025-01-01 10:00:00', ['is_highlighted' => true, 'latitude' => '51.8', 'longitude' => '5.8']);
		$this->q2 = $this->photo($this->pub, '2024-05-05 10:00:00');
		$this->photo($pub_child, '2025-02-02 10:00:00');
		$this->q4 = $this->photo($this->priv, '2025-03-03 10:00:00');
		$this->photo($link, '2025-03-04 10:00:00');
		$this->photo($locked, '2025-03-05 10:00:00');
		$this->photo($nsfw, '2025-03-06 10:00:00');
		$this->photo($nsfw_child, '2025-03-07 10:00:00');
		$this->photo($hidden_child, '2025-03-08 10:00:00');
		$this->photo($this->pub, '2025-03-09 10:00:00', ['is_validated' => false]);
		$trashed = $this->photo($this->pub, '2025-03-10 10:00:00');
		DB::table('trashed_photos')->insert(['photo_id' => $trashed->id, 'trashed_at' => now()]);
		Photo::factory()->owned_by($this->photographer)->create(['taken_at' => new Carbon('2025-03-11 10:00:00', 'UTC')]);
		$rejected = $this->photo($this->pub, '2025-03-12 10:00:00');
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $rejected->id)->where(PA::ALBUM_ID, '=', $this->pub->id)->update(['cull_status' => CullStatus::REJECTED->value]);

		// q2 is also in the private album, highlighted there only.
		$this->q2->albums()->attach($this->priv->id);
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->q2->id)->where(PA::ALBUM_ID, '=', $this->priv->id)->update(['is_highlighted' => true]);
		DB::table('photos')->where('id', '=', $this->q2->id)->update(['is_highlighted' => true]);
	}

	protected function tearDown(): void
	{
		Configs::set('insights_public', false);
		Configs::set('login_required', false);
		Configs::set('culling_enabled', false);
		Configs::set('rejected_photos_visibility', RejectedPhotosVisibility::SHOWN->value);
		Configs::set('culling_visibility', VisibilityLevel::EDITOR->value);
		$this->resetSe();
		parent::tearDown();
	}

	public function testGuestReadsThePublicGallery(): void
	{
		$response = $this->getJsonV3('Insights/public', ['period' => 'library']);

		$this->assertOk($response);
		$response->assertJsonPath('overview.total', 6);
		$response->assertJsonPath('overview.albums', 4);
		$response->assertJsonPath('overview.photos_without_album', 0);
		$response->assertJsonPath('storage', null);
	}

	public function testPhotoInAPublicAndAPrivateAlbumCountsOnceAndKeepsItsPublicHighlight(): void
	{
		$response = $this->getJsonV3('Insights/public', ['period' => 'library']);

		$this->assertOk($response);
		// q1 highlighted in pub; q2 highlighted in priv only.
		$response->assertJsonPath('overview.highlighted', 1);
		$response->assertJsonPath('places.located', 1 + 2);
	}

	public function testRejectsHiddenFromGuestsAreNotCounted(): void
	{
		Configs::set('culling_enabled', true);
		Configs::set('rejected_photos_visibility', RejectedPhotosVisibility::HIDDEN_FROM_VISITORS->value);

		$response = $this->getJsonV3('Insights/public', ['period' => 'library']);

		$this->assertOk($response);
		$response->assertJsonPath('overview.total', 5);
	}

	public function testLoggedInUserReadsTheSameFigures(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Insights/public', ['period' => 'library']);

		$this->assertOk($response);
		$response->assertJsonPath('overview.total', 6);
		$response->assertJsonPath('overview.albums', 4);
	}

	public function testLoggedInUserChoosesAYear(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Insights/public', ['period' => 'year', 'year' => 2024]);

		$this->assertOk($response);
		$response->assertJsonPath('overview.total', 1);
		// q2 is in pub and priv: only pub is public.
		$response->assertJsonPath('overview.albums', 1);
	}

	public function testLoggedInUserChoosesARange(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJsonV3('Insights/public', ['period' => 'range', 'from' => '2025-01-01', 'to' => '2025-12-31']);

		$this->assertOk($response);
		// q1, q3, q13.
		$response->assertJsonPath('overview.total', 3);
		$response->assertJsonPath('overview.albums', 2);
	}

	public function testGuestCannotChooseThePeriod(): void
	{
		$this->assertUnprocessable($this->getJsonV3('Insights/public', ['period' => 'year', 'year' => 2025]));
		$this->assertUnprocessable($this->getJsonV3('Insights/public', ['period' => 'range', 'from' => '2025-01-01', 'to' => '2025-12-31']));
	}

	public function testSwitchOff(): void
	{
		Configs::set('insights_public', false);

		$this->assertUnauthorized($this->getJsonV3('Insights/public', ['period' => 'library']));
		$this->assertForbidden($this->actingAs($this->userMayUpload1)->getJsonV3('Insights/public', ['period' => 'library']));
	}

	public function testSupporterEditionRequired(): void
	{
		$this->requireSe(Status::FREE_EDITION);

		$this->assertSupporterRequired($this->getJsonV3('Insights/public', ['period' => 'library']));
	}

	public function testLoginRequiredKeepsGuestsOut(): void
	{
		Configs::set('login_required', true);

		$this->assertUnauthorized($this->getJsonV3('Insights/public', ['period' => 'library']));
		$this->assertOk($this->actingAs($this->userMayUpload1)->getJsonV3('Insights/public', ['period' => 'library']));
	}

	public function testOwnerScopesAreUnchanged(): void
	{
		$response = $this->actingAs($this->photographer)->getJsonV3('Insights', ['period' => 'library']);

		$this->assertOk($response);
		// Every photo of the photographer (q1 … q13) except the trashed one.
		$response->assertJsonPath('overview.total', 12);
		self::assertNotNull($response->json('storage'));
	}

	public function testInitReportsThePublicPage(): void
	{
		$this->getJson('Gallery::Init')->assertJsonPath('is_insights_public_enabled', true);

		Configs::set('login_required', true);
		$this->getJson('Gallery::Init')->assertJsonPath('is_insights_public_enabled', false);
		// Logged-in users keep the page while guests must log in.
		$this->actingAs($this->userMayUpload1)->getJson('Gallery::Init')->assertJsonPath('is_insights_public_enabled', true);

		Configs::set('insights_public', false);
		$this->actingAs($this->userMayUpload1)->getJson('Gallery::Init')->assertJsonPath('is_insights_public_enabled', false);
	}

	public function testInitWithoutSupporterEdition(): void
	{
		$this->requireSe(Status::FREE_EDITION);

		$this->getJson('Gallery::Init')->assertJsonPath('is_insights_public_enabled', false);
	}

	public function testPublicThumbnailsAreResolved(): void
	{
		$response = $this->getJsonV3('Insights/public', ['period' => 'library']);

		$this->assertOk($response);
		$response->assertJsonPath('time_span.first.photo_id', $this->q2->id);
		self::assertNotNull($response->json('time_span.first.thumb_url'));
	}

	public function testThumbnailOfAPhotoTheViewerCannotOpenIsDropped(): void
	{
		$time_span = new TimeSpanData(
			first: new CapturePointData($this->q4->id, '2025-03-03T10:00:00'),
			last: new CapturePointData($this->q1->id, '2025-01-01T10:00:00'),
			busiest_day: null,
			days_with_photos: 2,
			calendar_days: 2,
			undated: 0,
			longest_break: null,
			longest_daily_streak: null,
			longest_weekly_streak: null,
		);

		resolve(ResolveInsightsThumbs::class)->apply($time_span, visible_only: true);

		self::assertNull($time_span->first->thumb_url);
		self::assertNotNull($time_span->last->thumb_url);
	}

	public function testPublicScopeIsCachedAndFollowsPublication(): void
	{
		$test = $this;
		$this->app->instance(ComputeInsights::class, new class($test) extends ComputeInsights {
			public function __construct(
				private PublicInsightsTest $test,
			) {
				parent::__construct();
			}

			public function do(InsightsScope $scope, InsightsPeriod $period, ?array $known_years = null): InsightsResource
			{
				$this->test->computations++;

				return parent::do($scope, $period, $known_years);
			}
		});

		$this->getJsonV3('Insights/public', ['period' => 'library'])->assertJsonPath('overview.total', 6);
		$this->actingAs($this->userMayUpload1)->getJsonV3('Insights/public', ['period' => 'library'])->assertJsonPath('overview.total', 6);
		self::assertSame(1, $this->computations);

		AccessPermission::factory()->public()->visible()->for_album($this->priv)->create();
		$this->getJsonV3('Insights/public', ['period' => 'library'])->assertJsonPath('overview.total', 7);
		self::assertSame(2, $this->computations);
	}

	public function testRevisionFollowsPublicPermissions(): void
	{
		$revision = resolve(InsightsRevision::class);
		$before = $revision->of(InsightsScope::publicGallery());

		// A link-required permission on an empty album: no photo or album enters the public set.
		$empty = Album::factory()->as_root()->owned_by($this->photographer)->create();
		AccessPermission::factory()->public()->for_album($empty)->create();

		self::assertNotSame($before, $revision->of(InsightsScope::publicGallery()));
	}

	public function testHighlightInAPublicAlbumRefreshesTheFigures(): void
	{
		$this->getJsonV3('Insights/public', ['period' => 'library'])->assertJsonPath('overview.highlighted', 1);

		// Writes `photo_album` and `photos.is_highlighted`, never `updated_at`.
		resolve(SetHighlighted::class)->do(collect([$this->q2]), $this->pub, true);

		$this->getJsonV3('Insights/public', ['period' => 'library'])->assertJsonPath('overview.highlighted', 2);
	}

	public function testCullingVisibilityRefreshesTheFigures(): void
	{
		// q2 stays public through pub; its link to `$second` is highlighted and rejected.
		$second = $this->album(public: true);
		$this->q2->albums()->attach($second->id);
		DB::table(PA::PHOTO_ALBUM)->where(PA::PHOTO_ID, '=', $this->q2->id)->where(PA::ALBUM_ID, '=', $second->id)->update(['is_highlighted' => true, 'cull_status' => CullStatus::REJECTED->value]);
		// No other reject: hiding rejects removes no photo from the public set.
		DB::table(PA::PHOTO_ALBUM)->where(PA::ALBUM_ID, '<>', $second->id)->where('cull_status', '=', CullStatus::REJECTED->value)->update(['cull_status' => CullStatus::UNFLAGGED->value]);
		Configs::set('culling_enabled', true);
		Configs::set('rejected_photos_visibility', RejectedPhotosVisibility::HIDDEN_FROM_EVERYONE->value);
		Configs::set('culling_visibility', VisibilityLevel::ANONYMOUS->value);

		$this->getJsonV3('Insights/public', ['period' => 'library'])->assertJsonPath('overview.highlighted', 2);

		Configs::set('culling_visibility', VisibilityLevel::EDITOR->value);

		$response = $this->getJsonV3('Insights/public', ['period' => 'library']);
		$response->assertJsonPath('overview.total', 6);
		$response->assertJsonPath('overview.highlighted', 1);
	}

	public function testSmallPagesGiveTheSameAggregate(): void
	{
		$insights = (new ComputeInsights(2))->do(InsightsScope::publicGallery(), InsightsPeriod::library());

		self::assertSame(6, $insights->overview->total);
		self::assertSame(4, $insights->overview->albums);
		self::assertSame(1, $insights->overview->highlighted);
	}

	public function testPublicScopeIsCachedApartFromTheWholeInstance(): void
	{
		$cache = resolve(CachedInsights::class);

		self::assertSame(6, $cache->get(InsightsScope::publicGallery(), InsightsPeriod::library())->overview->total);
		self::assertGreaterThan(6, $cache->get(InsightsScope::wholeInstance(), InsightsPeriod::library())->overview->total);
	}

	private function album(bool $public, ?Album $parent = null, bool $link_required = false, bool $password = false, bool $nsfw = false): Album
	{
		$factory = Album::factory()->owned_by($this->photographer);
		$album = ($parent === null ? $factory->as_root() : $factory->children_of($parent))->create();
		if ($nsfw) {
			$album->is_nsfw = true;
			$album->save();
		}
		if ($public) {
			$permission = AccessPermission::factory()->public()->for_album($album);
			$permission = $link_required ? $permission : $permission->visible();
			($password ? $permission->locked() : $permission)->create();
		}

		return $album;
	}

	/**
	 * @param array<string,mixed> $attributes
	 */
	private function photo(Album $album, string $taken_at, array $attributes = []): Photo
	{
		return Photo::factory()->owned_by($this->photographer)->in($album)->create([
			'taken_at' => new Carbon($taken_at, 'UTC'),
			'latitude' => null,
			'longitude' => null,
			...$attributes,
		]);
	}
}
