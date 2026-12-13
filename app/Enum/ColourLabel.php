<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Colour label of a photo within one album (`photo_album.colour_label`).
 *
 * `NULL` in the column means no label (Feature 129, FR-129-03). Purple was
 * added by Feature 132 (FR-132-17, ADR-132-01).
 */
enum ColourLabel: string
{
	case RED = 'red';
	case YELLOW = 'yellow';
	case GREEN = 'green';
	case BLUE = 'blue';
	case PURPLE = 'purple';

	/**
	 * Maps an `xmp:Label` onto a colour label (Feature 132, FR-132-04).
	 *
	 * Lightroom writes the *name* of the label, in the language of its
	 * interface. The label is trimmed and compared case-insensitively with
	 * Lychee's own name of each colour in every locale it ships, so a new
	 * language takes part as soon as it is translated; anything else gives
	 * `null`.
	 */
	public static function fromXmpLabel(string $label): ?self
	{
		$name = mb_strtolower(trim($label));
		if ($name === '') {
			return null;
		}

		foreach (self::cases() as $colour) {
			if (in_array($name, self::namesOf($colour), true)) {
				return $colour;
			}
		}

		return null;
	}

	/**
	 * Lychee's name of the colour (`gallery.filter.colour_<colour>`) in every
	 * locale it ships, lower case.
	 *
	 * @return string[]
	 */
	private static function namesOf(self $colour): array
	{
		/** @var string[] $locales */
		$locales = array_filter(config()->array('app.supported_locale'), fn (string $entry): bool => !str_contains($entry, '.'));

		return array_map(
			fn (string $locale): string => mb_strtolower(trim((string) __('gallery.filter.colour_' . $colour->value, [], $locale))),
			array_values($locales),
		);
	}
}
