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

namespace Tests\Unit\Metadata\C2pa;

use App\Metadata\C2pa\TrustStore;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\unlink;
use Tests\AbstractTestCase;

/**
 * Feature 138, FR-138-06, D9, D14: which trust files the validator gets.
 */
class TrustStoreTest extends AbstractTestCase
{
	private string $refreshed;

	protected function setUp(): void
	{
		parent::setUp();
		$this->refreshed = sys_get_temp_dir() . '/lychee-c2pa-anchors-' . bin2hex(random_bytes(6)) . '.pem';
		config(['c2pa.refreshed_anchors_path' => $this->refreshed]);
	}

	protected function tearDown(): void
	{
		if (is_file($this->refreshed)) {
			unlink($this->refreshed);
		}
		parent::tearDown();
	}

	public function testShippedFilesExist(): void
	{
		$trust = new TrustStore();

		self::assertSame(resource_path('c2pa/settings.toml'), $trust->settingsPath());
		foreach ([$trust->settingsPath(), $trust->officialAnchorsPath(), $trust->legacyAnchorsPath(), $trust->legacyAllowedListPath(), $trust->legacyConfigPath()] as $path) {
			self::assertFileExists($path);
			self::assertStringStartsWith('/', $path);
		}
	}

	public function testSettingsTurnNetworkAccessOff(): void
	{
		// NFR-138-02: nothing in an uploaded file may make the server open a connection.
		$settings = file_get_contents(new TrustStore()->settingsPath());

		self::assertMatchesRegularExpression('/^remote_manifest_fetch\s*=\s*false$/m', $settings);
		self::assertMatchesRegularExpression('/^ocsp_fetch\s*=\s*false$/m', $settings);
	}

	public function testSettingsFileSitsAwayFromFilesTheToolLoadsByItself(): void
	{
		// c2patool loads `c2pa-trust-list*.pem` lying next to its settings file.
		self::assertSame([], glob(dirname(new TrustStore()->settingsPath()) . '/c2pa-trust*'));
	}

	public function testShippedSnapshotIsUsedWithoutARefreshedFile(): void
	{
		$trust = new TrustStore();

		self::assertSame(resource_path('c2pa/trust/official-anchors.pem'), $trust->officialAnchorsPath());
		self::assertSame(substr(hash_file('sha256', resource_path('c2pa/trust/official-anchors.pem')), 0, 16), $trust->revision());
	}

	public function testRefreshedFileWinsAndChangesTheRevision(): void
	{
		$trust = new TrustStore();
		$shipped_revision = $trust->revision();
		file_put_contents($this->refreshed, "-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----\n");

		self::assertSame($this->refreshed, $trust->officialAnchorsPath());
		self::assertNotSame($shipped_revision, $trust->revision());
		self::assertSame(16, strlen($trust->revision()));
	}

	public function testEmptyRefreshedFileIsIgnored(): void
	{
		file_put_contents($this->refreshed, '');

		self::assertSame(resource_path('c2pa/trust/official-anchors.pem'), new TrustStore()->officialAnchorsPath());
	}
}
