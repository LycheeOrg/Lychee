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

namespace Tests\ImageProcessing\C2pa;

use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Metadata\C2pa\C2paReport;
use App\Metadata\C2pa\C2patool;
use App\Metadata\C2pa\C2paValidator;
use App\Metadata\C2pa\TrustStore;
use function Safe\copy;
use function Safe\file_put_contents;
use function Safe\unlink;
use Tests\AbstractTestCase;
use Tests\Traits\RequiresC2patool;

/**
 * Feature 138, S-138-01 … 06, S-138-09: the real `c2patool` on the fixtures
 * of `tests/Samples/c2pa` (FX-138-01 … 04), with Lychee's settings and trust
 * files. Skipped where the tool is not installed.
 *
 * The fixtures are signed with the development certificate of the tool,
 * which is on no real list: the test anchors stand in for a trust list.
 */
class C2patoolRealBinaryTest extends AbstractTestCase
{
	use RequiresC2patool;

	/** @var list<string> */
	private array $temporary_files = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpRequiresC2patool();
		$this->assertHasC2patoolOrSkip();
		// No refreshed list: the shipped snapshot is used.
		config(['c2pa.refreshed_anchors_path' => sys_get_temp_dir() . '/lychee-no-refreshed-anchors.pem']);
	}

	protected function tearDown(): void
	{
		foreach ($this->temporary_files as $path) {
			unlink($path);
		}
		$this->tearDownRequiresC2patool();
		parent::tearDown();
	}

	public function testToolTellsItsVersion(): void
	{
		self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', (string) resolve(C2patool::class)->version());
	}

	public function testFileWithoutManifest(): void
	{
		$verdict = $this->validate(base_path('tests/Samples/xmp-rejected.jpg'));

		self::assertSame(C2paState::NONE, $verdict->state);
		self::assertNull($verdict->report);
	}

	public function testIntactManifestOfAnUnknownSigner(): void
	{
		// Checked against the real official and interim lists: the development certificate is on neither.
		$verdict = $this->validate(self::fixture('signed.jpg'));

		self::assertSame(C2paState::VALID, $verdict->state);
		self::assertNull($verdict->trust_list);
		$report = C2paReport::fromArray($verdict->report);
		self::assertSame('C2PA Signer', $report->signer);
		self::assertSame('Lychee test fixture 1.0', $report->generator);
		self::assertSame('digitalCapture', $report->source_type);
		self::assertSame(['c2pa.created', 'c2pa.cropped'], $report->actions);
		self::assertSame(['signingCredential.untrusted'], $report->failure_codes);
		self::assertSame(new TrustStore()->revision(), $verdict->trust_revision);
	}

	public function testSignerOnTheOfficialList(): void
	{
		config(['c2pa.refreshed_anchors_path' => self::fixture('test-anchors.pem')]);

		$verdict = $this->validate(self::fixture('signed.jpg'));

		self::assertSame(C2paState::TRUSTED, $verdict->state);
		self::assertSame(C2paTrustList::OFFICIAL, $verdict->trust_list);
		self::assertSame([], C2paReport::fromArray($verdict->report)->failure_codes);
	}

	public function testSignerOnTheLegacyListOnly(): void
	{
		$this->app->instance(TrustStore::class, new class() extends TrustStore {
			public function legacyAnchorsPath(): string
			{
				return base_path('tests/Samples/c2pa/test-anchors.pem');
			}
		});

		$verdict = $this->validate(self::fixture('signed.jpg'));

		self::assertSame(C2paState::TRUSTED, $verdict->state);
		self::assertSame(C2paTrustList::LEGACY, $verdict->trust_list);
	}

	public function testFileAlteredAfterSigning(): void
	{
		$verdict = $this->validate(self::fixture('tampered.jpg'));

		self::assertSame(C2paState::INVALID, $verdict->state);
		self::assertContains('assertion.dataHash.mismatch', C2paReport::fromArray($verdict->report)->failure_codes);
	}

	public function testAlteredFileIsInvalidWhateverTheTrust(): void
	{
		config(['c2pa.refreshed_anchors_path' => self::fixture('test-anchors.pem')]);

		self::assertSame(C2paState::INVALID, $this->validate(self::fixture('tampered.jpg'))->state);
	}

	public function testRemoteManifestIsNotFetched(): void
	{
		// The fixture points to 127.0.0.1:9, where nothing listens. A fetch that fails reads as
		// "remote manifest" too: only the error of the tool tells that it did not try.
		$run = resolve(C2patool::class)->read(self::fixture('remote.jpg'), C2paTrustList::OFFICIAL);
		self::assertStringContainsString('must fetch remote manifests from url', $run->error_output);

		self::assertSame(C2paState::REMOTE, $this->validate(self::fixture('remote.jpg'))->state);
	}

	public function testFileTheToolCannotParse(): void
	{
		$path = $this->temporary('.jpg');
		file_put_contents($path, 'not an image');

		$verdict = $this->validate($path);

		self::assertNull($verdict->state);
		self::assertSame(C2paFailure::UNSUPPORTED, $verdict->failure);
	}

	public function testSignedFileUnderAnUploadNameWithoutExtension(): void
	{
		// Uploads may reach the validator under a temporary name.
		$path = $this->temporary('');
		copy(self::fixture('signed.jpg'), $path);

		self::assertSame(C2paState::VALID, $this->validate($path)->state);
	}

	private function validate(string $path): \App\Metadata\C2pa\C2paVerdict
	{
		return resolve(C2paValidator::class)->validate($path);
	}

	private static function fixture(string $name): string
	{
		return base_path('tests/Samples/c2pa/' . $name);
	}

	private function temporary(string $extension): string
	{
		$path = sys_get_temp_dir() . '/lychee-c2pa-' . bin2hex(random_bytes(6)) . $extension;
		$this->temporary_files[] = $path;

		return $path;
	}
}
