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

namespace Tests\Feature_v2;

use App\Actions\Album\SyncRecursiveNsfw;
use App\Enum\SizeVariantType;
use App\Models\Album;
use App\Models\Configs;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Exception;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class RssTest extends BaseApiWithDataTest
{
	public function testRSS0(): void
	{
		$config_manager = resolve(ConfigManager::class);
		// save initial value
		$init_config_value = $config_manager->getValue('rss_enable');

		try {
			// set to 0
			Configs::set('rss_enable', '0');

			// check redirection
			$response = $this->get('/feed');
			$this->assertStatus($response, 412);
		} catch (\Exception $e) {
			// handle exception
			$this->assertTrue(false, 'Exception occurred: ' . $e->getMessage());
		} finally {
			Configs::set('rss_enable', $init_config_value);
		}
	}

	public function testRSS1(): void
	{
		// save initial value
		$config_manager = resolve(ConfigManager::class);
		$init_config_value = $config_manager->getValue('rss_enable');

		try {
			// set to 1
			Configs::set('rss_enable', '1');

			// check redirection
			$response = $this->get('/feed');
			$this->assertOk($response);
		} catch (\Exception $e) {
			// handle exception
			$this->assertTrue(false, 'Exception occurred: ' . $e->getMessage());
		} finally {
			Configs::set('rss_enable', $init_config_value);
		}
	}

	/**
	 * The admin-configured `rss_title` / `rss_description` settings must drive the
	 * feed's channel title and description.
	 */
	public function testRSSFeedTitleAndDescription(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$init_enable = $config_manager->getValue('rss_enable');
		$init_title = $config_manager->getValue('rss_title');
		$init_description = $config_manager->getValue('rss_description');

		try {
			Configs::set('rss_enable', '1');
			Configs::set('rss_title', 'Custom Feed Title');
			Configs::set('rss_description', 'Custom feed description');

			$response = $this->get('/feed');
			$this->assertOk($response);
			$content = $response->getContent();

			// Assert the full channel-level CDATA markup from rss.blade.php, not
			// just the inner text (items carry <title>/<description> too).
			$this->assertStringContainsString('<title><![CDATA[Custom Feed Title]]></title>', $content);
			$this->assertStringContainsString('<description><![CDATA[Custom feed description]]></description>', $content);
		} catch (\Exception $e) {
			$this->assertTrue(false, 'Exception occurred: ' . $e->getMessage());
		} finally {
			Configs::set('rss_enable', $init_enable);
			Configs::set('rss_title', $init_title);
			Configs::set('rss_description', $init_description);
		}
	}

	/**
	 * A blank `rss_title` / `rss_description` must fall back to the static defaults
	 * in config/feed.php rather than emit an empty channel title/description.
	 */
	public function testRSSFeedTitleFallsBackToDefaultsWhenBlank(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$init_enable = $config_manager->getValue('rss_enable');
		$init_title = $config_manager->getValue('rss_title');
		$init_description = $config_manager->getValue('rss_description');

		// Capture the config/feed.php defaults BEFORE the request: the middleware
		// mutates the shared config repository in-process, so reading these after
		// the request would tautologically match whatever the request produced.
		$default_title = config('feed.feeds.main.title');
		$default_description = config('feed.feeds.main.description');

		try {
			Configs::set('rss_enable', '1');
			Configs::set('rss_title', '');
			Configs::set('rss_description', '');

			$response = $this->get('/feed');
			$this->assertOk($response);
			$content = $response->getContent();

			// A blank setting must fall back to the config/feed.php defaults.
			$this->assertStringContainsString('<title><![CDATA[' . $default_title . ']]></title>', $content);
			$this->assertStringContainsString('<description><![CDATA[' . $default_description . ']]></description>', $content);
		} catch (\Exception $e) {
			$this->assertTrue(false, 'Exception occurred: ' . $e->getMessage());
		} finally {
			Configs::set('rss_enable', $init_enable);
			Configs::set('rss_title', $init_title);
			Configs::set('rss_description', $init_description);
		}
	}

	/**
	 * A single photo (one row in `photos`) that belongs to two albums (two rows
	 * in `photo_album`) must appear exactly once in the RSS feed: as a single
	 * item that links to the newest of its albums (by `created_at`) and lists
	 * every one of its albums as a `<category>`.
	 */
	public function testRSSPhotoInMultipleAlbumsAppearsOnceWithAllCategories(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$init_config_value = $config_manager->getValue('rss_enable');

		try {
			Configs::set('rss_enable', '1');

			// One photo, two album memberships.
			$photo = Photo::factory()
				->owned_by($this->admin)
				->in($this->album1)
				->create();
			$photo->albums()->attach($this->album2->id);

			// The item links to whichever album is newest by created_at; compute
			// it here so the test is robust to the fixtures' creation order.
			$newest = $this->album1->created_at >= $this->album2->created_at ? $this->album1 : $this->album2;
			$older = $newest->id === $this->album1->id ? $this->album2 : $this->album1;

			$response = $this->actingAs($this->admin)->get('/feed');
			$this->assertOk($response);
			$content = $response->getContent();

			// The `<link>` carries the album the item points at (the `<guid>` is
			// now a photo-scoped identifier), so it marks both the single item
			// and which album that item links to.
			$link_newest = '<link>' . route('gallery', ['albumId' => $newest->id, 'photoId' => $photo->id]) . '</link>';
			$link_older = '<link>' . route('gallery', ['albumId' => $older->id, 'photoId' => $photo->id]) . '</link>';

			// Exactly one item, linking to the newest album only.
			$this->assertSame(1, substr_count($content, $link_newest), 'photo should appear once, linked to the newest album');
			$this->assertSame(0, substr_count($content, $link_older), 'photo must not produce a second item for the older album');

			// Both albums appear as categories on that one item (Blade escapes the text).
			$this->assertStringContainsString('<category>' . e($this->album1->title) . '</category>', $content, 'album1 should be a category');
			$this->assertStringContainsString('<category>' . e($this->album2->title) . '</category>', $content, 'album2 should be a category');
		} catch (\Exception $e) {
			$this->assertTrue(false, 'Exception occurred: ' . $e->getMessage());
		} finally {
			Configs::set('rss_enable', $init_config_value);
		}
	}

	/**
	 * Names and titles are user text, which may hold characters XML 1.0 forbids
	 * (most control characters): the feed leaves them out, as a reader would
	 * otherwise reject the whole document, every owner's items included.
	 */
	public function testRSSStaysValidXmlWhenUserTextHoldsControlCharacters(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$init_config_value = $config_manager->getValue('rss_enable');

		try {
			Configs::set('rss_enable', '1');

			$this->admin->display_name = "Ad\x0Bmin";
			$this->admin->save();
			$this->album1->title = "Trip\x03";
			$this->album1->save();
			Photo::factory()
				->owned_by($this->admin)
				->in($this->album1)
				->create(['title' => "Sun\x01set", 'description' => "Warm\x02 evening"]);

			$response = $this->actingAs($this->admin)->get('/feed');
			$this->assertOk($response);

			$previous = libxml_use_internal_errors(true);
			$feed = simplexml_load_string($response->getContent());
			libxml_use_internal_errors($previous);
			$this->assertNotFalse($feed, 'the feed must stay well-formed XML');

			$items = $feed->xpath('//item[title="Sunset"]');
			$this->assertCount(1, $items);
			$this->assertSame('Admin', (string) $items[0]->author);
			$this->assertSame('Trip', (string) $items[0]->category);
			$this->assertStringContainsString('Warm evening', (string) $items[0]->description);
		} finally {
			Configs::set('rss_enable', $init_config_value);
		}
	}

	/**
	 * A photo's `<guid>` identifies the photo itself, so it must stay constant
	 * even as the photo's album membership (and therefore its `<link>`) changes.
	 */
	public function testRSSPhotoGuidIsStableAcrossAlbumMembership(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$init_config_value = $config_manager->getValue('rss_enable');

		try {
			Configs::set('rss_enable', '1');

			$photo = Photo::factory()->owned_by($this->admin)->in($this->album1)->create();

			// GUID while the photo is in a single album. It identifies the photo,
			// not the album, so it must not embed the album id.
			$guid = $this->fetchPhotoGuid($photo->id);
			$this->assertStringNotContainsString($this->album1->id, $guid, 'GUID must not embed the album id');

			// Adding a second album must not change it.
			$photo->albums()->attach($this->album2->id);
			$this->assertSame($guid, $this->fetchPhotoGuid($photo->id), 'GUID must be stable when an album is added');

			// Nor must moving the photo to a different album entirely.
			$photo->albums()->detach($this->album1->id);
			$this->assertSame($guid, $this->fetchPhotoGuid($photo->id), 'GUID must be stable when album membership changes');
		} catch (\Exception $e) {
			$this->assertTrue(false, 'Exception occurred: ' . $e->getMessage());
		} finally {
			Configs::set('rss_enable', $init_config_value);
		}
	}

	/**
	 * A photo shared into an album the viewer cannot access must not leak that
	 * album: neither as the item's `<link>` nor as a `<category>`. The album's
	 * owner, however, must still see it.
	 */
	public function testRSSInaccessibleAlbumIsNotExposed(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$init_config_value = $config_manager->getValue('rss_enable');

		try {
			Configs::set('rss_enable', '1');

			// album4 is public (a guest may reach it); the private album is only
			// owned by userMayUpload1 and has no public permission. It is created
			// last, so it is the newest album — pre-fix it would have been chosen
			// as the item's link.
			$public_album = $this->album4;
			$private_album = Album::factory()->as_root()->owned_by($this->userMayUpload1)->create();

			$photo = Photo::factory()->owned_by($this->userMayUpload1)->in($public_album)->create();
			$photo->albums()->attach($private_album->id);

			$public_link = '<link>' . route('gallery', ['albumId' => $public_album->id, 'photoId' => $photo->id]) . '</link>';
			$private_link = '<link>' . route('gallery', ['albumId' => $private_album->id, 'photoId' => $photo->id]) . '</link>';
			$public_category = '<category>' . e($public_album->title) . '</category>';
			$private_category = '<category>' . e($private_album->title) . '</category>';

			// A guest reaches the photo only via the public album; the private
			// album must be completely absent.
			$guest_content = $this->get('/feed')->getContent();
			self::assertIsString($guest_content);
			$this->assertSame(1, substr_count($guest_content, $public_link), 'guest item links to the public album');
			$this->assertSame(0, substr_count($guest_content, $private_link), 'guest item must not link to the inaccessible album');
			$this->assertStringContainsString($public_category, $guest_content, 'public album is a category for the guest');
			$this->assertStringNotContainsString($private_category, $guest_content, 'inaccessible album must not be a category for the guest');

			// The owner of the private album sees both albums as categories.
			$owner_content = $this->actingAs($this->userMayUpload1)->get('/feed')->getContent();
			self::assertIsString($owner_content);
			$this->assertStringContainsString($public_category, $owner_content, 'owner still sees the public album');
			$this->assertStringContainsString($private_category, $owner_content, 'owner sees their own private album');
		} catch (\Exception $e) {
			$this->assertTrue(false, 'Exception occurred: ' . $e->getMessage());
		} finally {
			Configs::set('rss_enable', $init_config_value);
		}
	}

	/**
	 * A photo shared into a sensitive (NSFW) album must not expose that album as
	 * a `<link>` or `<category>` when `hide_nsfw_in_rss` is enabled, while a
	 * non-sensitive album it also belongs to still surfaces. Disabling the
	 * setting exposes the sensitive album again.
	 */
	public function testRSSNsfwAlbumHiddenWhenConfigured(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$init_rss = $config_manager->getValue('rss_enable');
		$init_nsfw = $config_manager->getValue('hide_nsfw_in_rss');

		try {
			Configs::set('rss_enable', '1');

			// A normal album keeps the photo visible in the feed; the sensitive
			// album is the one whose exposure we are testing.
			$normal_album = Album::factory()->as_root()->owned_by($this->admin)->create();
			$nsfw_album = Album::factory()->as_root()->owned_by($this->admin)->create();
			DB::table('base_albums')->where('id', $nsfw_album->id)->update(['is_nsfw' => true]);
			new SyncRecursiveNsfw()->do();

			$photo = Photo::factory()->owned_by($this->admin)->in($normal_album)->create();
			$photo->albums()->attach($nsfw_album->id);

			$normal_category = '<category>' . e($normal_album->title) . '</category>';
			$nsfw_category = '<category>' . e($nsfw_album->title) . '</category>';
			$nsfw_link = '<link>' . route('gallery', ['albumId' => $nsfw_album->id, 'photoId' => $photo->id]) . '</link>';

			// With hiding enabled (the safe default), the sensitive album is gone
			// but the photo is still present via the normal album.
			Configs::set('hide_nsfw_in_rss', '1');
			$hidden_content = $this->actingAs($this->admin)->get('/feed')->getContent();
			self::assertIsString($hidden_content);
			$this->assertStringContainsString($normal_category, $hidden_content, 'non-sensitive album is a category');
			$this->assertStringNotContainsString($nsfw_category, $hidden_content, 'sensitive album must not be a category');
			$this->assertSame(0, substr_count($hidden_content, $nsfw_link), 'item must not link to the sensitive album');

			// With hiding disabled, the sensitive album is exposed again.
			Configs::set('hide_nsfw_in_rss', '0');
			$shown_content = $this->actingAs($this->admin)->get('/feed')->getContent();
			self::assertIsString($shown_content);
			$this->assertStringContainsString($nsfw_category, $shown_content, 'sensitive album is a category when hiding is disabled');
		} catch (\Exception $e) {
			$this->assertTrue(false, 'Exception occurred: ' . $e->getMessage());
		} finally {
			Configs::set('rss_enable', $init_rss);
			Configs::set('hide_nsfw_in_rss', $init_nsfw);
		}
	}

	/**
	 * GHSA-m9h3-925m-vvpp (FR-070-10): a public album whose share withholds
	 * full-resolution access must not leak the original file through the feed.
	 * The item carries the best authorized derivative (medium2x) instead, both
	 * as the `<enclosure>` and as the `<img>` in the description. On v8 its
	 * path is encrypted, so the original cannot be derived from it either
	 * (Feature 121, FR-121-08 C7).
	 */
	public function testRSSDeniesOriginalWhenTheAlbumGrantIsOff(): void
	{
		$content = $this->fetchFeedAsGuestWithAlbumGrant(false);

		$this->assertStringNotContainsString($this->shortPathOf($this->subPhoto4, SizeVariantType::ORIGINAL), $content, 'feed must not expose the original');
		$medium2x = $this->shortPathOf($this->subPhoto4, SizeVariantType::MEDIUM2X);
		$this->assertStringNotContainsString($medium2x, $content, 'feed must not show the derivative path');
		$item = $this->itemOf($content, $this->subPhoto4);
		$enclosure = $this->enclosureUrlOf($item);
		$this->assertSame($medium2x, $this->decryptedPathOf($enclosure), 'the enclosure is medium2x');
		$this->assertSame(2, substr_count($item, $enclosure), 'enclosure and <img> must both carry it');
		$this->assertStringContainsString('length="' . $this->subPhoto4->size_variants->getSizeVariant(SizeVariantType::MEDIUM2X)->filesize . '"', $content, 'enclosure length must be the derivative\'s');
	}

	public function testRSSExposesOriginalWhenTheAlbumGrantIsOn(): void
	{
		$content = $this->fetchFeedAsGuestWithAlbumGrant(true);

		$this->assertSame(2, substr_count($content, $this->shortPathOf($this->subPhoto4, SizeVariantType::ORIGINAL)), 'enclosure and <img> must both carry the original');
	}

	/**
	 * Mirrors the album API: with no medium derivative to fall back to, the
	 * original is what `Album::photos` exposes too, so the feed does the same.
	 */
	public function testRSSFallsBackToOriginalWithoutMediumDerivative(): void
	{
		$this->subPhoto4->size_variants->getSizeVariant(SizeVariantType::MEDIUM2X)->delete();
		$this->subPhoto4->size_variants->getSizeVariant(SizeVariantType::MEDIUM)->delete();

		$content = $this->fetchFeedAsGuestWithAlbumGrant(false);

		$this->assertSame(2, substr_count($content, $this->shortPathOf($this->subPhoto4, SizeVariantType::ORIGINAL)));
	}

	/**
	 * Falls back to medium when medium2x does not exist.
	 */
	public function testRSSUsesMediumWhenMedium2xIsMissing(): void
	{
		$this->subPhoto4->size_variants->getSizeVariant(SizeVariantType::MEDIUM2X)->delete();

		$content = $this->fetchFeedAsGuestWithAlbumGrant(false);

		$this->assertStringNotContainsString($this->shortPathOf($this->subPhoto4, SizeVariantType::ORIGINAL), $content);
		$medium = $this->shortPathOf($this->subPhoto4, SizeVariantType::MEDIUM);
		$this->assertStringNotContainsString($medium, $content, 'feed must not show the derivative path');
		$this->assertSame($medium, $this->decryptedPathOf($this->enclosureUrlOf($this->itemOf($content, $this->subPhoto4))));
	}

	/**
	 * The owner is never downgraded, whatever the album grant says.
	 */
	public function testRSSOwnerKeepsOriginalWhenTheAlbumGrantIsOff(): void
	{
		$config_manager = resolve(ConfigManager::class);
		$init_config_value = $config_manager->getValue('rss_enable');

		try {
			Configs::set('rss_enable', '1');
			$this->perm44->grants_full_photo_access = false;
			$this->perm44->save();

			$content = $this->actingAs($this->userLocked)->get('/feed')->getContent();
			self::assertIsString($content);
			$this->assertSame(2, substr_count($content, $this->shortPathOf($this->subPhoto4, SizeVariantType::ORIGINAL)));
		} finally {
			Configs::set('rss_enable', $init_config_value);
		}
	}

	/**
	 * Fetches the feed as a guest after setting `subAlbum4`'s public
	 * full-photo grant. `subPhoto4` lives in that public album, owned by
	 * `userLocked`, so a guest reaches it without owning it.
	 */
	private function fetchFeedAsGuestWithAlbumGrant(bool $granted): string
	{
		$config_manager = resolve(ConfigManager::class);
		$init_config_value = $config_manager->getValue('rss_enable');

		try {
			Configs::set('rss_enable', '1');
			$this->perm44->grants_full_photo_access = $granted;
			$this->perm44->save();

			$response = $this->get('/feed');
			$this->assertOk($response);
			$content = $response->getContent();
			self::assertIsString($content);
			// Guard against vacuous passes: the photo must be in the feed at all.
			$this->assertStringContainsString(route('gallery', ['albumId' => $this->subAlbum4->id, 'photoId' => $this->subPhoto4->id]), $content, 'subPhoto4 must be in the feed');

			return $content;
		} finally {
			Configs::set('rss_enable', $init_config_value);
		}
	}

	/**
	 * The `<item>` of `$photo` in `subAlbum4`.
	 */
	private function itemOf(string $content, Photo $photo): string
	{
		$link = route('gallery', ['albumId' => $this->subAlbum4->id, 'photoId' => $photo->id]);
		foreach (explode('<item>', $content) as $chunk) {
			if (str_contains($chunk, $link)) {
				return explode('</item>', $chunk)[0];
			}
		}
		self::fail('no item for the photo');
	}

	private function enclosureUrlOf(string $item): string
	{
		$matches = [];
		self::assertSame(1, preg_match('#<enclosure[^>]*\burl="([^"]+)"#', $item, $matches), 'the item has an enclosure');

		return html_entity_decode($matches[1]);
	}

	/**
	 * The path carried by an `/image/<encrypted>` URL.
	 */
	private function decryptedPathOf(string $url): string
	{
		self::assertStringContainsString('/image/', $url);

		return Crypt::decryptString(rawurldecode(explode('?', substr($url, strpos($url, '/image/') + strlen('/image/')))[0]));
	}

	private function shortPathOf(Photo $photo, SizeVariantType $type): string
	{
		$size_variant = SizeVariant::query()->where('photo_id', '=', $photo->id)->where('type', '=', $type)->firstOrFail();

		return $size_variant->short_path;
	}

	/**
	 * Fetches the RSS feed as admin and returns the `<guid>` text of the single
	 * feed item belonging to the given photo.
	 */
	private function fetchPhotoGuid(string $photo_id): string
	{
		$content = $this->actingAs($this->admin)->get('/feed')->getContent();
		self::assertIsString($content);

		$count = preg_match_all('#<guid[^>]*>([^<]*' . preg_quote($photo_id, '#') . '[^<]*)</guid>#', $content, $matches);
		self::assertSame(1, $count, 'feed should contain exactly one guid for the photo');

		return $matches[1][0];
	}
}