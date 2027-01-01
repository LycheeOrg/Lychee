<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Metadata\C2pa;

use App\Enum\C2paFailure;
use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\Log;
use function Safe\json_decode;

/**
 * Validates the C2PA manifest ("Content Credentials") of a file with
 * `c2patool` and says what it found (Feature 138, FR-138-03).
 *
 * The file is checked against the official C2PA trust list. Only when its
 * manifest is intact but its signer is not on that list, it is checked a
 * second time against the interim list, frozen in 2026: that is how the two
 * tiers of trust are told apart (D8).
 *
 * Validation never throws for what a file contains: a file that cannot be
 * checked gives a verdict that says why.
 */
class C2paValidator
{
	/** A larger report is not kept; the state is (D7). */
	public const MAX_REPORT_BYTES = 1024 * 1024;

	private const string UNTRUSTED = 'signingCredential.untrusted';
	private const int MAX_LOGGED_ERROR = 500;

	public function __construct(
		private readonly C2patool $tool,
		private readonly TrustStore $trust_store,
		private readonly ConfigManager $config_manager,
	) {
	}

	/**
	 * Whether files are validated: the setting is on and the tool was found (D10).
	 */
	public function isAvailable(): bool
	{
		return $this->config_manager->getValueAsBool('c2pa_enabled') && $this->config_manager->hasC2patool();
	}

	/**
	 * @param string $path absolute path of a local file
	 */
	public function validate(string $path): C2paVerdict
	{
		// A relative path could start with `-` and be read as an option.
		if (!str_starts_with($path, '/')) {
			return C2paVerdict::failed(C2paFailure::UNREADABLE);
		}

		$version = $this->tool->version();
		[$official, $revision] = $this->checkOfficial($path);
		if ($official instanceof C2paFailure) {
			return C2paVerdict::failed($official, $version, $revision);
		}

		[$state, $report, $is_oversized] = $official;
		$trust_list = $state === C2paState::TRUSTED ? C2paTrustList::OFFICIAL : null;

		if ($state === C2paState::VALID && self::isSignerUnknown($report)) {
			$legacy = $this->interpret($this->tool->read($path, C2paTrustList::LEGACY), is_logged: false);
			if (!$legacy instanceof C2paFailure && $legacy[0] === C2paState::TRUSTED) {
				[$state, $report, $is_oversized] = $legacy;
				$trust_list = C2paTrustList::LEGACY;
			}
		}

		return new C2paVerdict($state, $trust_list, $is_oversized ? null : $report, null, $version, $revision);
	}

	/**
	 * Checks the file against the official list and names the revision of
	 * the list that was used (D9). A refresh can replace the list between
	 * the moment it is hashed and the moment the tool opens it: the run
	 * counts only when the list is the same file before and after it, else
	 * it is made once more. A list replaced again leaves the revision
	 * unknown (`null`), which a re-check takes.
	 *
	 * @return array{0:array{0:C2paState,1:array<string,mixed>|null,2:bool}|C2paFailure,1:string|null}
	 */
	private function checkOfficial(string $path): array
	{
		[$result, $revision] = $this->runOfficial($path);

		return $revision === null ? $this->runOfficial($path) : [$result, $revision];
	}

	/**
	 * @return array{0:array{0:C2paState,1:array<string,mixed>|null,2:bool}|C2paFailure,1:string|null} the revision is `null` when the list was replaced meanwhile
	 */
	private function runOfficial(string $path): array
	{
		$identity = $this->trust_store->anchorsIdentity();
		$revision = $this->trust_store->revision();
		$result = $this->interpret($this->tool->read($path, C2paTrustList::OFFICIAL));

		return [$result, $this->trust_store->anchorsIdentity() === $identity ? $revision : null];
	}

	/**
	 * @return array{0:C2paState,1:array<string,mixed>|null,2:bool}|C2paFailure the state, the report and whether the report is above the size cap; or why the run says nothing
	 */
	private function interpret(C2patoolRun $run, bool $is_logged = true): array|C2paFailure
	{
		if ($run->is_timed_out) {
			return $this->failure(C2paFailure::TIMEOUT, $run, $is_logged);
		}

		if ($run->exit_code === 0) {
			$report = self::decode($run->output);
			$state = self::stateOf($report);

			return $state === null ? $this->failure(C2paFailure::UNREADABLE, $run, $is_logged) : [$state, $report, strlen($run->output) > self::MAX_REPORT_BYTES];
		}

		$error = strtolower($run->error_output);

		return match (true) {
			str_contains($error, 'no claim found') => [C2paState::NONE, null, false],
			str_contains($error, 'remote manifest') => [C2paState::REMOTE, null, false],
			// Expected for media the tool does not know: not worth a log line.
			str_contains($error, 'unsupported file type') => C2paFailure::UNSUPPORTED,
			default => $this->failure(C2paFailure::UNREADABLE, $run, $is_logged),
		};
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function decode(string $output): ?array
	{
		try {
			$report = json_decode($output, true);
		} catch (\Throwable) {
			return null;
		}

		return is_array($report) ? $report : null;
	}

	/**
	 * @param array<string,mixed>|null $report
	 */
	private static function stateOf(?array $report): ?C2paState
	{
		return match ($report['validation_state'] ?? null) {
			'Trusted' => C2paState::TRUSTED,
			'Valid' => C2paState::VALID,
			'Invalid' => C2paState::INVALID,
			default => null,
		};
	}

	/**
	 * @param array<string,mixed>|null $report
	 */
	private static function isSignerUnknown(?array $report): bool
	{
		return in_array(self::UNTRUSTED, C2paReport::activeFailureCodes($report), true);
	}

	private function failure(C2paFailure $failure, C2patoolRun $run, bool $is_logged): C2paFailure
	{
		if ($is_logged) {
			// TE-138-01. The error text can quote a URL written in the file: cut, and never shown to users (D13).
			Log::warning('Content Credentials could not be validated', [
				'step' => 'validate',
				'failure' => $failure->value,
				'exit_code' => $run->exit_code,
				'stderr' => mb_substr($run->error_output, 0, self::MAX_LOGGED_ERROR),
			]);
		}

		return $failure;
	}
}
