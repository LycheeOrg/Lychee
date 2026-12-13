<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * We don't care for unhandled exceptions in tests.
 * It is the nature of a test to throw an exception.
 * Without this suppression we had 100+ Linter warning in this file which
 * don't help anything.
 *
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Unit\Http\Resources;

use App\Http\Resources\Lightroom\LightroomEditResource;
use PHPExif\LightroomEdit;
use PHPExif\Xmp\XmpReader;
use Tests\AbstractTestCase;
use Tests\Constants\TestConstants;

/**
 * Feature 131, NFR-131-03, DO-131-04: the raw settings, once stored as JSON,
 * rebuild the same edit, shown with snake_case keys.
 */
class LightroomEditResourceTest extends AbstractTestCase
{
	public function testStoredRawSettingsRebuildTheSameEdit(): void
	{
		$edit = $this->edit();
		$stored = json_decode(json_encode($edit->rawSettings), true);

		$resource = LightroomEditResource::fromRawSettings($stored);

		self::assertNotNull($resource);
		self::assertSame($edit->processVersion, $resource->process_version);
		self::assertSame($edit->exposure, $resource->exposure);
		self::assertSame($edit->contrast, $resource->contrast);
		self::assertSame($edit->crop?->angle, $resource->crop['angle'] ?? null);
		self::assertSame(new LightroomEdit($stored)->toPreset('x', 'Lychee', 'UUID'), $edit->toPreset('x', 'Lychee', 'UUID'));
	}

	public function testGroupsUseSnakeCaseAndRawDumpsStayOut(): void
	{
		$array = LightroomEditResource::fromRawSettings($this->edit()->rawSettings)?->toArray();

		self::assertIsArray($array);
		self::assertArrayNotHasKey('settings', $array);
		self::assertArrayNotHasKey('raw_settings', $array);
		self::assertArrayHasKey('process_version', $array);
		if ($array['color_grading'] !== null) {
			self::assertArrayHasKey('shadow_hue', $array['color_grading']);
		}
		if ($array['tone_curves'] !== null && $array['tone_curves']['master'] !== null) {
			self::assertSame(['input', 'output'], array_keys($array['tone_curves']['master'][0]));
		}
	}

	public function testNoSettingsGiveNoEdit(): void
	{
		self::assertNull(LightroomEditResource::fromRawSettings(null));
		self::assertNull(LightroomEditResource::fromRawSettings([]));
	}

	private function edit(): LightroomEdit
	{
		$edit = XmpReader::fromFile(base_path(TestConstants::SAMPLE_FILE_XMP_LABEL))?->lightroomEdit;
		self::assertNotNull($edit);

		return $edit;
	}
}
