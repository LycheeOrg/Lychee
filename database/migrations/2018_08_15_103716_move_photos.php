<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Facades\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use function Safe\date;
use Safe\Exceptions\DatetimeException;
use Safe\Exceptions\ImageException;
use function Safe\getimagesize;

require_once __DIR__ . '/TemporaryModels/MovePhotos_Photo.php';

return new class() extends Migration {
	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		// only do if photos is empty and
		// if there is a table to import from
		if (
			MovePhotos_Photo::count() === 0 &&
			Schema::hasTable(config('features.legacy_v3_db_prefix') . 'lychee_photos')
		) {
			$results = DB::table(config('features.legacy_v3_db_prefix') . 'lychee_photos')->select('*')->orderBy('id', 'asc')->orderBy('album', 'asc')->get();
			$id = 0;
			foreach ($results as $result) {
				$photo_attributes = [];
				$id = Helpers::trancateIf32($result->id, (int) $id);
				$photo_attributes['id'] = $id;
				if ($result->album === 0) {
					$photo_attributes['album_id'] = null;
				} else {
					$album_i_d = Helpers::trancateIf32($result->album, 0);
					$exists = DB::table('albums')->select('id')->where('id', '=', $album_i_d)->count() > 0;
					$photo_attributes['album_id'] = $exists ? $album_i_d : null;
				}
				$photo_attributes['title'] = $result->title;
				$photo_attributes['description'] = $result->description;
				$photo_attributes['url'] = $result->url;
				$photo_attributes['tags'] = $result->tags;
				$photo_attributes['public'] = $result->public;
				$photo_attributes['type'] = $result->type;
				$photo_attributes['width'] = $result->width;
				$photo_attributes['height'] = $result->height;
				$photo_attributes['size'] = $result->size;
				$photo_attributes['iso'] = $result->iso;
				$photo_attributes['aperture'] = $result->aperture;
				$photo_attributes['make'] = $result->make;
				$photo_attributes['lens'] = $result->lens ?? '';
				$photo_attributes['model'] = $result->model;
				$photo_attributes['shutter'] = $result->shutter;
				$photo_attributes['focal'] = $result->focal;
				try {
					$date = date('Y-m-d H:i:s', $result->takestamp);
				} catch (DatetimeException) {
					$date = null;
				}
				$photo_attributes['takestamp'] = ($result->takestamp === 0 || $result->takestamp === null) ? null : $date;
				$photo_attributes['star'] = $result->star;
				$photo_attributes['thumbUrl'] = $result->thumbUrl;
				$thumb_url2x = explode('.', $result->thumbUrl);
				if (count($thumb_url2x) < 2) {
					$photo_attributes['thumb2x'] = 0;
				} else {
					$thumb_url2x = $thumb_url2x[0] . '@2x.' . $thumb_url2x[1];
					if (!Storage::exists('thumb/' . $thumb_url2x)) {
						$photo_attributes['thumb2x'] = 0;
					} else {
						$photo_attributes['thumb2x'] = 1;
					}
				}
				$photo_attributes['checksum'] = $result->checksum;
				if (Storage::exists('medium/' . $photo_attributes['url'])) {
					try {
						[$width, $height] = getimagesize(Storage::path('medium/' . $photo_attributes['url']));
						$photo_attributes['medium'] = $width . 'x' . $height;
					} catch (ImageException) {
						$photo_attributes['medium'] = '';
					}
				} else {
					$photo_attributes['medium'] = '';
				}
				if (Storage::exists('small/' . $photo_attributes['url'])) {
					try {
						[$width, $height] = getimagesize(Storage::path('small/' . $photo_attributes['url']));
						$photo_attributes['small'] = $width . 'x' . $height;
					} catch (ImageException) {
						$photo_attributes['small'] = '';
					}
				} else {
					$photo_attributes['small'] = '';
				}
				$photo_attributes['license'] = $result->license ?? 'none';

				$photo_model = new MovePhotos_Photo();
				$photo_model->setRawAttributes($photo_attributes);
				$photo_model->save();
			}
		}
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		if (Schema::hasTable('lychee_photos')) {
			MovePhotos_Photo::query()->truncate();
		}
	}
};
