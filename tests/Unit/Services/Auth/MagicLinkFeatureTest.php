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

namespace Tests\Unit\Services\Auth;

use App\Models\Configs;
use App\Services\Auth\MagicLinkFeature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LycheeVerify\Contract\Status;
use Tests\AbstractTestCase;
use Tests\Traits\ConfiguresMagicLink;

/**
 * Feature 130, FR-130-01, S-130-06: the feature is active only with v8, Pro,
 * the setting on and a mail configuration.
 */
class MagicLinkFeatureTest extends AbstractTestCase
{
	use DatabaseTransactions;
	use ConfiguresMagicLink;

	public function setUp(): void
	{
		parent::setUp();
		$this->configureMagicLink();
	}

	public function tearDown(): void
	{
		$this->resetPro();
		parent::tearDown();
	}

	public function testActiveWithEveryPrerequisite(): void
	{
		$feature = resolve(MagicLinkFeature::class);

		self::assertTrue($feature->isActive());
		self::assertSame([], $feature->unmetPrerequisites());
	}

	public function testInactiveWithSettingOff(): void
	{
		Configs::set('magic_link_enabled', '0');

		$feature = resolve(MagicLinkFeature::class);

		self::assertFalse($feature->isActive());
		self::assertSame([], $feature->unmetPrerequisites());
	}

	public function testInactiveWithoutV8(): void
	{
		config(['features.v8' => false]);

		$feature = resolve(MagicLinkFeature::class);

		self::assertFalse($feature->isActive());
		self::assertSame([MagicLinkFeature::NEEDS_V8], $feature->unmetPrerequisites());
	}

	public function testInactiveWithSupporterEdition(): void
	{
		$this->requirePro(Status::SUPPORTER_EDITION);

		$feature = resolve(MagicLinkFeature::class);

		self::assertFalse($feature->isActive());
		self::assertSame([MagicLinkFeature::NEEDS_PRO], $feature->unmetPrerequisites());
	}

	public function testInactiveWithFreeEdition(): void
	{
		$this->requirePro(Status::FREE_EDITION);

		self::assertFalse(resolve(MagicLinkFeature::class)->isActive());
	}

	public function testInactiveWithoutMail(): void
	{
		config(['mail.mailers.smtp.host' => null]);

		$feature = resolve(MagicLinkFeature::class);

		self::assertFalse($feature->isActive());
		self::assertSame([MagicLinkFeature::NEEDS_MAIL], $feature->unmetPrerequisites());
	}

	public function testLifetimeInSeconds(): void
	{
		Configs::set('magic_link_lifetime', '7');

		self::assertSame(420, resolve(MagicLinkFeature::class)->lifetimeInSeconds());
	}
}
