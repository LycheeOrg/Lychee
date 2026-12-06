<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Search;

use App\DTO\Search\OperatorSplit;
use App\DTO\Search\SearchToken;
use App\Enum\SearchModifier;
use Illuminate\Validation\ValidationException;
use function Safe\preg_match;
use function Safe\preg_match_all;

/**
 * Stateless parser that converts a raw (decoded) query string into an array
 * of {@link SearchToken} DTOs.
 *
 * No DB access is performed here.  Colour-name resolution and authentication
 * checks are deferred to the respective strategies.
 *
 * Grammar (simplified):
 *   query       = token ( WS token )*
 *   token       = modifier ":" sub_token | plain_term
 *   sub_token   = sub_modifier ":" op value   # rating only
 *               | op value
 *               | value
 *   op          = ">" | ">=" | "<" | "<=" | "="
 *   modifier    = one of {@link SearchModifier}
 *   sub_modifier = "avg" | "own"
 */
class SearchTokenParser
{
	/**
	 * Parse a raw decoded query string into search tokens.
	 *
	 * @param string $raw            the query string after base64-decode; not LIKE-escaped
	 * @param bool   $culling_tokens whether `label:` and `cull:` are modifiers (Pro, Feature 129, FR-129-17);
	 *                               otherwise such a token is plain text, whatever its value
	 *
	 * @return SearchToken[]
	 *
	 * @throws ValidationException when a token is syntactically invalid
	 */
	public static function parse(string $raw, bool $culling_tokens = false): array
	{
		$raw = trim($raw);
		if ($raw === '') {
			return [];
		}

		// Split by spaces but keep quoted strings together.
		preg_match_all('/"[^"]*"|\S+/', $raw, $matches);
		$parts = array_map(fn ($t) => trim($t, '"'), $matches[0]);

		return array_map(fn ($part) => self::parseToken($part, $culling_tokens), $parts);
	}

	/**
	 * Parse a single whitespace-delimited token.
	 *
	 * @throws ValidationException
	 */
	private static function parseToken(string $part, bool $culling_tokens): SearchToken
	{
		$colon_pos = strpos($part, ':');

		// No colon → plain text token.
		if ($colon_pos === false) {
			$is_prefix = str_ends_with($part, '*');
			$value = $is_prefix ? substr($part, 0, -1) : $part;

			return new SearchToken(null, null, null, $value, $is_prefix);
		}

		$modifier = SearchModifier::tryFrom(strtolower(substr($part, 0, $colon_pos)));
		$rest = substr($part, $colon_pos + 1);

		// Unknown modifier, or a culling modifier without Pro → treat the
		// whole string as a plain-text term.
		if ($modifier === null || (!$culling_tokens && in_array($modifier, [SearchModifier::LABEL, SearchModifier::CULL], true))) {
			return new SearchToken(null, null, null, $part, false);
		}

		if ($rest === '') {
			throw ValidationException::withMessages(['term' => "Modifier '{$modifier->value}:' requires a value."]);
		}

		if ($modifier === SearchModifier::RATING) {
			return self::parseRatingToken($rest);
		}

		// Extract leading operator.
		$split = self::extractOperator($rest);
		$value_rest = $split->value;

		// Detect trailing *
		$is_prefix = false;
		if (str_ends_with($value_rest, '*')) {
			$is_prefix = true;
			$value_rest = substr($value_rest, 0, -1);
			if ($value_rest === '') {
				throw ValidationException::withMessages(['term' => "Modifier '{$modifier->value}:*' requires a non-empty prefix before '*'."]);
			}
		}

		// Validate blank value after stripping operator/wildcard.
		if ($value_rest === '') {
			throw ValidationException::withMessages(['term' => "Modifier '{$modifier->value}:' requires a non-empty value."]);
		}

		self::validateModifierValue($modifier, $split->operator, $value_rest);

		return new SearchToken($modifier, null, $split->operator, $value_rest, $is_prefix);
	}

	/**
	 * Parse the portion of a `rating:` token after the first colon.
	 * Expected format: `sub_modifier:op:value`, e.g. `avg:>=4` or `own:>=3`.
	 *
	 * @throws ValidationException
	 */
	private static function parseRatingToken(string $rest): SearchToken
	{
		$colon_pos = strpos($rest, ':');
		if ($colon_pos === false) {
			throw ValidationException::withMessages(['term' => 'Invalid rating token. Expected format: rating:avg:>=4 or rating:own:>=3.']);
		}

		$sub_modifier = strtolower(substr($rest, 0, $colon_pos));
		if (!in_array($sub_modifier, ['avg', 'own'], true)) {
			throw ValidationException::withMessages(['term' => "Invalid rating sub-modifier '{$sub_modifier}'. Use 'avg' or 'own'."]);
		}

		$split = self::extractOperator(substr($rest, $colon_pos + 1));

		if ($split->operator === null) {
			throw ValidationException::withMessages(['term' => 'Invalid rating token. An operator (<, <=, >, >=, =) is required before the value.']);
		}

		if ($split->value === '' || !ctype_digit($split->value)) {
			throw ValidationException::withMessages(['term' => "Invalid rating value '{$split->value}'. Expected a non-negative integer."]);
		}

		return new SearchToken(SearchModifier::RATING, $sub_modifier, $split->operator, $split->value, false);
	}

	/**
	 * Try to strip a leading comparison operator from the string.
	 * Two-character operators are tried first so that `<=` is not read as `<`.
	 */
	private static function extractOperator(string $str): OperatorSplit
	{
		foreach (['<=', '>=', '<', '>', '='] as $operator) {
			if (str_starts_with($str, $operator)) {
				return new OperatorSplit($operator, substr($str, strlen($operator)));
			}
		}

		return new OperatorSplit(null, $str);
	}

	/**
	 * Run modifier-specific validation on the parsed value.
	 *
	 * @throws ValidationException
	 */
	private static function validateModifierValue(SearchModifier $modifier, ?string $operator, string $value): void
	{
		match ($modifier) {
			SearchModifier::DATE => self::validateDate($value),
			SearchModifier::RATIO => self::validateRatio($operator, $value),
			SearchModifier::COLOR, SearchModifier::COLOUR => self::validateColour($value),
			default => null,
		};
	}

	/**
	 * @throws ValidationException
	 */
	private static function validateDate(string $value): void
	{
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 0) {
			throw ValidationException::withMessages(['term' => "Invalid date '{$value}'. Expected format: YYYY-MM-DD."]);
		}

		$parts = explode('-', $value);
		if (!checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
			throw ValidationException::withMessages(['term' => "Invalid calendar date '{$value}'."]);
		}
	}

	/**
	 * @throws ValidationException
	 */
	private static function validateRatio(?string $operator, string $value): void
	{
		// Named bucket is only valid without an operator.
		if ($operator === null && in_array($value, ['landscape', 'portrait', 'square'], true)) {
			return;
		}

		// Numeric comparison requires an operator and a positive float.
		if ($operator !== null) {
			if (!is_numeric($value) || (float) $value <= 0) {
				throw ValidationException::withMessages(['term' => "Invalid ratio value '{$value}'. Expected a positive number."]);
			}

			return;
		}

		throw ValidationException::withMessages(['term' => "Invalid ratio '{$value}'. Use 'landscape', 'portrait', 'square', or an operator+number like ratio:>1.5."]);
	}

	/**
	 * Validates a colour value.  Hex strings are validated strictly;
	 * plain words are passed through (resolved in ColourStrategy).
	 *
	 * @throws ValidationException
	 */
	private static function validateColour(string $value): void
	{
		if (str_starts_with($value, '#') && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 0) {
			throw ValidationException::withMessages(['term' => "Invalid colour hex '{$value}'. Expected format: #rrggbb."]);
		}
	}
}
