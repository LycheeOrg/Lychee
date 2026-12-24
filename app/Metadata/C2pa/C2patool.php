<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Metadata\C2pa;

use App\Enum\C2paTrustList;
use App\Repositories\ConfigManager;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use function Safe\preg_match;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessException;

/**
 * Runs `c2patool`, the reference validator of C2PA manifests (Feature 138,
 * ADR-138-01).
 *
 * The command is always an array handed to {@see Process::run()}, never a
 * string for a shell, and its only variable parts are the path of the file
 * and paths Lychee owns (NFR-138-03). Every run carries Lychee's settings
 * file, which turns remote manifest and OCSP fetching off: the file is an
 * upload and must not make the server open a connection (NFR-138-02).
 */
class C2patool
{
	private bool $is_version_known = false;
	private ?string $version = null;

	public function __construct(
		private readonly ConfigManager $config_manager,
		private readonly TrustStore $trust_store,
	) {
	}

	/**
	 * Validates the manifest of a file against one trust list.
	 *
	 * @param string $path absolute path of the file
	 */
	public function read(string $path, C2paTrustList $trust_list): C2patoolRun
	{
		return $this->run([
			$this->config_manager->c2patoolBinary(),
			'--settings',
			$this->trust_store->settingsPath(),
			$path,
			'trust',
			...$this->trustArguments($trust_list),
		]);
	}

	/**
	 * The version of the tool, e.g. `0.27.23`; `null` when it does not say.
	 * Asked once per instance.
	 */
	public function version(): ?string
	{
		if (!$this->is_version_known) {
			$this->is_version_known = true;
			$run = $this->run([$this->config_manager->c2patoolBinary(), '--version']);
			$this->version = $run->exit_code === 0 && preg_match('/\d+\.\d+\.\d+[0-9A-Za-z.+-]{0,10}/', $run->output, $matches) === 1 ? $matches[0] : null;
		}

		return $this->version;
	}

	/**
	 * @return list<string>
	 */
	private function trustArguments(C2paTrustList $trust_list): array
	{
		return match ($trust_list) {
			C2paTrustList::OFFICIAL => ['--trust_anchors', $this->trust_store->officialAnchorsPath()],
			C2paTrustList::LEGACY => [
				'--trust_anchors', $this->trust_store->legacyAnchorsPath(),
				'--allowed_list', $this->trust_store->legacyAllowedListPath(),
				'--trust_config', $this->trust_store->legacyConfigPath(),
			],
		};
	}

	/**
	 * @param list<string> $command
	 */
	private function run(array $command): C2patoolRun
	{
		try {
			$result = Process::timeout((int) config('c2pa.validation_timeout'))->run($command);
		} catch (ProcessTimedOutException) {
			return C2patoolRun::timedOut();
		} catch (ProcessException $e) {
			return C2patoolRun::notStarted($e->getMessage());
		}

		return new C2patoolRun($result->exitCode(), $result->output(), $result->errorOutput());
	}
}
