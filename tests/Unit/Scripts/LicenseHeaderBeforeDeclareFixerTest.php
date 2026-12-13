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

namespace Tests\Unit\Scripts;

use PhpCsFixer\Tokenizer\Tokens;
use PHPUnit\Framework\Attributes\DataProvider;
use Scripts\PhpCsFixer\LicenseHeaderBeforeDeclareFixer;
use Tests\AbstractTestCase;

class LicenseHeaderBeforeDeclareFixerTest extends AbstractTestCase
{
	private const HEADER = "/**\n * SPDX-License-Identifier: MIT\n * Copyright (c) 2017-2018 Tobias Reich\n * Copyright (c) 2018-2026 LycheeOrg.\n */";
	private const DECLARE = 'declare(strict_types=1);';

	/**
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function provideFixCases(): array
	{
		$expected = "<?php\n\n" . self::HEADER . "\n\n" . self::DECLARE . "\n\nnamespace App\\Enum;\n\nenum Foo {}\n";

		return [
			'formatted rector output' => [
				"<?php\n\n" . self::DECLARE . "\n\n" . self::HEADER . "\n\nnamespace App\\Enum;\n\nenum Foo {}\n",
				$expected,
			],
			'raw rector output without blank line before namespace' => [
				"<?php\n\n" . self::DECLARE . "\n\n" . self::HEADER . "\nnamespace App\\Enum;\n\nenum Foo {}\n",
				$expected,
			],
			'file without namespace' => [
				"<?php\n\n" . self::DECLARE . "\n\n" . self::HEADER . "\n\ninclude_once 'foo.php';\n",
				"<?php\n\n" . self::HEADER . "\n\n" . self::DECLARE . "\n\ninclude_once 'foo.php';\n",
			],
		];
	}

	/**
	 * @return array<string,array{0:string}>
	 */
	public static function provideNoFixCases(): array
	{
		return [
			'header already before declare' => ["<?php\n\n" . self::HEADER . "\n\n" . self::DECLARE . "\n\nnamespace App;\n"],
			'no declare' => ["<?php\n\n" . self::HEADER . "\n\nnamespace App;\n"],
			'class docblock after declare' => ["<?php\n\n" . self::DECLARE . "\n\n/**\n * A class.\n */\nclass Foo {}\n"],
			'block declare' => ["<?php\n\ndeclare(ticks=1) {\n\t" . self::HEADER . "\n\techo 1;\n}\n"],
			'comment before declare' => ["<?php\n\n// note\n" . self::DECLARE . "\n\n" . self::HEADER . "\n\nnamespace App;\n"],
			'header at end of file' => ["<?php\n\n" . self::DECLARE . "\n\n" . self::HEADER . "\n"],
		];
	}

	#[DataProvider('provideFixCases')]
	public function testMovesLicenseHeaderBeforeDeclare(string $input, string $expected): void
	{
		self::assertSame($expected, $this->applyFixer($input));
		self::assertSame($expected, $this->applyFixer($expected), 'Fixer must be idempotent.');
	}

	#[DataProvider('provideNoFixCases')]
	public function testLeavesOtherFilesUntouched(string $input): void
	{
		self::assertSame($input, $this->applyFixer($input));
	}

	private function applyFixer(string $code): string
	{
		$fixer = new LicenseHeaderBeforeDeclareFixer();
		$tokens = Tokens::fromCode($code);
		if ($fixer->isCandidate($tokens)) {
			$fixer->fix(new \SplFileInfo(__FILE__), $tokens);
		}

		return $tokens->generateCode();
	}
}
