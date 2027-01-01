<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Feature_v2\Contact;

use App\Models\ContactMessage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\RequirePro;

class ContactListTest extends BaseApiWithDataTest
{
	use RequirePro;

	protected function setUp(): void
	{
		parent::setUp();

		$this->requirePro();
	}

	protected function tearDown(): void
	{
		$this->resetPro();

		parent::tearDown();
	}

	public function testAdminCanListMessages(): void
	{
		ContactMessage::factory()->count(3)->create();

		$response = $this->actingAs($this->admin)->getJson('Contact');

		$this->assertOk($response);
		$response->assertJsonStructure(['data', 'total', 'per_page', 'current_page']);
	}

	#[TestWith(['ANN'])]
	#[TestWith(['ann_lee'])]
	#[TestWith(['100% OFF!'])]
	#[TestWith(['c:\\photos'])]
	public function testSearchIgnoresCaseAndTakesSpecialCharactersLiterally(string $search): void
	{
		$match = ContactMessage::factory()->create(['name' => 'Ann', 'email' => 'ann_lee@example.com', 'message' => 'Is it 100% off! See C:\\Photos.']);
		ContactMessage::factory()->create(['name' => 'Bob', 'email' => 'an-lee@example.com', 'message' => 'Is it 100 off?']);

		$response = $this->actingAs($this->admin)->getJson('Contact?search=' . urlencode($search));

		$this->assertOk($response);
		self::assertSame([$match->id], $response->json('data.*.id'));
	}

	public function testNonAdminCannotListMessages(): void
	{
		$response = $this->actingAs($this->userMayUpload1)->getJson('Contact');

		$this->assertForbidden($response);
	}

	public function testUnauthenticatedCannotListMessages(): void
	{
		$response = $this->getJson('Contact');

		$this->assertUnauthorized($response);
	}
}
