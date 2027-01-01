<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v3\ColorScheme;

use App\Models\Configs;
use App\Repositories\ConfigManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature_v3\Base\BaseApiWithDataTest;

/**
 * Feature 145 (FR-145-03, S-145-16): the page carries the admin default
 * and the script that applies the browser choice before the first paint.
 */
class ColorSchemePageTest extends BaseApiWithDataTest
{
	protected function tearDown(): void
	{
		resolve(ConfigManager::class)->invalidateCache();
		parent::tearDown();
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function schemeProvider(): array
	{
		return [
			'dark' => ['dark', 'antialiased dark'],
			'light' => ['light', 'antialiased'],
			'system' => ['system', 'antialiased'],
		];
	}

	#[DataProvider('schemeProvider')]
	public function testBodyCarriesTheAdminDefault(string $scheme, string $class): void
	{
		Configs::set('color_scheme', $scheme);

		$response = $this->get('/gallery');

		$this->assertOk($response);
		$response->assertSee('<body class="' . $class . '" data-color-scheme="' . $scheme . '">', false);
		$response->assertSee('localStorage.getItem("lychee-dark-mode-override")', false);
	}

	/**
	 * NFR-145-01: a script after a stylesheet waits for it, and the browser can
	 * paint the server class in between; the script must come first.
	 */
	public function testScriptPrecedesEveryStylesheet(): void
	{
		$content = $this->get('/gallery')->getContent();

		$script = strpos($content, 'lychee-dark-mode-override');
		$this->assertNotFalse($script);
		$this->assertLessThan(strpos($content, 'rel="stylesheet"'), $script);
	}
}
