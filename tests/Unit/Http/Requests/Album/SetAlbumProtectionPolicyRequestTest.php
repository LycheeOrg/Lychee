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
use App\Http\Requests\Album\SetAlbumProtectionPolicyRequest;
use App\Policies\AlbumPolicy;
use App\Rules\AlbumIDRule;
use App\Rules\BooleanRequireSupportRule;
use App\Rules\PasswordRule;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Tests\Unit\Http\Requests\Base\BaseRequestTest;

class SetAlbumProtectionPolicyRequestTest extends BaseRequestTest
{
	public function testAuthorization()
	{
		Gate::shouldReceive('check')
			->with(AlbumPolicy::CAN_CHANGE_PROTECTION_POLICY, [AbstractAlbum::class, null])
			->andReturn(true);

		$request = new SetAlbumProtectionPolicyRequest();
		$this->assertTrue($request->authorize());
	}

	public function testRules(): void
	{
		Config::set('features.populate-request-macros', true);
		$request = new SetAlbumProtectionPolicyRequest();

		$rules = $request->rules();

		$expectedRuleMap = [
			RequestAttribute::ALBUM_ID_ATTRIBUTE => ['required', new AlbumIDRule(false)],
			RequestAttribute::PASSWORD_ATTRIBUTE => ['sometimes', new PasswordRule(true)],
			RequestAttribute::IS_PUBLIC_ATTRIBUTE => 'required|boolean',
			RequestAttribute::IS_LINK_REQUIRED_ATTRIBUTE => 'required|boolean',
			RequestAttribute::IS_NSFW_ATTRIBUTE => 'required|boolean',
			RequestAttribute::GRANTS_DOWNLOAD_ATTRIBUTE => 'required|boolean',
			RequestAttribute::GRANTS_FULL_PHOTO_ACCESS_ATTRIBUTE => 'required|boolean',
		];
		// The first 7 rules are compared below; GRANTS_UPLOAD, GRANTS_HIGHLIGHT and GRANTS_CULL (Feature 129) afterwards.
		$this->assertCount(count($expectedRuleMap) + 3, $rules);
		$this->assertSame(['sometimes', 'boolean'], array_slice($rules[RequestAttribute::GRANTS_HIGHLIGHT_ATTRIBUTE], 0, 2));
		$this->assertSame(['sometimes', 'boolean'], array_slice($rules[RequestAttribute::GRANTS_CULL_ATTRIBUTE], 0, 2));

		foreach ($expectedRuleMap as $key => $value) {
			$this->assertEquals($value, $rules[$key]);
		}
		$grantsUploadAttribute = $rules[RequestAttribute::GRANTS_UPLOAD_ATTRIBUTE];
		$grantsUploadAttribute = array_values($grantsUploadAttribute);
		$grantsUploadAttribute[0] = 'required';
		$grantsUploadAttribute[1] = 'boolean';
		$this->assertInstanceOf(BooleanRequireSupportRule::class, $grantsUploadAttribute[2]);
	}
}