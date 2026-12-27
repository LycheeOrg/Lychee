<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Metadata\C2pa;

use Illuminate\Support\Carbon;
use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * What Lychee shows of a C2PA manifest: a summary built from the JSON report
 * `c2patool` printed for the file (Feature 138, FR-138-14, D7).
 *
 * Everything in a report comes from the file, so from whoever made it
 * (NFR-138-07): text is stripped of control characters and cut, codes are
 * kept only when they look like labels, lists are capped, and a value of the
 * wrong type is skipped. Nothing here says whether the manifest holds: that
 * is the state stored beside the report.
 */
final readonly class C2paReport
{
	/** Longest text kept from a manifest. */
	public const int MAX_TEXT = 255;
	/** Most entries kept from a list of a manifest. */
	public const int MAX_LIST = 20;

	private const string LABEL = '/^[A-Za-z0-9._-]{1,64}$/';
	private const string SOURCE_TYPE = '/^[A-Za-z0-9]{1,64}$/';
	private const string ISO_TIME = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/';
	private const string CREATED = 'c2pa.created';
	/**
	 * Digital source types that mean a generative model made the picture, or part of it.
	 * Not `algorithmicMedia`: IPTC defines it as made by an algorithm without training data.
	 */
	private const array AI_SOURCE_TYPES = ['trainedAlgorithmicMedia', 'compositeWithTrainedAlgorithmicMedia'];

	/**
	 * @param string|null  $signer            common name of the signing certificate
	 * @param string|null  $issuer            who issued that certificate
	 * @param string|null  $signed_at         signing time, ISO 8601; `null` when the manifest has no time stamp
	 * @param string|null  $generator         the camera or software that made the manifest
	 * @param string|null  $source_type       IPTC digital source type, last path segment (e.g. `digitalCapture`)
	 * @param bool         $is_ai_generated   a source type names a generative model; without a `c2pa.created` action, that of any action
	 * @param list<string> $actions           action labels (e.g. `c2pa.created`), in order, each once
	 * @param int          $ingredients_count how many files the manifest says this one was made from
	 * @param list<string> $failure_codes     validation status codes the validator reported as failures
	 */
	public function __construct(
		public ?string $signer,
		public ?string $issuer,
		public ?string $signed_at,
		public ?string $generator,
		public ?string $source_type,
		public bool $is_ai_generated,
		public array $actions,
		public int $ingredients_count,
		public array $failure_codes,
	) {
	}

	/**
	 * @param array<mixed>|null $report the decoded report, as stored in `photo_c2pa.report`
	 */
	public static function fromArray(?array $report): self
	{
		$manifest = self::activeManifest($report ?? []);
		$signature = self::arrayAt($manifest, 'signature_info');
		$actions = self::actions($manifest);
		$source_types = self::sourceTypes($actions);

		return new self(
			signer: self::text($signature['common_name'] ?? null),
			issuer: self::text($signature['issuer'] ?? null),
			signed_at: self::time($signature['time'] ?? null),
			generator: self::generator($manifest),
			source_type: $source_types[0] ?? null,
			is_ai_generated: array_intersect($source_types, self::AI_SOURCE_TYPES) !== [],
			actions: self::labels(array_column($actions, 'action')),
			ingredients_count: count(self::arrayAt($manifest, 'ingredients')),
			failure_codes: self::failureCodes($report ?? []),
		);
	}

	/**
	 * @param array<mixed> $report
	 *
	 * @return array<mixed>
	 */
	private static function activeManifest(array $report): array
	{
		$label = $report['active_manifest'] ?? null;
		if (!is_string($label)) {
			return [];
		}

		return self::arrayAt(self::arrayAt($report, 'manifests'), $label);
	}

	/**
	 * The actions of every actions assertion, as the arrays the manifest holds.
	 *
	 * @param array<mixed> $manifest
	 *
	 * @return list<array<mixed>>
	 */
	private static function actions(array $manifest): array
	{
		$actions = [];
		foreach (self::arrayAt($manifest, 'assertions') as $assertion) {
			if (!is_array($assertion) || !self::isActionsLabel($assertion['label'] ?? null)) {
				continue;
			}
			foreach (self::arrayAt(self::arrayAt($assertion, 'data'), 'actions') as $action) {
				if (is_array($action)) {
					$actions[] = $action;
				}
			}
		}

		return $actions;
	}

	private static function isActionsLabel(mixed $label): bool
	{
		return is_string($label) && str_starts_with($label, 'c2pa.actions');
	}

	/**
	 * The source types that say how the file was made: those of the
	 * `c2pa.created` action, else those of every action, in order.
	 *
	 * @param list<array<mixed>> $actions
	 *
	 * @return list<string>
	 */
	private static function sourceTypes(array $actions): array
	{
		$created = array_filter($actions, fn (array $action): bool => ($action['action'] ?? null) === self::CREATED);
		foreach ([$created, $actions] as $eligible) {
			$source_types = array_filter(array_map(fn (array $action): ?string => self::lastSegment($action['digitalSourceType'] ?? null), $eligible), fn (?string $source_type): bool => $source_type !== null);
			if ($source_types !== []) {
				return array_values($source_types);
			}
		}

		return [];
	}

	private static function lastSegment(mixed $uri): ?string
	{
		if (!is_string($uri)) {
			return null;
		}
		$segment = substr($uri, (int) strrpos('/' . $uri, '/'));

		return preg_match(self::SOURCE_TYPE, $segment) === 1 ? $segment : null;
	}

	/**
	 * @param array<mixed> $manifest
	 */
	private static function generator(array $manifest): ?string
	{
		$info = self::arrayAt(self::arrayAt($manifest, 'claim_generator_info'), 0);
		$name = self::text($info['name'] ?? null);
		if ($name === null) {
			return self::text($manifest['claim_generator'] ?? null);
		}
		$version = self::text($info['version'] ?? null);

		return self::text($version === null ? $name : $name . ' ' . $version);
	}

	/**
	 * The failures of the manifest of the file itself, without those of its ingredients.
	 *
	 * @param array<mixed>|null $report
	 *
	 * @return list<string>
	 */
	public static function activeFailureCodes(?array $report): array
	{
		return self::codes(self::activeFailures($report ?? []));
	}

	/**
	 * Those of the ingredients come after: a file can be invalid because of
	 * them alone (e.g. `ingredient.manifest.mismatch`).
	 *
	 * @param array<mixed> $report
	 *
	 * @return list<string>
	 */
	private static function failureCodes(array $report): array
	{
		$failures = self::activeFailures($report);
		foreach (self::arrayAt(self::arrayAt($report, 'validation_results'), 'ingredientDeltas') as $ingredient) {
			if (is_array($ingredient)) {
				array_push($failures, ...array_values(self::arrayAt(self::arrayAt($ingredient, 'validationDeltas'), 'failure')));
			}
		}

		return self::codes($failures);
	}

	/**
	 * @param array<mixed> $report
	 *
	 * @return list<mixed>
	 */
	private static function activeFailures(array $report): array
	{
		$results = self::arrayAt(self::arrayAt($report, 'validation_results'), 'activeManifest');

		return array_values(array_key_exists('failure', $results) ? self::arrayAt($results, 'failure') : self::arrayAt($report, 'validation_status'));
	}

	/**
	 * @param list<mixed> $failures
	 *
	 * @return list<string>
	 */
	private static function codes(array $failures): array
	{
		return self::labels(array_map(fn (mixed $entry): mixed => is_array($entry) ? ($entry['code'] ?? null) : null, $failures));
	}

	/**
	 * Keeps what looks like a label, each once, in order, up to the cap.
	 *
	 * @param array<mixed> $values
	 *
	 * @return list<string>
	 */
	private static function labels(array $values): array
	{
		$labels = array_filter($values, fn (mixed $value): bool => is_string($value) && preg_match(self::LABEL, $value) === 1);

		return array_slice(array_values(array_unique($labels)), 0, self::MAX_LIST);
	}

	private static function time(mixed $value): ?string
	{
		if (!is_string($value) || preg_match(self::ISO_TIME, $value) !== 1) {
			return null;
		}

		try {
			return Carbon::parse($value)->toIso8601String();
		} catch (\Throwable) {
			return null;
		}
	}

	/**
	 * A text of the manifest, without control characters, trimmed and cut; `null` when nothing is left.
	 */
	private static function text(mixed $value): ?string
	{
		if (!is_string($value)) {
			return null;
		}
		try {
			$clean = preg_replace('/\p{C}+/u', '', $value);
		} catch (\Throwable) {
			// Not valid UTF-8: nothing to show.
			return null;
		}
		$clean = mb_substr(trim($clean), 0, self::MAX_TEXT);

		return $clean === '' ? null : $clean;
	}

	/**
	 * @param array<mixed> $array
	 *
	 * @return array<mixed>
	 */
	private static function arrayAt(array $array, string|int $key): array
	{
		$value = $array[$key] ?? null;

		return is_array($value) ? $value : [];
	}
}
