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

namespace Tests\Feature_v2\Culling;

use App\Contracts\Models\AbstractAlbum;
use App\Events\AlbumListingCacheFlushRequested;
use App\Models\AccessPermission;
use App\Models\Album;
use App\Models\Configs;
use App\Models\User;
use App\Policies\AlbumPolicy;
use App\SmartAlbums\RecentAlbum;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

/**
 * Feature 129, FR-129-08, DO-129-08, UI-129-08, S-129-34, S-129-35: who sees
 * highlights is display only (Q-129-37 A), decided by `highlight_visibility`
 * (Q-129-36 A) through the album right `can_see_highlight`.
 */
class HighlightVisibilityTest extends BaseApiWithDataTest
{
	use RequirePro;

	protected function tearDown(): void
	{
		Configs::set('highlight_visibility', 'editor');
		$this->resetPro();
		parent::tearDown();
	}

	public function testConfigIsAProSettingDefaultingToEditor(): void
	{
		$row = DB::table('configs')->where('key', '=', 'highlight_visibility')->first();
		self::assertNotNull($row);
		self::assertSame('editor', $row->value);
		self::assertSame('anonymous|authenticated|editor', $row->type_range);
		self::assertSame(2, (int) $row->level);
	}

	public function testEditorLevel(): void
	{
		$highlighter = User::factory()->create();
		AccessPermission::factory()->for_user($highlighter)->for_album($this->album2)->visible()->create(['grants_highlight' => true]);

		$this->assertSees($this->userMayUpload1, $this->album1, true);
		$this->assertSees($this->userMayUpload2, $this->album1, true);
		$this->assertSees($this->admin, $this->album1, true);
		// The highlight right does not show the flags, but keeps the toggle.
		$this->assertSees($highlighter, $this->album2, false);
		$this->actingAs($highlighter)->getJsonWithData('Album::head', ['album_id' => $this->album2->id])
			->assertJsonPath('resource.rights.can_highlight', true);
		$this->assertSees($this->userNoUpload, $this->album4, false);
		$this->assertSees(null, $this->album4, false);
	}

	public function testAuthenticatedLevel(): void
	{
		Configs::set('highlight_visibility', 'authenticated');

		$this->assertSees($this->userNoUpload, $this->album4, true);
		$this->assertSees(null, $this->album4, false);
	}

	public function testAnonymousLevel(): void
	{
		Configs::set('highlight_visibility', 'anonymous');

		$this->assertSees(null, $this->album4, true);
	}

	public function testSmartAlbumUnderEditorFollowsTheEditRight(): void
	{
		foreach ([[$this->userMayUpload1, true], [$this->userNoUpload, false]] as [$user, $sees]) {
			$this->actingAs($user);
			self::assertSame($sees, Gate::check(AlbumPolicy::CAN_SEE_HIGHLIGHT, [AbstractAlbum::class, RecentAlbum::getInstance()]), (string) $user->id);
		}
	}

	public function testWithoutProTheSettingCannotBeChanged(): void
	{
		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => 'highlight_visibility', 'value' => 'anonymous']]]);
		$this->assertUnprocessable($response);
		self::assertSame('editor', DB::table('configs')->where('key', '=', 'highlight_visibility')->value('value'));
	}

	/**
	 * The album rights sit in the cached album listings.
	 */
	public function testAChangeFlushesTheAlbumListings(): void
	{
		$this->requirePro();
		Event::fake([AlbumListingCacheFlushRequested::class]);

		$response = $this->actingAs($this->admin)->postJson('Settings::setConfigs', ['configs' => [['key' => 'highlight_visibility', 'value' => 'authenticated']]]);
		$this->assertOk($response);

		Event::assertDispatched(AlbumListingCacheFlushRequested::class);
	}

	private function assertSees(?User $user, Album $album, bool $sees): void
	{
		if ($user === null) {
			Auth::logout();
		} else {
			$this->actingAs($user);
		}
		$response = $this->getJsonWithData('Album::head', ['album_id' => $album->id]);
		$this->assertOk($response);
		$response->assertJsonPath('resource.rights.can_see_highlight', $sees);
	}
}
