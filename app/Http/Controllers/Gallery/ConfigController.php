<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers\Gallery;

use App\Http\Resources\GalleryConfigs\FooterConfig;
use App\Http\Resources\GalleryConfigs\InitConfig;
use App\Http\Resources\GalleryConfigs\PhotoLayoutConfig;
use App\Http\Resources\GalleryConfigs\TemporaryLinkMacConfig;
use App\Http\Resources\GalleryConfigs\UploadConfig;
use Illuminate\Routing\Controller;

/**
 * Controller responsible for the config.
 */
class ConfigController extends Controller
{
	/**
	 * Return global gallery config.
	 */
	public function getInit(): InitConfig
	{
		return new InitConfig();
	}

	/**
	 * Return gallery layout info.
	 */
	public function getGalleryLayout(): PhotoLayoutConfig
	{
		return new PhotoLayoutConfig();
	}

	/**
	 * Return the configuration of the uploader.
	 */
	public function getUploadCOnfig(): UploadConfig
	{
		return new UploadConfig();
	}

	/**
	 * Return the Footer data.
	 */
	public function getFooter(): FooterConfig
	{
		return new FooterConfig();
	}

	/**
	 * Return the current temporary-link MAC code.
	 */
	public function getMac(): TemporaryLinkMacConfig
	{
		return new TemporaryLinkMacConfig();
	}
}