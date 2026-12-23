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

namespace Tests\Unit\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

/**
 * The addresses of `config/c2pa.php` have a default and follow the
 * environment, so that a network that cannot reach GitHub names its own
 * mirror (Feature 138, FR-138-07, FR-138-17).
 */
class C2paConfigEnvTest extends AbstractTestCase
{
	private const DEFAULTS = [
		'C2PATOOL_RELEASES_URL' => ['c2patool_releases_url', 'https://github.com/contentauth/c2pa-rs/releases'],
		'C2PA_TRUST_LIST_URL' => ['trust_list_url', 'https://raw.githubusercontent.com/c2pa-org/conformance-public/main/trust-list/C2PA-TRUST-LIST.pem'],
		'C2PA_TSA_TRUST_LIST_URL' => ['tsa_trust_list_url', 'https://raw.githubusercontent.com/c2pa-org/conformance-public/main/trust-list/C2PA-TSA-TRUST-LIST.pem'],
	];

	/** @var array<string,array{server:mixed,env:mixed,putenv:string|false}> */
	private array $saved = [];

	protected function setUp(): void
	{
		parent::setUp();
		foreach (array_keys(self::DEFAULTS) as $name) {
			$this->saved[$name] = ['server' => $_SERVER[$name] ?? null, 'env' => $_ENV[$name] ?? null, 'putenv' => getenv($name)];
		}
	}

	protected function tearDown(): void
	{
		foreach ($this->saved as $name => $value) {
			$this->setVariable($name, $value['putenv'] === false ? null : $value['putenv']);
			if ($value['server'] !== null) {
				$_SERVER[$name] = $value['server'];
			}
			if ($value['env'] !== null) {
				$_ENV[$name] = $value['env'];
			}
		}
		parent::tearDown();
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function variableProvider(): array
	{
		return array_map(fn (string $name): array => [$name], array_combine(array_keys(self::DEFAULTS), array_keys(self::DEFAULTS)));
	}

	#[DataProvider('variableProvider')]
	public function testAddressHasADefault(string $variable): void
	{
		[$key, $default] = self::DEFAULTS[$variable];
		$this->setVariable($variable, null);

		$config = require base_path('config/c2pa.php');

		self::assertSame($default, $config[$key]);
	}

	#[DataProvider('variableProvider')]
	public function testAddressFollowsTheEnvironment(string $variable): void
	{
		[$key] = self::DEFAULTS[$variable];
		$this->setVariable($variable, 'https://mirror.example.test/' . strtolower($variable));

		$config = require base_path('config/c2pa.php');

		self::assertSame('https://mirror.example.test/' . strtolower($variable), $config[$key]);
	}

	private function setVariable(string $name, ?string $value): void
	{
		if ($value === null) {
			unset($_SERVER[$name], $_ENV[$name]);
			putenv($name);

			return;
		}

		$_SERVER[$name] = $value;
		$_ENV[$name] = $value;
		putenv($name . '=' . $value);
	}
}
