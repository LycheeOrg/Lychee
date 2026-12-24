<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Metadata\C2pa;

use function Safe\fileinode;
use function Safe\filemtime;
use function Safe\filesize;
use function Safe\hash_file;

/**
 * The files Lychee hands to `c2patool`: its settings and the trust lists
 * (Feature 138, FR-138-06).
 *
 * Lychee ships a snapshot of the lists under `resources/c2pa/trust`. The
 * official anchors (C2PA trust list followed by the time-stamp list) are
 * refreshed into storage by `lychee:c2pa_trust_refresh`; that copy is used
 * once it exists (D14). The interim ("legacy") list is frozen.
 */
class TrustStore
{
	/**
	 * The settings that turn the network access of the tool off (D1).
	 */
	public function settingsPath(): string
	{
		return resource_path('c2pa/settings.toml');
	}

	public function officialAnchorsPath(): string
	{
		$refreshed = $this->refreshedAnchorsPath();

		return is_file($refreshed) && filesize($refreshed) > 0 ? $refreshed : resource_path('c2pa/trust/official-anchors.pem');
	}

	/**
	 * Where the refreshed official anchors are written.
	 */
	public function refreshedAnchorsPath(): string
	{
		return config('c2pa.refreshed_anchors_path');
	}

	public function legacyAnchorsPath(): string
	{
		return resource_path('c2pa/trust/legacy-anchors.pem');
	}

	public function legacyAllowedListPath(): string
	{
		return resource_path('c2pa/trust/legacy-allowed.sha256.txt');
	}

	public function legacyConfigPath(): string
	{
		return resource_path('c2pa/trust/legacy-store.cfg');
	}

	/**
	 * Tells one file of official anchors from the next, the same content put
	 * in place again included: every refresh makes a new file.
	 */
	public function anchorsIdentity(): string
	{
		$path = $this->officialAnchorsPath();
		clearstatcache(true, $path);

		return implode('|', [$path, fileinode($path), filemtime($path)]);
	}

	/**
	 * Names the official anchors in use: the start of their SHA-256 (D9).
	 * Verdicts record it, so a re-check finds those made with another list.
	 */
	public function revision(): string
	{
		return substr(hash_file('sha256', $this->officialAnchorsPath()), 0, 16);
	}
}
