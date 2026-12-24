<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\Album;

use App\Contracts\Http\Requests\RequestAttribute;
use App\Contracts\Models\AbstractAlbum;
use App\Http\Requests\Album\SetAsCoverRequest;
use App\Models\Album;
use App\Models\Photo;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoPolicy;
use App\Rules\RandomIDRule;
use Illuminate\Support\Facades\Gate;
use Tests\Unit\Http\Requests\Base\BaseRequestTest;

class SetAsCoverRequestTest extends BaseRequestTest
{
	/**
	 * Removing the current cover needs no membership check (no query).
	 */
	public function testAuthorization()
	{
		$photo = new Photo();
		$photo->setRawAttributes(['id' => 'ePN3Y_kA16KtZGXmxv-kdBrg']);
		$album = new Album();
		$album->cover_id = $photo->id;

		Gate::shouldReceive('check')
			->with(AlbumPolicy::CAN_EDIT, [AbstractAlbum::class, $album])
			->andReturn(true);

		Gate::shouldReceive('check')
			->with(PhotoPolicy::CAN_EDIT, [Photo::class, $photo])
			->andReturn(true);

		$request = new SetAsCoverRequest();
		new \ReflectionProperty($request, 'album')->setValue($request, $album);
		new \ReflectionProperty($request, 'photo')->setValue($request, $photo);
		$this->assertTrue($request->authorize());
	}

	public function testRules(): void
	{
		$request = new SetAsCoverRequest();

		$rules = $request->rules();

		$expectedRuleMap = [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
			RequestAttribute::PHOTO_ID_ATTRIBUTE => ['required', new RandomIDRule(false)],
		];
		$this->assertCount(count($expectedRuleMap), $rules); // only validating the first 7 rules & the GRANTS_UPLOAD_ATTRIBUTE is tested afterwards

		foreach ($expectedRuleMap as $key => $value) {
			$this->assertEquals($value, $rules[$key]);
		}
	}
}