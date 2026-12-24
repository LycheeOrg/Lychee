<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace Tests\Feature_v2\Statistics;

use Illuminate\Support\Facades\DB;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

class CountsOwnerScopeTest extends BaseApiWithDataTest
{
	/**
	 * `->when($owner_id !== null, fn ($query, $owner_id) => ...)` receives the boolean condition
	 * as `$owner_id`, so the query filters on `owner_id = true`, i.e. user id 1, instead of the
	 * requesting user.
	 */
	public function testStatisticsAreScopedToTheRequestingUser(): void
	{
		$this->requireSe();

		DB::table('photos')->where('id', '=', $this->photo1->id)->update(['created_at' => '2001-01-01 00:00:00']);
		self::assertNotSame(1, $this->userMayUpload1->id);

		$response = $this->actingAs($this->userMayUpload1)->getJsonWithData('Statistics::getCountsOverTime', [
			'type' => 'created_at',
		]);
		$this->assertOk($response);
		self::assertSame('2001', $response->json('min_created_at'));
		$this->resetSe();
	}
}
