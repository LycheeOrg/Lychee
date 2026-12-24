<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Mcp\Tools;

use App\Enum\SizeVariantType;
use App\Http\Requests\Photo\GetPhotoAlbumsRequest;
use App\Image\Files\FlysystemFile;
use App\Image\Watermarker;
use App\Mcp\Support\RequestBridge;
use App\Models\SizeVariant;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\StringType;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use function Safe\stream_get_contents;
use Symfony\Component\Mime\MimeTypes;

/**
 * `get_photo_image`: one size variant of a photo, up to `medium`, as MCP
 * image content (Feature 125, FR-125-07, ADR-125-02).
 *
 * Same visibility as `get_photo` (`PhotoPolicy::CAN_SEE`); the bytes are
 * those of the file the gallery URL points to (watermark aware). The
 * original is never returned.
 */
#[IsReadOnly]
class GetPhotoImageTool extends BaseTool
{
	public const MAX_BYTES = 5 * 1024 * 1024;

	/**
	 * Sizes a client may ask for, smallest first.
	 */
	public const LADDER = [
		SizeVariantType::THUMB,
		SizeVariantType::THUMB2X,
		SizeVariantType::SMALL,
		SizeVariantType::SMALL2X,
		SizeVariantType::MEDIUM,
	];

	protected string $name = 'get_photo_image';

	protected string $description = 'Look at a photo: returns one of its sizes as an image (thumb2x by default, up to medium). Use it when you need to see what is in the picture.';

	/**
	 * @return array<string, StringType>
	 */
	public function schema(JsonSchema $schema): array
	{
		return [
			'photo_id' => $schema->string()->required()->description('Photo id.'),
			'size' => $schema->string()->enum(self::sizeNames())->description('Size to return. Default thumb2x (about 400 px). A size the photo does not have, or whose file is missing, falls back to the next larger one up to medium, then to smaller ones.'),
		];
	}

	protected function run(Request $request): Response
	{
		$values = $request->validate([
			'photo_id' => ['required', 'string'],
			'size' => ['sometimes', Rule::in(self::sizeNames())],
		]);
		$photo = RequestBridge::resolve(GetPhotoAlbumsRequest::class, ['photo_id' => $values['photo_id']])->photo;
		$photo->load('size_variants');

		$variant = self::pick(fn (SizeVariantType $type): ?SizeVariant => self::withFile($photo->size_variants->getSizeVariant($type)), $values['size'] ?? SizeVariantType::THUMB2X->name());
		if ($variant === null) {
			return Response::error('This photo has no image size up to medium.');
		}

		$file = self::fileOf($variant);
		if ($file->getFilesize() > self::MAX_BYTES) {
			return Response::error('This image is too large to return (over 5 MB). Try a smaller size.');
		}

		$data = stream_get_contents($file->read());
		$file->close();

		return Response::image($data, self::mimeType($file->getExtension()));
	}

	/**
	 * The requested size if present, else the next larger ones up to
	 * medium, then the smaller ones.
	 *
	 * @param \Closure(SizeVariantType): ?SizeVariant $find
	 */
	public static function pick(\Closure $find, string $size): ?SizeVariant
	{
		$index = array_search($size, self::sizeNames(), true);
		$index = $index === false ? 1 : $index;
		$order = [...array_slice(self::LADDER, $index), ...array_reverse(array_slice(self::LADDER, 0, $index))];
		foreach ($order as $type) {
			$variant = $find($type);
			if ($variant !== null) {
				return $variant;
			}
		}

		return null;
	}

	/**
	 * The variant when its file is on disk: a size whose file is missing
	 * falls back like a size the photo does not have.
	 */
	private static function withFile(?SizeVariant $variant): ?SizeVariant
	{
		return $variant !== null && self::fileOf($variant)->exists() ? $variant : null;
	}

	/**
	 * The file the gallery URL of this variant points to (watermark aware).
	 */
	private static function fileOf(SizeVariant $variant): FlysystemFile
	{
		return new FlysystemFile(Storage::disk($variant->storage_disk->value), resolve(Watermarker::class)->get_path($variant));
	}

	/**
	 * @return string[]
	 */
	private static function sizeNames(): array
	{
		return array_map(fn (SizeVariantType $type): string => $type->name(), self::LADDER);
	}

	private static function mimeType(string $extension): string
	{
		return MimeTypes::getDefault()->getMimeTypes(ltrim($extension, '.'))[0] ?? 'application/octet-stream';
	}
}
