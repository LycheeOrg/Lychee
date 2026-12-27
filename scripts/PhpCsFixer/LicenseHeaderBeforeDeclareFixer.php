<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace Scripts\PhpCsFixer;

use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;

/**
 * Rector's SafeDeclareStrictTypesRector inserts `declare(strict_types=1);` right after
 * the opening tag, above the license header, because the header is attached to the
 * first statement of the file.
 *
 * This fixer moves the license header back above the declare statement,
 * which is the file header order of PSR-12 and the one used across Lychee.
 */
final class LicenseHeaderBeforeDeclareFixer implements FixerInterface
{
	public const string NAME = 'Lychee/license_header_before_declare';
	private const string LICENSE_MARKER = 'SPDX-License-Identifier';
	private const string BLANK_LINE = "\n\n";

	public function getName(): string
	{
		return self::NAME;
	}

	public function getDefinition(): FixerDefinitionInterface
	{
		return new FixerDefinition(
			'The license header must be placed before the `declare` statement.',
			[new CodeSample("<?php\n\ndeclare(strict_types=1);\n\n/**\n * SPDX-License-Identifier: MIT\n */\n\nnamespace App;\n")],
		);
	}

	/**
	 * @param Tokens<Token> $tokens
	 */
	public function isCandidate(Tokens $tokens): bool
	{
		return $tokens->isAllTokenKindsFound([T_OPEN_TAG, T_DECLARE, T_DOC_COMMENT]);
	}

	public function isRisky(): bool
	{
		return false;
	}

	/**
	 * Must run before BlankLineAfterOpeningTagFixer (1), NoExtraBlankLinesFixer (-20)
	 * and BlankLinesBeforeNamespaceFixer (-31), which tidy the blank lines around the moved header.
	 */
	public function getPriority(): int
	{
		return 2;
	}

	public function supports(\SplFileInfo $file): bool
	{
		return true;
	}

	/**
	 * @param Tokens<Token> $tokens
	 */
	public function fix(\SplFileInfo $file, Tokens $tokens): void
	{
		$declare_index = $this->findLeadingDeclare($tokens);
		$semicolon_index = $declare_index === null ? null : $this->findDeclareEnd($tokens, $declare_index);
		$header_index = $semicolon_index === null ? null : $tokens->getNextNonWhitespace($semicolon_index);
		if ($declare_index === null || $semicolon_index === null || !$this->isMovableLicenseHeader($tokens, $header_index)) {
			return;
		}

		$header = $tokens[$header_index];

		// Work from the end of the file to the start so that every index stays valid.
		$tokens->ensureWhitespaceAtIndex($header_index + 1, 0, self::BLANK_LINE);
		$tokens->clearRange($semicolon_index + 1, $header_index);
		$tokens->insertAt($declare_index, [$header, new Token([T_WHITESPACE, self::BLANK_LINE])]);
	}

	/**
	 * Index of the `declare` placed right after the opening tag, null when the file does not start that way.
	 *
	 * @param Tokens<Token> $tokens
	 */
	private function findLeadingDeclare(Tokens $tokens): ?int
	{
		$index = $tokens[0]->isGivenKind(T_OPEN_TAG) ? $tokens->getNextNonWhitespace(0) : null;

		return $index !== null && $tokens[$index]->isGivenKind(T_DECLARE) ? $index : null;
	}

	/**
	 * Index of the semicolon closing a `declare(...);` statement, null for a block declare.
	 *
	 * @param Tokens<Token> $tokens
	 */
	private function findDeclareEnd(Tokens $tokens, int $declare_index): ?int
	{
		$open_index = $tokens->getNextTokenOfKind($declare_index, ['(']);
		$close_index = $open_index === null ? null : $tokens->findBlockEnd(Tokens::BLOCK_TYPE_PARENTHESIS, $open_index);
		$semicolon_index = $close_index === null ? null : $tokens->getNextMeaningfulToken($close_index);

		return $semicolon_index !== null && $tokens[$semicolon_index]->equals(';') ? $semicolon_index : null;
	}

	/**
	 * The license header is a docblock containing the SPDX marker, followed by more code.
	 *
	 * @phpstan-assert-if-true int $index
	 *
	 * @param Tokens<Token> $tokens
	 */
	private function isMovableLicenseHeader(Tokens $tokens, ?int $index): bool
	{
		return $index !== null &&
			$tokens[$index]->isGivenKind(T_DOC_COMMENT) &&
			str_contains($tokens[$index]->getContent(), self::LICENSE_MARKER) &&
			$tokens->getNextMeaningfulToken($index) !== null;
	}
}
