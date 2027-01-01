<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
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

namespace Tests\Unit\Actions\Diagnostics;

use App\Actions\Diagnostics\Pipes\Checks\WatermarkerEnabledCheck;
use App\Enum\MessageType;
use App\Enum\StorageDiskType;
use App\Models\Configs;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\AbstractTestCase;
use Tests\Traits\RequireSE;

class WatermarkerDiagnosticTest extends AbstractTestCase
{
	use RequireSE;
	use DatabaseTransactions;

	private WatermarkerEnabledCheck $watermarkerCheck;
	private array $data;
	private \Closure $next;

	protected function setUp(): void
	{
		parent::setUp();
		$this->watermarkerCheck = resolve(WatermarkerEnabledCheck::class);
		$this->data = [];
		$this->next = function (array $data) {
			return $data;
		};

		$this->requireSe();
	}

	protected function tearDown(): void
	{
		$this->resetSe();
		parent::tearDown();
	}

	public function testHandleWhenTablesDoNotExist(): void
	{
		Schema::shouldReceive('hasTable')->with('configs')->andReturn(false);
		Schema::shouldReceive('hasTable')->with('size_variants')->andReturn(false);

		$result = $this->watermarkerCheck->handle($this->data, $this->next);

		$this->assertEmpty($result, 'Should return empty result when tables do not exist');
	}

	public function testHandleWhenWatermarkDisabled(): void
	{
		Schema::shouldReceive('hasTable')->with('configs')->andReturn(true);
		Schema::shouldReceive('hasTable')->with('size_variants')->andReturn(true);
		Configs::set('watermark_enabled', false);

		$result = $this->watermarkerCheck->handle($this->data, $this->next);

		$this->assertEmpty($result, 'Should return empty result when watermark is disabled');
	}

	public function testValidateImagickWhenImagickDisabledInSettings(): void
	{
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', false);
		Configs::set('watermark_photo_id', '');

		$result = $this->watermarkerCheck->handle($this->data, $this->next);

		$this->assertCount(2, $result);
		$this->assertEquals('Watermarker: imagick is not enabled in your settings. Watermarking step will be skipped.', $result[0]->message);
		$this->assertEquals(MessageType::WARNING, $result[0]->type);
		$this->assertEquals('Watermarker: photo_id is not provided. Watermarking step will be skipped.', $result[1]->message);
		$this->assertEquals(MessageType::WARNING, $result[1]->type);
	}

	public function testValidateImagickWhenImagickEnabledInSettings(): void
	{
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', 'some-id');

		$result = $this->watermarkerCheck->handle($this->data, $this->next);

		$this->assertCount(1, $result);
		$this->assertEquals('Watermarker: the photo_id provided does not match any photo. Watermarking step will be skipped.', $result[0]->message);
		$this->assertEquals(MessageType::ERROR, $result[0]->type);
	}

	/** Feature 146 (FR-146-06): a marker whose file exists is a valid watermark. */
	public function testValidatePhotoIdAcceptsASiteImage(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		$name = str_repeat('a', 24) . '.png';
		Storage::disk(StorageDiskType::LOCAL->value)->put('site/' . $name, 'png');
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', 'site:' . $name);

		$result = $this->watermarkerCheck->handle($this->data, $this->next);

		$this->assertCount(0, $result);
	}

	/** Feature 146 (FR-146-06, S-146-10): a marker whose file is gone is an error. */
	public function testValidatePhotoIdReportsAMissingSiteImage(): void
	{
		Storage::fake(StorageDiskType::LOCAL->value);
		Configs::set('watermark_enabled', true);
		Configs::set('imagick', true);
		Configs::set('watermark_photo_id', 'site:' . str_repeat('a', 24) . '.png');

		$result = $this->watermarkerCheck->handle($this->data, $this->next);

		$this->assertCount(1, $result);
		$this->assertEquals('Watermarker: the site image provided does not exist. Watermarking step will be skipped.', $result[0]->message);
		$this->assertEquals(MessageType::ERROR, $result[0]->type);
	}
}
