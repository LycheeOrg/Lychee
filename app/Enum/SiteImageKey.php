<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Enum;

use App\Enum\Traits\DecorateBackedEnum;

/**
 * The settings which can hold a site image marker (`site:<name>`).
 */
enum SiteImageKey: string
{
	use DecorateBackedEnum;

	case WATERMARK = 'watermark_photo_id';
	case WATERMARK_DARK = 'watermark_photo_id_dark';
	case SITE_LOGO = 'site_logo';
	case LANDING_LOGO = 'landing_logo';
	case LANDING_HEADER_LOGO = 'landing_header_logo';
	case LANDING_BACKGROUND_LANDSCAPE = 'landing_background_landscape';
	case LANDING_BACKGROUND_PORTRAIT = 'landing_background_portrait';
	case SM_CARD_IMAGE = 'sm_card_image_url';
}
