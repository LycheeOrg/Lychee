<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace App\Http\Resources\GalleryConfigs;

use App\Assets\Features;
use App\Enum\AlbumDecorationOrientation;
use App\Enum\AlbumDecorationType;
use App\Enum\AlbumHeaderSize;
use App\Enum\AlbumLayoutType;
use App\Enum\C2paAccess;
use App\Enum\DateOrderingType;
use App\Enum\DefaultAlbumProtectionType;
use App\Enum\FacePermissionMode;
use App\Enum\FlowStrategy;
use App\Enum\ImageOverlayType;
use App\Enum\LightroomAccess;
use App\Enum\PaginationMode;
use App\Enum\PhotoClickAction;
use App\Enum\PhotoThumbInfoType;
use App\Enum\SmallLargeType;
use App\Enum\ThumbAlbumSubtitleType;
use App\Enum\VisibilityType;
use App\Providers\AuthServiceProvider;
use App\Rules\DescriptionRule;
use App\Services\Auth\MagicLinkSigner;
use App\Services\GalleryLockState;
use App\Services\SiteImages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use LycheeVerify\Verify;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript()]
class InitConfig extends Data
{
	// ! This will make the error on http requests or front-end being displayed very visibly.
	public bool $is_debug_enabled;

	// NSFW settings
	public bool $are_nsfw_visible;
	public bool $is_nsfw_background_blurred;
	public string $nsfw_banner_override;
	public bool $is_nsfw_banner_backdrop_blurred;

	// Keybinding help popup
	public bool $show_keybinding_help_popup;

	// Image overlay settings
	public ImageOverlayType $image_overlay_type;
	public bool $can_rotate;
	public bool $can_autoplay;
	public bool $is_video_loop_enabled;
	public bool $is_photo_viewer_highest_quality_enabled;
	// Low quality image placeholders on v8 tiles (Feature 124, FR-124-08)
	public bool $is_low_quality_image_placeholder_enabled;
	public bool $is_exif_disabled;
	public bool $is_favourite_enabled;
	public SmallLargeType $photo_previous_next_size;
	public bool $is_details_links_enabled;
	public bool $is_desktop_dock_full_transparency_enabled;
	public bool $is_mobile_dock_full_transparency_enabled;
	public bool $is_photo_details_always_open;
	public bool $is_face_overlay_visible;
	public bool $is_face_recognition_enabled;
	public bool $is_nsfw_classifier_enabled;

	// Thumbs configuration
	public VisibilityType $display_thumb_album_overlay;
	public VisibilityType $display_thumb_photo_overlay;
	public ThumbAlbumSubtitleType $album_subtitle_type;
	public AlbumDecorationType $album_decoration;
	public AlbumDecorationOrientation $album_decoration_orientation;
	#[LiteralTypeScriptType('1|2|3')]
	public int $number_albums_per_row_mobile;
	// Feature 110 (FR-110-02): v8 album tile minimum width in CSS px.
	public int $album_thumb_min_width;
	// Feature 110 (FR-110-16): gap between v8 album tiles in CSS px from 768 px wide.
	public int $album_thumb_gap;
	public PhotoThumbInfoType $photo_thumb_info;
	public bool $is_photo_thumb_tags_enabled;
	public bool $is_rounded_corners_enabled;
	public bool $is_album_border_enabled;
	public bool $is_selection_border_enabled;
	public bool $is_selection_overlay_enabled;
	public bool $is_photo_ken_burns_on_hover;
	public int $photo_ken_burns_on_hover_scale;
	public int $photo_ken_burns_on_hover_duration;

	// Date formats applied client-side (PHP `date()` format strings)
	public string $date_format_album_thumb;
	public DateOrderingType $thumb_min_max_order;
	public string $date_format_photo_overlay;
	public string $date_format_sidebar_uploaded;
	public string $date_format_sidebar_taken_at;
	public string $date_scrubber_label_format;
	public string $date_scrubber_album_label_format;
	public string $date_scrubber_format_year;
	public string $date_scrubber_format_month;
	public string $date_scrubber_format_day;
	public string $date_scrubber_format_hour;

	// Album view mode
	public AlbumLayoutType $album_layout;

	// Download configuration
	public bool $is_raw_download_enabled;
	public bool $is_download_following_full_photo_access;
	public bool $is_thumb_download_enabled;
	public bool $is_thum2x_download_enabled;
	public bool $is_small_download_enabled;
	public bool $is_small2x_download_enabled;
	public bool $is_medium_download_enabled;
	public bool $is_medium2x_download_enabled;
	public bool $is_download_archive_chunked;

	// Clockwork
	public ?string $clockwork_url;

	// Log viewer (LOG_VIEWER_ENABLED): the menus link to it only when it is on.
	public bool $is_log_viewer_enabled;

	// Slideshow setting
	public int $slideshow_timeout;
	public bool $is_slideshow_enabled;

	// Timeline settings
	public bool $is_timeline_left_border_visible;
	public int $timeline_lens_height;
	public int $timeline_lens_falloff;
	public int $timeline_lens_magnification;

	// Flow settings (Feature 068, FR-068-14).
	public bool $is_flow_opt_in_strategy;

	// Site title & dropbox key if logged in as admin.
	public string $title;
	public string $site_logo;
	public string $dropbox_api_key;

	// Lychee SE is available.
	public bool $is_se_enabled;
	public bool $is_pro_enabled;
	// Lychee SE is not available, but preview is enabled.
	public bool $is_se_preview_enabled;
	// We hide the info about Lychee SE if the user is already a supporter
	// or if they asked to hide it (because we are nice :) ).
	public bool $is_se_info_hidden;
	public bool $is_se_expired;
	// Feature 132 (Q-132-18 A): who sees Lightroom edits; v8 applies it per photo in smart albums.
	public LightroomAccess $lightroom_visibility;
	// Feature 138 (FR-138-10): who sees Content Credentials; v8 applies it per photo in albums without an owner.
	public C2paAccess $c2pa_visibility;

	// Live Metrics settings
	public bool $is_live_metrics_enabled;

	// White Label settings
	public bool $is_white_label_enabled;

	public bool $is_basic_auth_enabled = true;
	public bool $is_webauthn_enabled = true;
	// User registration enabled
	public bool $is_registration_enabled;
	// The login field also accepts the email address of the account
	public bool $is_email_login_enabled;
	// Magic link login is active, and its lifetime in minutes (Feature 130, FR-130-01)
	public bool $is_magic_link_enabled;
	public int $magic_link_lifetime;

	// Gesture settings
	public bool $is_scroll_to_navigate_photos_enabled;
	public bool $is_swipe_vertically_to_go_back_enabled;
	public bool $disable_swipe_effect;
	public PhotoClickAction $photo_click_action;
	public bool $is_photo_minimap_enabled;
	public bool $is_photo_minimap_enabled_mobile;
	public int $photo_minimap_idle_opacity;
	public int $photo_minimap_idle_opacity_mobile;
	public int $photo_minimap_fade_delay;

	// Feature 131 (FR-131-09): coordinates shown to this viewer, so the edit forms show the GPS row.
	public bool $is_gps_coordinate_display_enabled;

	// Rating settings
	public bool $is_rating_show_avg_in_details_enabled;
	public bool $is_rating_show_avg_in_photo_view_enabled;
	public VisibilityType $rating_photo_view_mode;
	public bool $is_rating_show_avg_in_album_view_enabled;
	public VisibilityType $rating_album_view_mode;

	// Embed
	public bool $is_embed_enabled = true;

	// Gallery password
	public bool $is_gallery_locked = false;

	// Photo Share Card
	public bool $is_photo_share_card_enabled = true;
	public string $site_owner;

	// Homepage
	public string $default_homepage;
	public bool $is_timeline_page_enabled = false;
	// Public insights page (Feature 135, FR-135-05).
	public bool $is_insights_public_enabled = false;
	public bool $is_contact_form_enabled = false;
	public bool $is_contact_form_enabled_on_gallery = false;
	public bool $is_contact_form_enabled_on_album = false;

	// Pagination settings
	public PaginationMode $photos_pagination_mode;
	public PaginationMode $albums_pagination_mode;
	public int $photos_per_page;
	public int $albums_per_page;
	public int $photos_infinite_scroll_threshold;
	public int $albums_infinite_scroll_threshold;

	// Album settings
	public DefaultAlbumProtectionType $default_album_protection;
	public bool $expert_album_settings;
	// Feature 129, FR-129-21: culling and colour labels on; setting them also needs Pro.
	public bool $is_culling_enabled;
	// Feature 133, FR-133-03: Pro with comments on, so v8 shows the album toggle.
	public bool $is_comments_enabled;
	// Feature 133, Q-133-13 A: guest comments on too, so v8 shows the album's guest choice.
	public bool $is_guest_comments_enabled;

	// Enhanced Album Display
	public bool $is_album_enhanced_display_enabled;
	public AlbumHeaderSize $album_header_size;
	public bool $is_album_header_landing_title_enabled;

	public bool $use_admin_dashboard;
	public bool $is_person_album_enabled;

	// Flags visibility settings
	public bool $is_cover_id_flag_enabled;
	public bool $is_header_id_flag_enabled;
	public bool $is_highlighted_flag_enabled;
	public bool $is_validated_flag_enabled;
	public bool $is_smart_album_flags_enabled;
	public bool $is_album_flags_enabled;
	public bool $is_public_hidden_flag_enabled;
	public bool $is_public_visible_flag_enabled;
	public bool $is_password_flag_enabled;
	public bool $is_sensitive_flag_enabled;

	// Limit enforced by DescriptionRule, shown by the v8 description counter.
	public int $description_max_length;

	public function __construct()
	{
		// Debug mode
		$this->is_debug_enabled = config('app.debug');

		// NSFW settings
		$this->are_nsfw_visible = request()->configs()->getValueAsBool('nsfw_visible');
		$this->is_nsfw_background_blurred = request()->configs()->getValueAsBool('nsfw_blur'); // blur the thumbnails
		$this->nsfw_banner_override = request()->configs()->getValueAsString('nsfw_banner_override'); // override the banner text.
		$this->is_nsfw_banner_backdrop_blurred = request()->configs()->getValueAsBool('nsfw_banner_blur_backdrop'); // blur the backdrop of the warning banner.

		// keybinding help popup
		$this->show_keybinding_help_popup = request()->configs()->getValueAsBool('show_keybinding_help_popup');

		// Image overlay settings
		$this->image_overlay_type = request()->configs()->getValueAsEnum('image_overlay_type', ImageOverlayType::class);
		$this->can_rotate = request()->configs()->getValueAsBool('editor_enabled');
		$this->can_autoplay = request()->configs()->getValueAsBool('autoplay_enabled');
		$this->is_video_loop_enabled = request()->configs()->getValueAsBool('video_loop_enabled');
		$this->is_photo_viewer_highest_quality_enabled = request()->configs()->getValueAsBool('photo_viewer_highest_quality_enabled');
		$this->is_low_quality_image_placeholder_enabled = request()->configs()->getValueAsBool('low_quality_image_placeholder');
		$this->is_exif_disabled = request()->configs()->getValueAsBool('exif_disabled_for_all');
		$this->is_favourite_enabled = request()->configs()->getValueAsBool('client_side_favourite_enabled');
		$this->photo_previous_next_size = request()->configs()->getValueAsEnum('photo_previous_next_size', SmallLargeType::class);
		$this->is_details_links_enabled = false;
		if (request()->configs()->getValueAsBool('details_links_enabled')) {
			$this->is_details_links_enabled = !Auth::guest() || request()->configs()->getValueAsBool('details_links_public');
		}
		$this->is_desktop_dock_full_transparency_enabled = request()->configs()->getValueAsBool('desktop_dock_full_transparency_enabled');
		$this->is_mobile_dock_full_transparency_enabled = request()->configs()->getValueAsBool('mobile_dock_full_transparency_enabled');
		$this->is_photo_details_always_open = request()->configs()->getValueAsBool('enable_photo_details_always_open');
		$this->is_face_overlay_visible = request()->configs()->getValueAsString('ai_vision_face_overlay_default_visibility') === 'visible';
		$this->is_face_recognition_enabled = $this->isFaceRecognitionEnabled();
		$this->is_nsfw_classifier_enabled = $this->isNsfwClassifierEnabled();

		// Thumbs configuration
		$this->display_thumb_album_overlay = request()->configs()->getValueAsEnum('display_thumb_album_overlay', VisibilityType::class);
		$this->display_thumb_photo_overlay = request()->configs()->getValueAsEnum('display_thumb_photo_overlay', VisibilityType::class);
		$this->album_subtitle_type = request()->configs()->getValueAsEnum('album_subtitle_type', ThumbAlbumSubtitleType::class);
		$this->album_decoration = request()->configs()->getValueAsEnum('album_decoration', AlbumDecorationType::class);
		$this->album_decoration_orientation = request()->configs()->getValueAsEnum('album_decoration_orientation', AlbumDecorationOrientation::class);
		$this->number_albums_per_row_mobile = request()->configs()->getValueAsInt('number_albums_per_row_mobile');
		$this->album_thumb_min_width = request()->configs()->getValueAsInt('album_thumb_min_width');
		$this->album_thumb_gap = request()->configs()->getValueAsInt('album_thumb_gap');
		$this->photo_thumb_info = request()->configs()->getValueAsEnum('photo_thumb_info', PhotoThumbInfoType::class);
		$this->is_photo_thumb_tags_enabled = request()->configs()->getValueAsBool('photo_thumb_tags_enabled');
		$this->is_rounded_corners_enabled = request()->configs()->getValueAsBool('rounded_corners_enabled');
		$this->is_album_border_enabled = request()->configs()->getValueAsBool('album_border_enabled');
		$this->is_selection_border_enabled = request()->configs()->getValueAsBool('selection_border_enabled');
		$this->is_selection_overlay_enabled = request()->configs()->getValueAsBool('selection_overlay_enabled');
		$this->is_photo_ken_burns_on_hover = request()->configs()->getValueAsBool('photo_ken_burns_on_hover_enabled');
		$this->photo_ken_burns_on_hover_scale = request()->configs()->getValueAsInt('photo_ken_burns_on_hover_scale');
		$this->photo_ken_burns_on_hover_duration = request()->configs()->getValueAsInt('photo_ken_burns_on_hover_duration');

		// Date formats applied client-side
		$this->date_format_album_thumb = request()->configs()->getValueAsString('date_format_album_thumb');
		$this->thumb_min_max_order = request()->configs()->getValueAsEnum('thumb_min_max_order', DateOrderingType::class);
		$this->date_format_photo_overlay = request()->configs()->getValueAsString('date_format_photo_overlay');
		$this->date_format_sidebar_uploaded = request()->configs()->getValueAsString('date_format_sidebar_uploaded');
		$this->date_format_sidebar_taken_at = request()->configs()->getValueAsString('date_format_sidebar_taken_at');
		$this->date_scrubber_label_format = request()->configs()->getValueAsString('timeline_photo_date_format_day');
		$this->date_scrubber_album_label_format = request()->configs()->getValueAsString('timeline_album_date_format_day');
		$this->date_scrubber_format_year = request()->configs()->getValueAsString('date_scrubber_format_year');
		$this->date_scrubber_format_month = request()->configs()->getValueAsString('date_scrubber_format_month');
		$this->date_scrubber_format_day = request()->configs()->getValueAsString('date_scrubber_format_day');
		$this->date_scrubber_format_hour = request()->configs()->getValueAsString('date_scrubber_format_hour');
		$this->album_layout = request()->configs()->getValueAsEnum('album_layout', AlbumLayoutType::class);

		// Download configuration
		$this->is_raw_download_enabled = request()->configs()->getValueAsBool('raw_download_enabled');
		$this->is_download_following_full_photo_access = request()->configs()->getValueAsBool('download_follows_full_photo_access');
		$this->is_thumb_download_enabled = request()->configs()->getValueAsBool('disable_thumb_download') === false;
		$this->is_thum2x_download_enabled = request()->configs()->getValueAsBool('disable_thumb2x_download') === false;
		$this->is_small_download_enabled = request()->configs()->getValueAsBool('disable_small_download') === false;
		$this->is_small2x_download_enabled = request()->configs()->getValueAsBool('disable_small2x_download') === false;
		$this->is_medium_download_enabled = request()->configs()->getValueAsBool('disable_medium_download') === false;
		$this->is_medium2x_download_enabled = request()->configs()->getValueAsBool('disable_medium2x_download') === false;
		$this->is_download_archive_chunked = request()->configs()->getValueAsBool('download_archive_chunked');

		// Clockwork
		$this->has_clockwork_in_menu();
		$this->is_log_viewer_enabled = Features::active('log-viewer');

		// Slideshow settings
		$this->slideshow_timeout = request()->configs()->getValueAsInt('slideshow_timeout');
		$this->is_slideshow_enabled = request()->configs()->getValueAsBool('slideshow_enabled');

		// Timeline settings
		$this->is_timeline_left_border_visible = request()->configs()->getValueAsBool('timeline_left_border_enabled');
		$this->timeline_lens_height = request()->configs()->getValueAsInt('timeline_lens_height');
		$this->timeline_lens_falloff = request()->configs()->getValueAsInt('timeline_lens_falloff');
		$this->timeline_lens_magnification = request()->configs()->getValueAsInt('timeline_lens_magnification');

		// Flow settings
		$this->is_flow_opt_in_strategy = request()->configs()->getValueAsBool('flow_enabled') &&
			request()->configs()->getValueAsEnum('flow_strategy', FlowStrategy::class) === FlowStrategy::OPT_IN;

		// Site title & dropbox key if logged in as admin.
		// dd(request()->config());
		$this->title = request()->configs()->getValueAsString('site_title');
		$this->site_logo = resolve(SiteImages::class)->url(request()->configs()->getValueAsString('site_logo'));
		$this->dropbox_api_key = Auth::user()?->may_administrate === true ? request()->configs()->getValueAsString('dropbox_key') : 'disabled';

		$this->is_basic_auth_enabled = AuthServiceProvider::isBasicAuthEnabled();
		$this->is_webauthn_enabled = AuthServiceProvider::isWebAuthnEnabled();
		// User registration enabled
		$this->is_registration_enabled = request()->configs()->getValueAsBool('user_registration_enabled');
		$this->is_email_login_enabled = request()->configs()->getValueAsBool('email_login_enabled');
		$magic_link = resolve(MagicLinkSigner::class);
		$this->is_magic_link_enabled = $magic_link->isActive();
		$this->magic_link_lifetime = $this->is_magic_link_enabled ? intdiv($magic_link->lifetimeInSeconds(), 60) : 0;

		// Gesture settings
		$this->is_scroll_to_navigate_photos_enabled = request()->configs()->getValueAsBool('is_scroll_to_navigate_photos_enabled');
		$this->is_swipe_vertically_to_go_back_enabled = request()->configs()->getValueAsBool('is_swipe_vertically_to_go_back_enabled');
		$this->disable_swipe_effect = request()->configs()->getValueAsBool('disable_swipe_effect');
		$this->photo_click_action = request()->configs()->getValueAsEnum('photo_click_action', PhotoClickAction::class);
		$this->is_photo_minimap_enabled = request()->configs()->getValueAsBool('is_photo_minimap_enabled');
		$this->is_photo_minimap_enabled_mobile = request()->configs()->getValueAsBool('is_photo_minimap_enabled_mobile');
		$this->photo_minimap_idle_opacity = request()->configs()->getValueAsInt('photo_minimap_idle_opacity');
		$this->photo_minimap_idle_opacity_mobile = request()->configs()->getValueAsInt('photo_minimap_idle_opacity_mobile');
		$this->photo_minimap_fade_delay = request()->configs()->getValueAsInt('photo_minimap_fade_delay');

		// Feature 131: same gate as the coordinates in `PreComputedPhotoData`,
		// which sends them only with the EXIF data (FR-131-09, Q-131-12 B).
		$this->is_gps_coordinate_display_enabled = request()->configs()->getValueAsBool('display_exif_data') &&
			request()->configs()->getValueAsBool('gps_coordinate_display') &&
			(Auth::check() || request()->configs()->getValueAsBool('gps_coordinate_display_public'));

		// Rating settings
		$this->is_rating_show_avg_in_details_enabled = request()->configs()->getValueAsBool('rating_show_avg_in_details');
		$this->is_rating_show_avg_in_photo_view_enabled = request()->configs()->getValueAsBool('rating_show_avg_in_photo_view');
		$this->rating_photo_view_mode = request()->configs()->getValueAsEnum('rating_photo_view_mode', VisibilityType::class);
		$this->is_rating_show_avg_in_album_view_enabled = request()->configs()->getValueAsBool('rating_show_avg_in_album_view');
		$this->rating_album_view_mode = request()->configs()->getValueAsEnum('rating_album_view_mode', VisibilityType::class);

		$gallery_lock = resolve(GalleryLockState::class);

		// Embed
		$this->is_embed_enabled = $gallery_lock->isEmbedEnabled();

		// Gallery password
		$this->is_gallery_locked = $gallery_lock->isLockedForRequest(request());

		// Photo Share Card
		$this->is_photo_share_card_enabled = request()->configs()->getValueAsBool('photo_share_card_enabled');
		$this->site_owner = request()->configs()->getValueAsString('site_owner');

		// Homepage
		$this->default_homepage = request()->configs()->getValueAsString('home_page_default');
		$this->is_timeline_page_enabled = $this->isTimelineAvailable();
		$this->is_contact_form_enabled = $this->isContactFormEnabled();
		$this->is_contact_form_enabled_on_gallery = $this->is_contact_form_enabled && request()->configs()->getValueAsBool('contact_form_enabled_on_gallery');
		$this->is_contact_form_enabled_on_album = $this->is_contact_form_enabled && request()->configs()->getValueAsBool('contact_form_enabled_on_album');

		// Pagination settings
		$this->photos_pagination_mode = request()->configs()->getValueAsEnum('photos_pagination_ui_mode', PaginationMode::class);
		$this->albums_pagination_mode = request()->configs()->getValueAsEnum('albums_pagination_ui_mode', PaginationMode::class);
		$this->photos_per_page = request()->configs()->getValueAsInt('photos_per_page');
		$this->albums_per_page = request()->configs()->getValueAsInt('albums_per_page');
		$this->photos_infinite_scroll_threshold = request()->configs()->getValueAsInt('photos_infinite_scroll_threshold');
		$this->albums_infinite_scroll_threshold = request()->configs()->getValueAsInt('albums_infinite_scroll_threshold');

		// Album settings
		$this->default_album_protection = request()->configs()->getValueAsEnum('default_album_protection', DefaultAlbumProtectionType::class);
		$this->expert_album_settings = request()->configs()->getValueAsBool('expert_album_settings');
		$this->is_culling_enabled = request()->configs()->getValueAsBool('culling_enabled');

		// Enhanced Album Display
		$this->is_album_enhanced_display_enabled = request()->configs()->getValueAsBool('album_enhanced_display_enabled');
		$this->album_header_size = request()->configs()->getValueAsEnum('album_header_size', AlbumHeaderSize::class);
		$this->is_album_header_landing_title_enabled = request()->configs()->getValueAsBool('album_header_landing_title_enabled');
		$this->use_admin_dashboard = request()->configs()->getValueAsBool('use_admin_dashboard');
		$this->is_person_album_enabled = request()->configs()->getValueAsBool('ai_vision_face_enabled');

		// Flags visibility settings
		$flags_enabled = request()->configs()->getValueAsBool('flags_enabled');
		$photo_flags_enabled = $flags_enabled && request()->configs()->getValueAsBool('photo_flags_enabled');
		$this->is_cover_id_flag_enabled = $photo_flags_enabled && request()->configs()->getValueAsBool('cover_id_flag_enabled');
		$this->is_header_id_flag_enabled = $photo_flags_enabled && request()->configs()->getValueAsBool('header_id_flag_enabled');
		$this->is_highlighted_flag_enabled = $photo_flags_enabled && request()->configs()->getValueAsBool('highlighted_flag_enabled');
		$this->is_validated_flag_enabled = $photo_flags_enabled && request()->configs()->getValueAsBool('validated_flag_enabled');
		$this->is_smart_album_flags_enabled = $flags_enabled && request()->configs()->getValueAsBool('smart_album_flags_enabled');
		$this->is_album_flags_enabled = $flags_enabled && request()->configs()->getValueAsBool('album_flags_enabled');
		$this->is_public_hidden_flag_enabled = $flags_enabled && request()->configs()->getValueAsBool('public_hidden_flag_enabled');
		$this->is_public_visible_flag_enabled = $flags_enabled && request()->configs()->getValueAsBool('public_visible_flag_enabled');
		$this->is_password_flag_enabled = $flags_enabled && request()->configs()->getValueAsBool('password_flag_enabled');
		$this->is_sensitive_flag_enabled = $flags_enabled && request()->configs()->getValueAsBool('sensitive_flag_enabled');

		$this->description_max_length = DescriptionRule::maxLength();

		$this->set_supporter_properties();
	}

	private function isFaceRecognitionEnabled(): bool
	{
		if (config('features.ai-vision') === false) {
			return false;
		}

		if (!request()->configs()->getValueAsBool('ai_vision_enabled') ||
			!request()->configs()->getValueAsBool('ai_vision_face_enabled')) {
			return false;
		}

		if (Auth::guest()) {
			$mode = request()->configs()->getValueAsEnum('ai_vision_face_permission_mode', FacePermissionMode::class)
				?? FacePermissionMode::RESTRICTED;

			return $mode === FacePermissionMode::PUBLIC;
		}

		return true;
	}

	/**
	 * Whether the contact form should be offered to the current user: the feature must be
	 * enabled, and the user must either be a guest, or logged in while logged-in users are explicitly allowed.
	 *
	 * @return bool
	 */
	/**
	 * Mirrors the authorization of the timeline requests (GetTimelineRequest): guests only get the
	 * timeline when its photos are public, so the left menu must not offer them a page they cannot open.
	 */
	private function isTimelineAvailable(): bool
	{
		if (!request()->configs()->getValueAsBool('timeline_page_enabled')) {
			return false;
		}

		return Auth::check() || request()->configs()->getValueAsBool('timeline_photos_public');
	}

	private function isContactFormEnabled(): bool
	{
		if (!request()->configs()->getValueAsBool('contact_form_enabled')) {
			return false;
		}

		$user = Auth::user();

		return $user === null ||
			(
				$user->may_administrate !== true &&
				request()->configs()->getValueAsBool('contact_form_enabled_for_logged_in')
			);
	}

	private function isNsfwClassifierEnabled(): bool
	{
		if (config('features.ai-vision') === false) {
			return false;
		}

		if (Auth::guest()) {
			return false;
		}

		if (!request()->verify()->check()) {
			return false;
		}

		return request()->configs()->getValueAsBool('ai_vision_enabled') &&
			request()->configs()->getValueAsBool('ai_vision_nsfw_enabled');
	}

	/**
	 * For clockwork we need to check that it is enabled or that we are in debug mode.
	 * Furthermore we need to check if the web interface is enabled.
	 */
	private function has_clockwork_in_menu(): void
	{
		// Defining clockwork URL
		$clock_work_enabled = config('clockwork.enable') === true || (config('app.debug') === true && config('clockwork.enable') === null);
		$clock_work_web = config('clockwork.web');

		$this->clockwork_url = match (true) {
			$clock_work_enabled && ($clock_work_web === true) => URL::asset('clockwork/app'),
			is_string($clock_work_web) => $clock_work_web . '/app',
			default => null,
		};
	}

	/**
	 * We set the properties related to Lychee SE.
	 */
	private function set_supporter_properties(): void
	{
		$is_supporter = request()->verify()->is_supporter();
		$is_pro = request()->verify()->is_pro();

		// We enable Lychee SE if the user is a supporter.
		$verify = request()->verify();
		$this->is_se_enabled = $verify instanceof Verify && $verify->validate() && $is_supporter;
		$this->is_pro_enabled = $this->is_se_enabled && $is_pro;
		$this->is_comments_enabled = $this->is_pro_enabled && request()->configs()->getValueAsBool('comments_enabled');
		$this->is_guest_comments_enabled = $this->is_comments_enabled && request()->configs()->getValueAsBool('comments_guest_enabled');

		// We disable preview if we are already a supporter.
		$this->is_se_preview_enabled = !$is_supporter && request()->configs()->getValueAsBool('enable_se_preview');

		// We hide the info if we are already a supporter (or the user requests it).
		$this->is_se_info_hidden = $is_supporter || request()->configs()->getValueAsBool('disable_se_call_for_actions');

		$this->is_live_metrics_enabled = $this->is_se_enabled && request()->configs()->getValueAsBool('live_metrics_enabled');

		// Mirrors GetPublicInsightsRequest and `login_required:root` on its route (Feature 135, FR-135-05).
		$this->is_insights_public_enabled = $this->is_se_enabled &&
			request()->configs()->getValueAsBool('insights_public') &&
			(Auth::check() || !request()->configs()->getValueAsBool('login_required'));

		$this->is_white_label_enabled = $this->is_se_enabled && Features::active('white_label_enabled');

		$this->is_se_expired = request()->configs()->getValueAsString('license_key') !== '' && !$this->is_se_enabled;

		// An unknown stored value reads as `owner`, as in `AlbumPolicy`.
		$this->lightroom_visibility = request()->configs()->getValueAsEnum('lightroom_visibility', LightroomAccess::class) ?? LightroomAccess::OWNER;
		$this->c2pa_visibility = C2paAccess::tryFrom(request()->configs()->getValueAsString('c2pa_visibility')) ?? C2paAccess::OWNER;
	}
}