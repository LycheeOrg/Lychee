<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Http\Controllers\Gallery;

use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\Lightroom\GetLightroomEditRequest;
use App\Http\Requests\Lightroom\GetLightroomPresetRequest;
use App\Http\Resources\Lightroom\LightroomEditResource;
use App\Http\Resources\Lightroom\LightroomEditResponse;
use App\Models\Photo;
use App\Models\PhotoLightroomEdit;
use App\Policies\AlbumPolicy;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use PHPExif\LightroomEdit;
use function Safe\preg_replace;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Lightroom develop edits of a photo (Feature 131): shown in the v8 drawer
 * and exported as a preset. Supporter Edition (`support:se` on the routes).
 */
class LightroomController extends Controller
{
	/**
	 * The edit, for display (FR-131-10).
	 */
	public function show(GetLightroomEditRequest $request): LightroomEditResponse
	{
		$settings = PhotoLightroomEdit::query()->find($request->photo_id)?->settings;

		return new LightroomEditResponse(
			edit: LightroomEditResource::fromRawSettings($settings),
			can_export_preset: Gate::check(AlbumPolicy::CAN_EXPORT_LIGHTROOM_PRESET, [AbstractAlbum::class, $request->album, $request->photo_id]),
		);
	}

	/**
	 * The edit as a Lightroom / Camera Raw develop preset, named after the
	 * photo, in the group `Lychee` (FR-131-11, D3).
	 *
	 * @throws NotFoundHttpException when the photo has no develop edit
	 */
	public function preset(GetLightroomPresetRequest $request): Response
	{
		$settings = PhotoLightroomEdit::query()->find($request->photo_id)?->settings;
		if ($settings === null || $settings === []) {
			throw new NotFoundHttpException('This photo has no Lightroom edit.');
		}

		/** @var string|null $title */
		$title = Photo::query()->whereKey($request->photo_id)->value('title');
		$name = self::presetName($title);
		$fallback = self::presetName(Str::ascii($name), '/[^A-Za-z0-9 _-]+/');

		return response(new LightroomEdit($settings)->toPreset($name, 'Lychee'), 200, [
			'Content-Type' => 'application/rdf+xml',
			'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name . '.xmp', $fallback . '.xmp'),
		]);
	}

	/**
	 * The title reduced to letters, digits, spaces, `-` and `_` (D3).
	 */
	private static function presetName(?string $title, string $forbidden = '/[^\p{L}\p{N} _-]+/u'): string
	{
		$name = trim(preg_replace('/\s+/u', ' ', preg_replace($forbidden, '', $title ?? '')));

		return $name === '' ? 'Untitled' : $name;
	}
}
