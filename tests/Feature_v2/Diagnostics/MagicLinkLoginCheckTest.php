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

use App\Actions\Diagnostics\Pipes\Checks\MagicLinkLoginCheck;
use App\DTO\DiagnosticData;
use App\Enum\MessageType;
use App\Models\Configs;
use App\Repositories\ConfigManager;
use Illuminate\Support\Facades\DB;
use LycheeVerify\Contract\Status;
use Tests\Feature_v2\Base\BaseApiWithDataTest;
use Tests\Traits\ConfiguresMagicLink;

/**
 * Feature 130, FR-130-12, S-130-22.
 */
class MagicLinkLoginCheckTest extends BaseApiWithDataTest
{
	use ConfiguresMagicLink;

	protected function setUp(): void
	{
		parent::setUp();
		$this->configureMagicLink();
	}

	protected function tearDown(): void
	{
		// testMissingSettingAddsNothing deletes the row; the rollback brings it back.
		if (resolve(ConfigManager::class)->hasKey('magic_link_enabled')) {
			Configs::set('magic_link_enabled', '0');
		}
		$this->resetPro();
		parent::tearDown();
	}

	public function testActiveAddsNothing(): void
	{
		self::assertEmpty($this->runCheck());
	}

	public function testSettingOffAddsNothing(): void
	{
		Configs::set('magic_link_enabled', '0');
		config(['mail.mailers.smtp.host' => null]);

		self::assertEmpty($this->runCheck());
	}

	/**
	 * S-130-25: before the migration has run, the check adds nothing and does not fail.
	 */
	public function testMissingSettingAddsNothing(): void
	{
		DB::table('configs')->whereIn('key', ['magic_link_enabled', 'magic_link_lifetime'])->delete();
		resolve(ConfigManager::class)->invalidateCache();

		self::assertEmpty($this->runCheck());
	}

	public function testMissingMail(): void
	{
		config(['mail.mailers.smtp.host' => null]);

		$result = $this->runCheck();

		self::assertCount(1, $result);
		self::assertEquals(MessageType::WARNING, $result[0]->type);
		self::assertEquals(MagicLinkLoginCheck::class, $result[0]->from);
		self::assertEquals('Magic link login is enabled but not available.', $result[0]->message);
		self::assertEquals([MagicLinkLoginCheck::MAIL_DETAIL], $result[0]->details);
	}

	public function testEveryMissingPrerequisite(): void
	{
		config(['features.v8' => false, 'mail.from.address' => null]);
		$this->requirePro(Status::SUPPORTER_EDITION);

		$result = $this->runCheck();

		self::assertCount(1, $result);
		self::assertEquals([MagicLinkLoginCheck::V8_DETAIL, MagicLinkLoginCheck::PRO_DETAIL, MagicLinkLoginCheck::MAIL_DETAIL], $result[0]->details);
	}

	/**
	 * @return DiagnosticData[]
	 */
	private function runCheck(): array
	{
		$data = [];

		return resolve(MagicLinkLoginCheck::class)->handle($data, fn (array $data): array => $data);
	}
}
