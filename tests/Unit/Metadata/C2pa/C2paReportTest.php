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

use App\Metadata\C2pa\C2paReport;
use function Safe\file_get_contents;
use function Safe\json_decode;
use Tests\AbstractTestCase;

/**
 * Feature 138, S-138-13: the summary built from a validator report
 * (FR-138-14), and NFR-138-07 (text from a manifest is cut and never trusted).
 */
class C2paReportTest extends AbstractTestCase
{
	public function testCameraCapture(): void
	{
		$report = C2paReport::fromArray(self::recorded('trusted'));

		self::assertSame('C2PA Signer', $report->signer);
		self::assertSame('C2PA Test Signing Cert', $report->issuer);
		self::assertNull($report->signed_at);
		self::assertSame('Lychee test fixture 1.0', $report->generator);
		self::assertSame('digitalCapture', $report->source_type);
		self::assertFalse($report->is_ai_generated);
		self::assertSame(['c2pa.created', 'c2pa.cropped'], $report->actions);
		self::assertSame(0, $report->ingredients_count);
		self::assertSame([], $report->failure_codes);
	}

	public function testUntrustedSignerIsAFailureCode(): void
	{
		$report = C2paReport::fromArray(self::recorded('valid'));

		self::assertSame(['signingCredential.untrusted'], $report->failure_codes);
	}

	public function testTamperedFileNamesTheHashMismatch(): void
	{
		$report = C2paReport::fromArray(self::recorded('invalid'));

		self::assertContains('assertion.dataHash.mismatch', $report->failure_codes);
	}

	public function testGenerativeAi(): void
	{
		$report = C2paReport::fromArray(self::recorded('ai'));

		self::assertSame('trainedAlgorithmicMedia', $report->source_type);
		self::assertTrue($report->is_ai_generated);
		self::assertSame(['c2pa.created'], $report->actions);
	}

	public function testSigningTimeAndOldClaimGenerator(): void
	{
		$report = C2paReport::fromArray(self::recorded('timestamped'));

		self::assertSame('2022-08-19T19:03:41+00:00', $report->signed_at);
		// A version 1 claim has no `claim_generator_info`, only a string.
		self::assertSame('make_test_images/0.12.0 c2pa-rs/0.12.0', $report->generator);
		self::assertNull($report->source_type);
		self::assertFalse($report->is_ai_generated);
	}

	public function testHostileValuesAreCutAndFiltered(): void
	{
		$report = C2paReport::fromArray(self::recorded('hostile'));

		// Text is kept as text (the frontend never renders it as HTML) and cut.
		self::assertSame(C2paReport::MAX_TEXT, mb_strlen($report->signer ?? ''));
		self::assertSame('<a href="https://evil.example">Trusted CA</a>', $report->issuer);
		self::assertSame(C2paReport::MAX_TEXT, mb_strlen($report->generator ?? ''));
		self::assertStringStartsWith('<script>alert(1)</script> AAAA', $report->generator ?? '');
		// A time that does not parse is dropped.
		self::assertNull($report->signed_at);
		// Codes that are not plain labels are dropped; wrongly typed entries are skipped.
		self::assertSame(['c2pa.edited', 'c2pa.created'], $report->actions);
		self::assertSame(['signingCredential.untrusted'], $report->failure_codes);
		self::assertSame('compositeWithTrainedAlgorithmicMedia', $report->source_type);
		self::assertTrue($report->is_ai_generated);
		self::assertSame(3, $report->ingredients_count);
	}

	public function testControlCharactersAreRemoved(): void
	{
		$report = C2paReport::fromArray([
			'active_manifest' => 'm',
			'manifests' => ['m' => ['signature_info' => ['common_name' => "  Jane\u{0000}\u{001B}[31m Doe\n ", 'issuer' => '   ']]],
		]);

		self::assertSame('Jane[31m Doe', $report->signer);
		self::assertNull($report->issuer);
	}

	public function testListsAreCapped(): void
	{
		$actions = [];
		for ($i = 0; $i < 60; $i++) {
			$actions[] = ['action' => 'com.example.step' . $i];
		}
		$report = C2paReport::fromArray([
			'active_manifest' => 'm',
			'manifests' => ['m' => ['assertions' => [['label' => 'c2pa.actions.v2', 'data' => ['actions' => $actions]]]]],
		]);

		self::assertCount(C2paReport::MAX_LIST, $report->actions);
	}

	public function testRepeatedActionsAreListedOnce(): void
	{
		$report = C2paReport::fromArray([
			'active_manifest' => 'm',
			'manifests' => ['m' => ['assertions' => [
				['label' => 'c2pa.actions', 'data' => ['actions' => [['action' => 'c2pa.edited'], ['action' => 'c2pa.edited']]]],
				['label' => 'c2pa.actions.v2', 'data' => ['actions' => [['action' => 'c2pa.edited'], ['action' => 'c2pa.resized']]]],
			]]],
		]);

		self::assertSame(['c2pa.edited', 'c2pa.resized'], $report->actions);
	}

	public function testSourceTypeFallsBackToTheFirstActionThatHasOne(): void
	{
		$report = C2paReport::fromArray([
			'active_manifest' => 'm',
			'manifests' => ['m' => ['assertions' => [['label' => 'c2pa.actions', 'data' => ['actions' => [
				['action' => 'c2pa.opened'],
				['action' => 'c2pa.placed', 'digitalSourceType' => 'http://cv.iptc.org/newscodes/digitalsourcetype/algorithmicMedia'],
			]]]]]],
		]);

		self::assertSame('algorithmicMedia', $report->source_type);
		// IPTC: made by an algorithm without training data, e.g. a fractal.
		self::assertFalse($report->is_ai_generated);
	}

	public function testAnyActionCanSayAiWithoutACreatedOne(): void
	{
		$base = 'http://cv.iptc.org/newscodes/digitalsourcetype/';
		$report = fn (string $first): C2paReport => C2paReport::fromArray([
			'active_manifest' => 'm',
			'manifests' => ['m' => ['assertions' => [['label' => 'c2pa.actions', 'data' => ['actions' => [
				['action' => $first, 'digitalSourceType' => $base . 'digitalCapture'],
				['action' => 'c2pa.placed', 'digitalSourceType' => $base . 'trainedAlgorithmicMedia'],
			]]]]]],
		]);

		self::assertSame('digitalCapture', $report('c2pa.opened')->source_type);
		self::assertTrue($report('c2pa.opened')->is_ai_generated);
		// What the created action says comes first.
		self::assertFalse($report('c2pa.created')->is_ai_generated);
	}

	/**
	 * The shape c2patool 0.27.23 gives a file whose ingredient was altered: invalid, without a failure of its own.
	 */
	public function testFailuresOfIngredientsAreNamed(): void
	{
		$report = ['validation_state' => 'Invalid', 'validation_results' => [
			'activeManifest' => ['success' => [], 'informational' => [], 'failure' => []],
			'ingredientDeltas' => [
				['ingredientAssertionURI' => 'self#jumbf=x', 'validationDeltas' => ['success' => [], 'informational' => [], 'failure' => [['code' => 'ingredient.manifest.mismatch']]]],
				'not an array',
			],
		]];

		self::assertSame(['ingredient.manifest.mismatch'], C2paReport::fromArray($report)->failure_codes);
		self::assertSame([], C2paReport::activeFailureCodes($report));
	}

	public function testOlderReportsCarryFailuresInValidationStatus(): void
	{
		$report = C2paReport::fromArray([
			'active_manifest' => 'm',
			'manifests' => ['m' => []],
			'validation_status' => [['code' => 'assertion.dataHash.mismatch']],
		]);

		self::assertSame(['assertion.dataHash.mismatch'], $report->failure_codes);
	}

	/**
	 * @param array<mixed>|null $raw
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('shapelessReports')]
	public function testShapelessReportsGiveAnEmptySummary(?array $raw): void
	{
		$report = C2paReport::fromArray($raw);

		self::assertNull($report->signer);
		self::assertNull($report->issuer);
		self::assertNull($report->signed_at);
		self::assertNull($report->generator);
		self::assertNull($report->source_type);
		self::assertFalse($report->is_ai_generated);
		self::assertSame([], $report->actions);
		self::assertSame(0, $report->ingredients_count);
		self::assertSame([], $report->failure_codes);
	}

	/**
	 * @return array<string,array{0:array<mixed>|null}>
	 */
	public static function shapelessReports(): array
	{
		return [
			'null' => [null],
			'empty' => [[]],
			'no manifests' => [['active_manifest' => 'm']],
			'manifests is a string' => [['active_manifest' => 'm', 'manifests' => 'x']],
			'active manifest missing from the map' => [['active_manifest' => 'other', 'manifests' => ['m' => []]]],
			'active manifest is not a string' => [['active_manifest' => ['m'], 'manifests' => ['m' => []]]],
			'manifest is a string' => [['active_manifest' => 'm', 'manifests' => ['m' => 'x']]],
			'wrongly typed fields' => [['active_manifest' => 'm', 'manifests' => ['m' => [
				'signature_info' => 'x', 'claim_generator_info' => 'x', 'claim_generator' => 12, 'assertions' => 'x', 'ingredients' => 'x',
			]], 'validation_results' => 'x', 'validation_status' => 'x']],
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function recorded(string $name): array
	{
		return json_decode(file_get_contents(base_path('tests/Samples/c2pa/reports/' . $name . '.json')), true);
	}
}
