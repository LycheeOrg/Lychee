<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Traits;

use App\Actions\Diagnostics\Pipes\Infos\DockerVersionInfo;
use App\Enum\StorageDiskType;
use App\Exceptions\SecurePaths\PathTraversalException;
use App\Exceptions\SecurePaths\WrongPathException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Safe\Exceptions\FilesystemException;
use function Safe\realpath;

/**
 * Turns the path of an `/image` request into a file of the local images disk,
 * refusing traversal and anything outside the disk root (Feature 121, FR-121-07).
 *
 * Shared by {@see \App\Http\Controllers\SecurePathController} (v8) and
 * {@see \App\Http\Controllers\SecurePathControllerLegacy}.
 *
 * @property DockerVersionInfo $docker_version_info
 */
trait ResolvesLocalImagePathTrait
{
	/**
	 * Absolute path of an existing file under the local images disk.
	 *
	 * @throws WrongPathException
	 * @throws PathTraversalException
	 */
	protected function resolveLocalImagePath(?string $path): string
	{
		$this->prevalidation_path($path);

		try {
			$file = realpath(Storage::disk(StorageDiskType::LOCAL->value)->path($path));
		} catch (FilesystemException) {
			throw new WrongPathException();
		}

		$valid_path_start = Storage::disk(StorageDiskType::LOCAL->value)->path('');

		// If we are on LinuxServer.io docker image they moved the photo folder to /pictures.
		if ($this->docker_version_info->isDocker() && $this->docker_version_info->isLinuxServer()) {
			$valid_path_start = '/pictures/';
		}

		if (!str_starts_with($file, $valid_path_start)) {
			Log::error('Invalid path for secure path request.', [
				'path' => $file,
				'valid_path_start' => $valid_path_start,
			]);
			throw new PathTraversalException('Invalid path for secure path request.');
		}

		// Do not leak whether the file exists or not before checking for traversal.
		if (!file_exists($file)) {
			throw new WrongPathException();
		}

		return $file;
	}

	/**
	 * Validate the path.
	 *
	 * @param string|null $path
	 *
	 * @return void
	 *
	 * @throws WrongPathException
	 */
	private function prevalidation_path(?string $path): void
	{
		if (is_null($path)) {
			throw new WrongPathException();
		}

		foreach (['..', '%2e', '%2f', '\\'] as $invalid_sequence) {
			if (str_contains($path, $invalid_sequence)) {
				throw new PathTraversalException('Invalid path for secure path request.');
			}
		}
	}
}
