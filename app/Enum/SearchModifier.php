<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Enum SearchModifier.
 *
 * The modifier keywords of the search grammar (`modifier:value`), see
 * {@link \App\Actions\Search\SearchTokenParser}. A token whose keyword is not
 * one of them is a plain-text term.
 *
 * `color` and `colour` are both kept so a token keeps the spelling it was
 * written with.
 */
enum SearchModifier: string
{
	case TITLE = 'title';
	case DESCRIPTION = 'description';
	case LOCATION = 'location';
	case TAG = 'tag';
	case DATE = 'date';
	case TYPE = 'type';
	case RATIO = 'ratio';
	case COLOR = 'color';
	case COLOUR = 'colour';
	case MAKE = 'make';
	case LENS = 'lens';
	case APERTURE = 'aperture';
	case ISO = 'iso';
	case SHUTTER = 'shutter';
	case FOCAL = 'focal';
	case MODEL = 'model';
	case RATING = 'rating';
	// Feature 129, FR-129-17: culling values, Pro only.
	case LABEL = 'label';
	case CULL = 'cull';
}
