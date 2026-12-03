<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Support;

use App\Contracts\Models\AbstractAlbum;
use App\Enum\SizeVariantType;
use App\Http\Resources\Models\PhotoResource;
use App\Http\Resources\Models\SizeVariantResource;
use App\Http\Resources\Models\SizeVariantsResouce;
use App\Http\Resources\Models\Utils\PreformattedPhotoData;
use App\Http\Resources\Tags\PhotoTagResource;
use App\Http\Resources\V3\AlbumCategoryResource;
use App\Http\Resources\V3\AlbumDataResource;
use App\Http\Resources\V3\PhotoBucketResource;
use App\Http\Resources\V3\PhotoRatioResource;
use App\Http\Resources\V3\SearchPhotoResource;
use App\Models\Album;
use App\Models\Extensions\BaseAlbum;
use App\Models\PersonAlbum;
use App\Models\TagAlbum;
use App\SmartAlbums\BaseSmartAlbum;
use Spatie\LaravelData\Optional;

/**
 * Compact shapes of the MCP tool results (Feature 125, DO-125-01).
 *
 * Lists are built from the v3 Struct-of-Arrays resources and photo details
 * from the REST photo resource, so values and rights flags are the ones the
 * gallery would show to the same user.
 */
final class Present
{
	/**
	 * The album a tool was asked about, from its authorized model.
	 *
	 * @return array{id:string,title:string,kind:string,description:?string,parent_id:?string,is_own:bool}
	 */
	public static function albumHead(AbstractAlbum $album, int|string|null $user_id): array
	{
		return [
			'id' => $album->id,
			'title' => $album->title,
			'kind' => match (true) {
				$album instanceof TagAlbum => 'tag',
				$album instanceof PersonAlbum => 'person',
				$album instanceof BaseSmartAlbum => 'smart',
				default => 'album',
			},
			'description' => $album instanceof BaseAlbum ? $album->description : null,
			'parent_id' => $album instanceof Album ? $album->parent_id : null,
			'is_own' => $album instanceof BaseAlbum && (string) $album->owner_id === (string) $user_id,
		];
	}

	/**
	 * Regular albums of a v3 album tier (root, children, search), in order.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function albums(AlbumDataResource $data, int|string|null $user_id): array
	{
		$albums = [];
		foreach ($data->ids as $i => $id) {
			$albums[] = [
				'id' => $id,
				'title' => $data->titles[$i],
				'description' => self::nullIfEmpty($data->descriptions[$i]),
				'num_photos' => $data->num_photos[$i],
				'num_albums' => $data->num_subalbums[$i],
				'min_taken_at' => $data->min_taken_ats[$i],
				'max_taken_at' => $data->max_taken_ats[$i],
				'is_own' => $data->owner_ids[$i] === (string) $user_id,
				'is_public' => $data->is_publics[$i],
			];
		}

		return $albums;
	}

	/**
	 * Albums of a v3 category tier (smart, tag, person, pinned).
	 *
	 * @return array<int,array{id:string,title:string}>
	 */
	public static function categoryAlbums(AlbumCategoryResource $data): array
	{
		return array_map(fn (string $id, string $title): array => ['id' => $id, 'title' => $title], $data->ids, $data->titles);
	}

	/**
	 * Date buckets of an album's photos (empty when the album is not bucketable).
	 *
	 * @return array<int,array{bucket_id:string,label:string,count:int}>
	 */
	public static function buckets(PhotoBucketResource $data): array
	{
		return array_map(
			fn (string $id, string $label, int $count): array => ['bucket_id' => $id, 'label' => $label, 'count' => $count],
			$data->bucket_ids,
			$data->labels,
			$data->counts,
		);
	}

	/**
	 * Photos of a v3 photo tier, in order; search results carry the album
	 * each photo was found in.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function photos(PhotoRatioResource|SearchPhotoResource $data): array
	{
		$rating_users = $data->rating_users instanceof Optional ? [] : $data->rating_users;
		$photos = [];
		foreach ($data->ids as $i => $id) {
			$photo = [
				'id' => $id,
				'title' => $data->titles[$i],
				'type' => self::kind($data->is_videos[$i], $data->is_raws[$i], $data->is_live_photos[$i]),
				'taken_at' => $data->taken_ats[$i],
				'is_highlighted' => $data->is_highlighteds[$i],
				'rating' => $rating_users[$i] ?? 0,
			];
			if ($data instanceof SearchPhotoResource) {
				$photo['album_id'] = $data->album_ids[$i];
			}
			$photos[] = $photo;
		}

		return $photos;
	}

	/**
	 * @param array<int,array{id:string,title:string}> $albums albums of the photo visible to the user
	 *
	 * @return array<string,mixed>
	 */
	public static function photoDetail(PhotoResource $photo, array $albums): array
	{
		$formatted = $photo->preformatted;
		$computed = $photo->precomputed;

		return [
			'id' => $photo->id,
			'title' => $photo->title,
			'description' => $photo->description,
			'type' => self::photoType($photo),
			'mime_type' => $photo->mime_type,
			'taken_at' => $photo->taken_at,
			'created_at' => $photo->created_at,
			'tags' => array_map(fn (PhotoTagResource $tag): string => $tag->name, $photo->tags),
			'is_highlighted' => $photo->is_highlighted,
			'rating' => $photo->rating === null ? null : [
				'own' => $photo->rating->rating_user,
				'average' => $photo->rating->rating_avg,
				'count' => $photo->rating->rating_count,
			],
			'license' => $photo->license->value,
			'location' => $computed->has_location ? [
				'latitude' => $computed->latitude,
				'longitude' => $computed->longitude,
				'altitude' => $computed->altitude,
				'name' => $formatted->location,
			] : null,
			'exif' => [
				'make' => $formatted->make,
				'model' => $formatted->model,
				'lens' => self::nullIfEmpty($formatted->lens),
				'iso' => self::isoOrNull($formatted->iso),
				'aperture' => self::nullIfEmpty($formatted->aperture),
				'shutter' => self::nullIfEmpty($formatted->shutter),
				'focal' => $formatted->focal,
				'resolution' => self::nullIfEmpty($formatted->resolution),
				'filesize' => self::nullIfEmpty($formatted->filesize),
			],
			'albums' => $albums,
			'size_variants' => self::sizeVariants($photo->size_variants),
		];
	}

	/**
	 * Size variants with a URL, keyed by type (no placeholder).
	 *
	 * @return array<string,array{url:string,width:int,height:int}>
	 */
	public static function sizeVariants(SizeVariantsResouce $variants): array
	{
		/** @var array<int,SizeVariantResource|null> $all */
		$all = [$variants->original, $variants->medium2x, $variants->medium, $variants->small2x, $variants->small, $variants->thumb2x, $variants->thumb];
		$result = [];
		foreach ($all as $variant) {
			if ($variant === null || $variant->url === null || $variant->type === SizeVariantType::PLACEHOLDER) {
				continue;
			}
			$result[$variant->type->name()] = ['url' => $variant->url, 'width' => $variant->width, 'height' => $variant->height];
		}

		return $result;
	}

	private static function photoType(PhotoResource $photo): string
	{
		return self::kind($photo->precomputed->is_video, $photo->precomputed->is_raw, $photo->precomputed->is_livephoto);
	}

	private static function kind(bool $is_video, bool $is_raw, bool $is_live): string
	{
		return match (true) {
			$is_video => 'video',
			$is_raw => 'raw',
			$is_live => 'live',
			default => 'image',
		};
	}

	private static function nullIfEmpty(string $value): ?string
	{
		return $value === '' ? null : $value;
	}

	/**
	 * The ISO label, or null when the photo has no ISO: the formatter turns a
	 * missing ISO into the bare label (`ISO `, in the request's language).
	 */
	private static function isoOrNull(string $iso): ?string
	{
		return in_array($iso, ['', PreformattedPhotoData::formatIso(null)], true) ? null : $iso;
	}
}
