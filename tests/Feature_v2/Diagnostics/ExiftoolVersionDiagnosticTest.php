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

namespace Tests\Feature_v2\Diagnostics;

use App\Models\Configs;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * The public diagnostics endpoint shows the exiftool CVE-2026-151084 warning
 * to a logged-in administrator only.
 */
class ExiftoolVersionDiagnosticTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();

		Configs::set('has_exiftool', 1);
		Configs::set('exiftool_path', '');
		Process::fake(['*' => Process::result(output: "13.25\n")]);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function exiftoolLines(TestResponse $response): array
	{
		$this->assertOk($response);

		return array_values(array_filter(
			$response->json('errors'),
			fn (array $line): bool => $line['from'] === 'ExiftoolVersionCheck',
		));
	}

	public function testHiddenFromGuest(): void
	{
		self::assertSame([], $this->exiftoolLines($this->getJson('Diagnostics')));
	}

	public function testHiddenFromNonAdmin(): void
	{
		self::assertSame([], $this->exiftoolLines($this->actingAs($this->userMayUpload1)->getJson('Diagnostics')));
	}

	public function testShownToAdmin(): void
	{
		$lines = $this->exiftoolLines($this->actingAs($this->admin)->getJson('Diagnostics'));

		self::assertCount(1, $lines);
		self::assertStringContainsString('CVE-2026-151084', $lines[0]['message']);
	}
}
