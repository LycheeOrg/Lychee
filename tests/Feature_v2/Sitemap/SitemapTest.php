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

namespace Tests\Feature_v2\Sitemap;

use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Models\Configs;
use App\Repositories\ConfigManager;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Mockery\MockInterface;
use function Safe\simplexml_load_string;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Features 117 and 141: `GET /sitemap.xml`.
 */
class SitemapTest extends BaseApiWithDataTest
{
	private const IMAGES_ON = ['sitemap_enable' => '1', 'sitemap_photos' => '1', 'sitemap_images' => '1'];

	/**
	 * CFG-117-01 … 03: defaults, categories and dependencies of the settings.
	 */
	public function testConfigRows(): void
	{
		$rows = DB::table('configs')
			->whereIn('key', ['sitemap_enable', 'sitemap_root_only', 'hide_nsfw_in_sitemap'])
			->get(['key', 'value', 'cat', 'type_range', 'required_keys', 'level'])
			->keyBy('key');

		self::assertCount(3, $rows);

		self::assertSame('0', $rows['sitemap_enable']->value);
		self::assertSame('config', $rows['sitemap_enable']->cat);
		self::assertNull($rows['sitemap_enable']->required_keys);

		self::assertSame('0', $rows['sitemap_root_only']->value);
		self::assertSame('config', $rows['sitemap_root_only']->cat);
		self::assertSame('sitemap_enable', $rows['sitemap_root_only']->required_keys);

		self::assertSame('1', $rows['hide_nsfw_in_sitemap']->value);
		self::assertSame('Mod NSFW', $rows['hide_nsfw_in_sitemap']->cat);
		self::assertSame('sitemap_enable', $rows['hide_nsfw_in_sitemap']->required_keys);

		foreach ($rows as $row) {
			self::assertSame('0|1', $row->type_range);
			self::assertSame(0, (int) $row->level);
		}
	}

	/**
	 * S-117-01: off by default, the route answers 404.
	 */
	public function testDisabledAnswers404(): void
	{
		$this->assertNotFound($this->get('/sitemap.xml'));
	}

	/**
	 * S-117-02, S-117-03, S-117-10, S-117-17: root first, public albums, no
	 * private album, no photo; XML and cache headers, no cookie.
	 */
	public function testEnabled(): void
	{
		$this->withConfigs(['sitemap_enable' => '1'], function (): void {
			$response = $this->get('/sitemap.xml');

			$this->assertOk($response);
			$response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
			$cache_control = strval($response->headers->get('Cache-Control'));
			self::assertStringContainsString('public', $cache_control);
			self::assertStringContainsString('max-age=3600', $cache_control);
			self::assertStringNotContainsString('private', $cache_control);
			self::assertFalse($response->headers->has('Set-Cookie'), 'the sitemap must not start a session');

			$locs = $this->locs($response);
			self::assertSame([
				route('gallery'),
				route('gallery', ['albumId' => $this->album4->id]),
				route('gallery', ['albumId' => $this->subAlbum4->id]),
			], $locs);

			$body = strval($response->getContent());
			self::assertStringNotContainsString($this->album1->id, $body);
			self::assertStringNotContainsString($this->photo4->id, $body);
			self::assertStringNotContainsString($this->subPhoto4->id, $body);
		});
	}

	/**
	 * S-117-17: crawlers that ask for XML get it.
	 */
	public function testAcceptsXmlRequests(): void
	{
		$this->withConfigs(['sitemap_enable' => '1'], function (): void {
			$this->assertOk($this->withHeaders(['Accept' => 'application/xml'])->get('/sitemap.xml'));
		});
	}

	/**
	 * S-117-07: an album with a slug is addressed by its slug.
	 */
	public function testSlugUrl(): void
	{
		$this->album4->slug = 'public-album';
		$this->album4->save();

		$this->withConfigs(['sitemap_enable' => '1'], function (): void {
			self::assertContains(route('gallery', ['albumId' => 'public-album']), $this->locs($this->get('/sitemap.xml')));
		});
	}

	/**
	 * S-117-08: an admin gets the guest document.
	 */
	public function testAdminGetsTheGuestDocument(): void
	{
		$this->withConfigs(['sitemap_enable' => '1'], function (): void {
			$guest = strval($this->get('/sitemap.xml')->getContent());
			$admin = strval($this->actingAs($this->admin)->get('/sitemap.xml')->getContent());

			self::assertSame($guest, $admin);
		});
	}

	/**
	 * S-117-09 end to end: root only drops nested albums.
	 */
	public function testRootOnly(): void
	{
		$this->withConfigs(['sitemap_enable' => '1', 'sitemap_root_only' => '1'], function (): void {
			self::assertSame([
				route('gallery'),
				route('gallery', ['albumId' => $this->album4->id]),
			], $this->locs($this->get('/sitemap.xml')));
		});
	}

	/**
	 * S-117-11.
	 */
	public function testLoginRequiredAnswers404(): void
	{
		$this->withConfigs(['sitemap_enable' => '1', 'login_required' => '1'], function (): void {
			$this->assertNotFound($this->get('/sitemap.xml'));
		});
	}

	/**
	 * S-117-12.
	 */
	public function testLoginRequiredAtRootOnlyAnswers404(): void
	{
		$this->withConfigs(['sitemap_enable' => '1', 'login_required' => '1', 'login_required_root_only' => '1'], function (): void {
			$this->assertNotFound($this->get('/sitemap.xml'));
		});
	}

	/**
	 * S-117-13.
	 */
	public function testGalleryPasswordAnswers404(): void
	{
		$this->withConfigs(['sitemap_enable' => '1', 'gallery_password' => Hash::make('open sesame')], function (): void {
			$this->assertNotFound($this->get('/sitemap.xml'));
		});
	}

	/**
	 * @return list<string> the `<loc>` values in document order
	 */
	private function locs(TestResponse $response): array
	{
		$locs = [];
		foreach (simplexml_load_string(strval($response->getContent()))->url as $url) {
			$locs[] = strval($url->loc);
		}

		return $locs;
	}

	/**
	 * CFG-141-01, CFG-141-02.
	 */
	public function testPhotoConfigRows(): void
	{
		$rows = DB::table('configs')->whereIn('key', ['sitemap_photos', 'sitemap_images'])->get()->keyBy('key');

		self::assertCount(2, $rows);
		self::assertSame('sitemap_enable', $rows['sitemap_photos']->required_keys);
		self::assertSame('sitemap_enable,sitemap_photos', $rows['sitemap_images']->required_keys);
		foreach ($rows as $row) {
			self::assertSame('0', $row->value);
			self::assertSame('config', $row->cat);
			self::assertSame('0|1', $row->type_range);
			self::assertSame(0, (int) $row->level);
		}
	}

	/**
	 * S-141-01, S-141-17: images alone change nothing.
	 */
	public function testImagesWithoutPhotosChangeNothing(): void
	{
		$this->grantFullAccess();
		$before = '';
		$this->withConfigs(['sitemap_enable' => '1'], function () use (&$before): void {
			$before = strval($this->get('/sitemap.xml')->getContent());
		});
		$this->withConfigs(['sitemap_enable' => '1', 'sitemap_images' => '1'], function () use ($before): void {
			self::assertSame($before, strval($this->get('/sitemap.xml')->getContent()));
		});
		self::assertStringNotContainsString('image', $before);
	}

	/**
	 * S-141-02, S-141-09, FR-141-09: photo pages follow the albums.
	 */
	public function testPhotos(): void
	{
		$this->album4->slug = 'public-album';
		$this->album4->save();
		DB::table('photos')->where('id', '=', $this->photo4->id)->update(['updated_at' => '2026-01-02 03:04:05']);

		$this->withConfigs(['sitemap_enable' => '1', 'sitemap_photos' => '1'], function (): void {
			$response = $this->get('/sitemap.xml');

			self::assertSame([
				route('gallery'),
				route('gallery', ['albumId' => 'public-album']),
				route('gallery', ['albumId' => $this->subAlbum4->id]),
				route('gallery', ['albumId' => 'public-album', 'photoId' => $this->photo4->id]),
				route('gallery', ['albumId' => $this->subAlbum4->id, 'photoId' => $this->subPhoto4->id]),
			], $this->locs($response));
			$body = strval($response->getContent());
			self::assertStringContainsString($this->photo4->id . '</loc><lastmod>2026-01-02T03:04:05+00:00</lastmod>', $body);
			self::assertStringNotContainsString('image', $body);
			self::assertFalse($response->headers->has('Set-Cookie'));
		});
	}

	/**
	 * S-141-10, S-141-11, S-141-16: images only with full photo access, the
	 * same document for an admin.
	 */
	public function testImages(): void
	{
		$this->grantFullAccess();

		$this->withConfigs(self::IMAGES_ON, function (): void {
			$response = $this->get('/sitemap.xml');
			$body = strval($response->getContent());

			self::assertSame([Storage::disk('images')->url($this->mediumPath())], $this->images($response));
			self::assertStringStartsWith('http', $this->images($response)[0]);
			$hidden = DB::table('size_variants')->where('photo_id', '=', $this->subPhoto4->id)->value('short_path');
			self::assertStringNotContainsString(basename(strval($hidden)), $body);
			self::assertSame($body, strval($this->actingAs($this->admin)->get('/sitemap.xml')->getContent()));
		});
	}

	/**
	 * S-141-15, S-141-16: guests get the watermarked file, and so does an admin here.
	 */
	public function testWatermarkedImage(): void
	{
		$this->grantFullAccess();
		DB::table('size_variants')->where('photo_id', '=', $this->photo4->id)->where('type', '=', SizeVariantType::MEDIUM->value)
			->update(['short_path_watermarked' => 'medium/watermarked.jpg']);

		$this->withConfigs([...self::IMAGES_ON, 'watermark_enabled' => '1', 'watermark_public' => '1'], function (): void {
			$expected = [Storage::disk('images')->url('medium/watermarked.jpg')];
			self::assertSame($expected, $this->images($this->get('/sitemap.xml')));
			self::assertSame($expected, $this->images($this->actingAs($this->admin)->get('/sitemap.xml')));
		});
	}

	/**
	 * S-141-13, S-141-19: secure or temporary links remove the images at
	 * once, even from cached rows, and leave the photo pages.
	 */
	public function testNoImagesWithSecureOrTemporaryLinks(): void
	{
		config(['features.enable-caching' => true]);
		$this->grantFullAccess();
		$this->withConfigs(self::IMAGES_ON, fn () => self::assertCount(1, $this->images($this->get('/sitemap.xml'))));

		foreach (['secure_image_link_enabled', 'temporary_image_link_enabled'] as $key) {
			$this->withConfigs([...self::IMAGES_ON, $key => '1'], function (): void {
				$response = $this->get('/sitemap.xml');
				self::assertCount(5, $this->locs($response));
				self::assertStringNotContainsString('image', strval($response->getContent()));
			});
		}
	}

	/**
	 * S-141-14: bucket URL on a public bucket, nothing on a private one.
	 */
	public function testS3Images(): void
	{
		$this->grantFullAccess();
		DB::table('size_variants')->where('photo_id', '=', $this->photo4->id)->update(['storage_disk' => StorageDiskType::S3->value]);
		$s3_disk = \Mockery::mock(FilesystemAdapter::class, function (MockInterface $mock): void {
			$mock->shouldReceive('getAdapter')->andReturn(\Mockery::mock(AwsS3V3Adapter::class));
			$mock->shouldReceive('url')->with($this->mediumPath())->andReturn('https://bucket.example.com/medium.jpg');
			$mock->shouldNotReceive('temporaryUrl');
		});
		$real_manager = Storage::getFacadeRoot();
		Storage::partialMock();
		Storage::shouldReceive('disk')->andReturnUsing(
			fn (?string $name = null) => $name === StorageDiskType::S3->value ? $s3_disk : $real_manager->disk($name)
		);

		$this->withConfigs(self::IMAGES_ON, function (): void {
			config(['filesystems.disks.s3.visibility' => 'public']);
			self::assertSame(['https://bucket.example.com/medium.jpg'], $this->images($this->get('/sitemap.xml')));

			config(['filesystems.disks.s3.visibility' => 'private']);
			$response = $this->get('/sitemap.xml');
			self::assertSame([], $this->images($response));
			self::assertCount(5, $this->locs($response));
		});
	}

	/**
	 * FR-141-06: `<image:loc>` is absolute even with a relative uploads URL.
	 */
	public function testRelativeUploadsUrlBecomesAbsolute(): void
	{
		$this->grantFullAccess();
		config(['filesystems.disks.images.url' => 'uploads/']);
		Storage::forgetDisk('images');

		$this->withConfigs(self::IMAGES_ON, function (): void {
			self::assertSame([url('uploads/' . $this->mediumPath())], $this->images($this->get('/sitemap.xml')));
		});
		Storage::forgetDisk('images');
	}

	/**
	 * Guests get full photo access to `album4`, not to `subAlbum4`.
	 */
	private function grantFullAccess(): void
	{
		DB::table('access_permissions')->where('base_album_id', '=', $this->album4->id)
			->whereNull('user_id')->whereNull('user_group_id')
			->update(['grants_full_photo_access' => true]);
	}

	private function mediumPath(): string
	{
		return strval(DB::table('size_variants')->where('photo_id', '=', $this->photo4->id)->where('type', '=', SizeVariantType::MEDIUM->value)->value('short_path'));
	}

	/**
	 * @return list<string>
	 */
	private function images(TestResponse $response): array
	{
		$doc = simplexml_load_string(strval($response->getContent()));
		$doc->registerXPathNamespace('image', 'http://www.google.com/schemas/sitemap-image/1.1');

		return array_map(strval(...), $doc->xpath('//image:image/image:loc'));
	}

	/**
	 * Runs $run with the given settings, then puts the previous values back.
	 *
	 * @param array<string,string> $values
	 */
	private function withConfigs(array $values, \Closure $run): void
	{
		$initial = [];
		foreach (array_keys($values) as $key) {
			$initial[$key] = strval(Configs::query()->where('key', '=', $key)->value('value'));
		}

		try {
			foreach ($values as $key => $value) {
				Configs::set($key, $value);
			}
			$run();
		} finally {
			foreach ($initial as $key => $value) {
				Configs::query()->where('key', '=', $key)->update(['value' => $value]);
			}
			resolve(ConfigManager::class)->invalidateCache();
		}
	}
}
