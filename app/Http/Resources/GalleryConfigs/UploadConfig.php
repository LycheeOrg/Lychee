<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace App\Http\Resources\GalleryConfigs;

use App\Facades\Helpers;
use App\Image\Watermarker;
use App\Repositories\ConfigManager;
use Safe\Exceptions\InfoException;
use function Safe\ini_get;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class UploadConfig extends Data
{
	public int $upload_processing_limit;
	public int $upload_chunk_size;
	public bool $can_watermark_optout;
	public bool $close_upload_on_success;
	public bool $folder_upload_enabled;
	public int $folder_upload_max_depth;

	public function __construct()
	{
		$config_manager = resolve(ConfigManager::class);
		$this->upload_processing_limit = max(1, $config_manager->getValueAsInt('upload_processing_limit'));
		$this->upload_chunk_size = self::getUploadLimit();

		// Compute watermarker status
		$watermarker = resolve(Watermarker::class);
		$this->can_watermark_optout = $watermarker->can_watermark() && !$config_manager->getValueAsBool('watermark_optout_disabled');
		$this->close_upload_on_success = $config_manager->getValueAsBool('close_upload_on_success');
		$this->folder_upload_enabled = $config_manager->getValueAsBool('folder_upload_enabled');
		$this->folder_upload_max_depth = $config_manager->getValueAsInt('folder_upload_max_depth');
	}

	public static function getUploadLimit(): int
	{
		$config_manager = resolve(ConfigManager::class);
		$size = $config_manager->getValueAsByteSize('upload_chunk_size');
		if ($size === 0) {
			try {
				$limit = min(
					Helpers::convertSizeLimit(ini_get('upload_max_filesize')),
					Helpers::convertSizeLimit(ini_get('post_max_size')),
					Helpers::convertSizeLimit(ini_get('memory_limit')) / 10
				);
				// Nothing limits the size of a request.
				if (is_infinite($limit)) {
					return 1024 * 1024;
				}
				$size = (int) $limit;
			} catch (InfoException) {
				return 1024 * 1024;
			}
		}

		return $size;
	}
}
