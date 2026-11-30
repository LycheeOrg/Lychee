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

namespace Tests\Mcp\Support;

use App\Exceptions\UnauthorizedException;
use App\Http\Requests\Photo\RenamePhotoRequest;
use App\Http\Requests\Photo\SetPhotoRatingRequest;
use App\Mcp\Support\RequestBridge;
use App\Repositories\ConfigManager;
use Illuminate\Validation\ValidationException;
use Tests\Mcp\Base\BaseMcpTest;

/**
 * Feature 125 (NFR-125-01, ADR-125-01): REST requests run on tool arguments.
 */
class RequestBridgeTest extends BaseMcpTest
{
	public function testInvalidInputThrowsValidationException(): void
	{
		$this->actingAs($this->userMayUpload1);

		$this->expectException(ValidationException::class);
		RequestBridge::resolve(RenamePhotoRequest::class, ['photo_id' => $this->photo1->id]);
	}

	public function testForbiddenInputThrowsUnauthorizedException(): void
	{
		$this->actingAs($this->userNoUpload);

		$this->expectException(UnauthorizedException::class);
		RequestBridge::resolve(RenamePhotoRequest::class, ['photo_id' => $this->photo1->id, 'title' => 'nope']);
	}

	public function testAllowedInputYieldsTheProcessedRequest(): void
	{
		$this->actingAs($this->userMayUpload1);

		$request = RequestBridge::resolve(RenamePhotoRequest::class, ['photo_id' => $this->photo1->id, 'title' => 'renamed']);

		self::assertSame($this->photo1->id, $request->photo()->id);
		self::assertSame('renamed', $request->title());
	}

	public function testConfigsOfTheCurrentRequestAreShared(): void
	{
		config(['features.populate-request-macros' => false]);
		request()->attributes->set('configs', resolve(ConfigManager::class));
		$this->actingAs($this->userMayUpload1);

		// SetPhotoRatingRequest::authorize() reads `rating_enabled` through `configs()`.
		$request = RequestBridge::resolve(SetPhotoRatingRequest::class, ['photo_id' => $this->photo1->id, 'rating' => 4]);

		self::assertSame(4, $request->rating());
	}
}
