<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Middleware;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Small update of the database to avoid sneaky people setting all the levels to 0 and thus skipping some checks...
 */
class ConfigIntegrity
{
	public const SE_FIELDS = [
		'default_user_quota',
		'disable_small_download',
		'disable_small2x_download',
		'disable_medium_download',
		'disable_medium2x_download',
		'timeline_photos_granularity',
		'timeline_albums_granularity',
		'timeline_left_border_enabled',
		'timeline_lens_height',
		'timeline_lens_falloff',
		'timeline_lens_magnification',
		'timeline_photo_date_format_year',
		'timeline_photo_date_format_month',
		'timeline_photo_date_format_day',
		'timeline_photo_date_format_hour',
		'timeline_photo_date_format_hour_multi_day',
		'timeline_album_date_format_year',
		'timeline_album_date_format_month',
		'timeline_album_date_format_day',
		'timeline_quick_access_date_format_year',
		'timeline_quick_access_date_format_month',
		'timeline_quick_access_date_format_day',
		'timeline_quick_access_date_format_hour',
		'date_scrubber_format_year',
		'date_scrubber_format_month',
		'date_scrubber_format_hour',
		'number_albums_per_row_mobile',
		'client_side_favourite_enabled',
		'extract_zip_on_upload',
		'photo_thumb_tags_enabled',
		'cache_ttl',
		'secure_image_link_enabled',
		'exif_disabled_for_all',
		'file_name_hidden',
		'low_number_of_shoots_per_day',
		'medium_number_of_shoots_per_day',
		'high_number_of_shoots_per_day',
		'insights_public',
		'metrics_enabled',
		'metrics_logged_in_users_enabed',
		'metrics_access',
		'watermark_enabled',
		'watermark_photo_id',
		'watermark_random_path',
		'watermark_public',
		'watermark_logged_in_users_enabled',
		'watermark_original',
		'watermark_size',
		'watermark_opacity',
		'watermark_position',
		'watermark_shift_type',
		'watermark_shift_x',
		'watermark_shift_x_direction',
		'watermark_shift_y',
		'watermark_shift_y_direction',
		'watermark_optout_disabled',
		'watermark_auto_color',
		'watermark_photo_id_dark',
		'watermark_dark_threshold',
		'live_metrics_enabled',
		'live_metrics_access',
		'live_metrics_max_time',
		'live_metrics_result_limit',
		'live_metrics_cleanup',
		'enable_colour_extractions',
		'colour_extraction_driver',
		'renamer_enabled',
		'renamer_enforced',
		'renamer_enforced_before',
		'renamer_enforced_after',
		'renamer_photo_title_enabled',
		'renamer_album_title_enabled',
		'flow_strategy',
		'flow_compact_mode_enabled',
		'flow_include_sub_albums',
		'flow_include_photos_from_children',
		'flow_open_album_on_click',
		'flow_display_open_album_button',
		'flow_highlight_first_picture',
		'flow_min_max_enabled',
		'flow_display_statistics',
		'flow_image_header_enabled',
		'flow_image_header_cover',
		'flow_image_header_height',
		'flow_carousel_enabled',
		'flow_carousel_height',
		'date_format_flow_published',
		'date_format_flow_min_max',
		'rating_public',
		'rating_show_only_when_user_rated',
		'rating_photo_view_mode',
		'rating_show_avg_in_photo_view',
		'rating_album_view_mode',
		'enable_best_pictures',
		'best_pictures_count',
		'enable_my_best_pictures',
		'my_best_pictures_count',
		'contact_form_enabled',
		'contact_form_security_question',
		'contact_form_security_answer',
		'contact_form_custom_consent_required',
		'contact_form_enabled_on_gallery',
		'contact_form_enabled_on_album',
		'contact_form_enabled_for_logged_in',
		'guest_upload_trust_level',
		'ai_vision_nsfw_enabled',
		'ai_vision_nsfw_preset',
		'ai_vision_nsfw_check_block_action',
		'ai_vision_nsfw_monitor_block_action',
		'ai_vision_nsfw_trust_but_verify_block_action',
		'ai_vision_nsfw_trust_block_action',
		'ai_vision_nsfw_sensitive_album_action',
		'ai_vision_nsfw_sensitive_no_album_action',
		'ai_vision_nsfw_scan_trusted_users',
		'ai_vision_nsfw_monitor_hide_on_scan',
		'ai_vision_nsfw_trust_but_verify_hide_on_scan',
		'ai_vision_nsfw_trust_hide_on_scan',
		'moderation_history_log_nsfw_holds',
		// Feature 126: auto-resize of originals
		'auto_resize_original_enabled',
		'auto_resize_original_max_long_edge',
		'auto_resize_original_max_short_edge',
		'auto_resize_original_update_checksum',
		'auto_resize_original_existing_enabled',
		// Feature 128: birthdates and ages of people
		'ai_vision_face_birthdate_display_enabled',
		'ai_vision_face_age_display_enabled',
		// Feature 132: who sees and exports Lightroom edits
		'lightroom_enabled',
		'lightroom_visibility',
		'lightroom_preset_export',
		// Feature 134: versions of re-uploaded photos (SE, Q-134-06 B)
		'photo_versioning_enabled',
	];

	public const PRO_FIELDS = [
		'webshop_enabled',
		'webshop_currency',
		'webshop_default_description',
		'webshop_allow_guest_checkout',
		'webshop_terms_url',
		'webshop_privacy_url',
		'webshop_default_price_cents',
		'webshop_default_license',
		'webshop_default_size',
		'webshop_offline',
		'webshop_lycheeorg_disclaimer_enabled',
		'webshop_auto_fulfill_enabled',
		'webshop_manual_fulfill_enabled',
		'contact_form_custom_consent_text',
		'contact_form_custom_privacy_url',
		'contact_form_custom_submit_button_text',
		'album_enhanced_display_enabled',
		'album_header_size',
		'album_header_landing_title_enabled',
		'contact_form_header',
		'contact_form_headline',
		'contact_form_contact_method',
		'contact_form_message_label',
		'contact_form_message_answer',
		'contact_form_thank_you_message',
		// Feature 130: sign in with a link sent by email
		'magic_link_enabled',
		'magic_link_lifetime',
		// Feature 129: culling settings, Pro to change (Q-129-34), and the culling switch (Q-129-41)
		'culling_enabled',
		'culling_visibility',
		'highlight_visibility',
		'rejected_photos_visibility',
		// Feature 133: album comments (FR-133-02)
		'comments_enabled',
		'comments_default',
		'comments_guest_enabled',
		'comments_guest_default',
	];

	/**
	 * Handle an incoming request.
	 *
	 * @param \Closure(Request): (Response|RedirectResponse) $next
	 *
	 * @return Response|RedirectResponse
	 */
	public function handle(Request $request, \Closure $next)
	{
		try {
			DB::table('configs')->whereIn('key', self::SE_FIELDS)->update(['level' => 1]);
			DB::table('configs')->whereIn('key', self::PRO_FIELDS)->update(['level' => 2]);
		} catch (\Exception) {
			// Do nothing: we are not installed yet, so we fail silently.
		}

		return $next($request);
	}
}