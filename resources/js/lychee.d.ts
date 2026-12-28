declare namespace App {
	namespace DTO {
		export type AlbumSortingCriterion = {
			column: App.Enum.ColumnSortingType;
			order: App.Enum.OrderSortingType;
		};
		export type PhotoSortingCriterion = {
			column: App.Enum.ColumnSortingType;
			order: App.Enum.OrderSortingType;
		};
		export type SortingCriterion = {
			column: App.Enum.ColumnSortingType;
			order: App.Enum.OrderSortingType;
		};
		namespace Nsfw {
			export type NsfwBboxData = {
				x: number;
				y: number;
				width: number;
				height: number;
			};
			export type NsfwDetectionItemData = {
				label: App.Enum.NsfwDetectionLabel;
				confidence: number;
				bbox: App.DTO.Nsfw.NsfwBboxData;
				area_pixels: number;
				area_ratio: number;
			};
			export type NsfwDetectionResultsData = {
				photo_id: string;
				status: string;
				should_block: boolean;
				should_review: boolean;
				is_sensitive: boolean;
				all_detected: App.DTO.Nsfw.NsfwDetectionItemData[];
				block_detected: App.DTO.Nsfw.NsfwDetectionItemData[];
				review_detected: App.DTO.Nsfw.NsfwDetectionItemData[];
				sensitive_detected: App.DTO.Nsfw.NsfwDetectionItemData[];
				error_code: string | null;
				message: string | null;
			};
		}
	}
	namespace Enum {
		export type AlbumDecorationOrientation = "row" | "row-reverse" | "column" | "column-reverse";
		export type AlbumDecorationType = "none" | "layers" | "album" | "photo" | "all";
		export type AlbumHeaderSize = "half_screen" | "full_screen";
		export type AlbumLayoutType = "list" | "grid";
		export type AlbumListingScope = "own" | "shared";
		export type AlbumTitleColor = "white" | "black" | "colour_1" | "colour_2" | "colour_3" | "colour_4" | "colour_5";
		export type AlbumTitlePosition = "top_left" | "top_right" | "bottom_left" | "bottom_right" | "center";
		export type AspectRatioCSSType = "aspect-5x4" | "aspect-4x5" | "aspect-3x2" | "aspect-square" | "aspect-2x3" | "aspect-video";
		export type AspectRatioGroup = "1:1" | "5:4" | "4:3" | "3:2" | "16:9" | "2:1" | "panorama" | "other";
		export type AspectRatioType = "5/4" | "3/2" | "1/1" | "2/3" | "4/5" | "16/9";
		export type C2paAccess = "guest" | "authenticated" | "owner" | "admin";
		export type C2paCheckMode = "unchecked" | "failed" | "recheck";
		export type C2paFailure = "missing_file" | "unreadable" | "unsupported" | "timeout";
		export type C2paState = "none" | "remote" | "invalid" | "valid" | "trusted";
		export type C2paTrustList = "official" | "legacy";
		export type CacheTag = "gallery" | "auth" | "user" | "settings" | "statistics" | "users";
		export type ColorScheme = "light" | "dark" | "system";
		export type ColourLabel = "red" | "yellow" | "green" | "blue" | "purple";
		export type ColumnSortingAlbumType = "created_at" | "title" | "min_taken_at" | "max_taken_at";
		export type ColumnSortingPhotoType = "owner_id" | "created_at" | "title" | "taken_at" | "is_highlighted" | "mime_type" | "rating_avg";
		export type ColumnSortingType =
			| "owner_id"
			| "created_at"
			| "title"
			| "min_taken_at"
			| "max_taken_at"
			| "taken_at"
			| "is_highlighted"
			| "mime_type"
			| "rating_avg";
		export type ConfigType =
			| "int"
			| "positive"
			| "string"
			| "string_required"
			| "string_file_size"
			| "0|1"
			| "0|1|2"
			| ""
			| "color"
			| "admin_user"
			| "license"
			| "map_provider"
			| "currency"
			| "password";
		export type CountType = "taken_at" | "created_at";
		export type CoverFitType = "cover" | "fit";
		export type CullStatus = -1 | 0 | 1;
		export type DateOrderingType = "older_younger" | "younger_older";
		export type DbDriverType = "mysql" | "pgsql" | "sqlite";
		export type DefaultAlbumProtectionType = "private" | "public" | "inherit" | "public_hidden";
		export type DeviceCategory = "camera" | "mobile" | "other";
		export type DownloadVariantType = "RAW" | "LIVEPHOTOVIDEO" | "ORIGINAL" | "MEDIUM2X" | "MEDIUM" | "SMALL2X" | "SMALL" | "THUMB2X" | "THUMB";
		export type FacePermissionMode = "public" | "private" | "privacy-preserving" | "restricted";
		export type FacePhotoAssetType = "medium" | "small2x" | "small" | "thumb";
		export type FaceScanStatus = "pending" | "completed" | "failed";
		export type FileStatus = "uploading" | "processing" | "ready" | "skipped" | "done" | "error";
		export type FlowStrategy = "auto" | "opt-in";
		export type FrameBoxPosition = "top_left" | "top_right" | "bottom_left" | "bottom_right" | "center";
		export type FrameTimeFormat = "24h" | "12h";
		export type ImageOrientation = "portrait" | "landscape" | "square" | "unknown";
		export type ImageOverlayType = "none" | "desc" | "date" | "exif";
		export type ImportPathStatus = "inside" | "outside" | "missing";
		export type InsightsPeriodType = "library" | "year" | "range";
		export type JobStatus = 0 | 1 | 2 | 3 | 4;
		export type LandingAnimationPreset = "none" | "classic_fade" | "zoom_in" | "parallax_scroll" | "slide_reveal";
		export type LandingBackgroundModeType = "static" | "photo_id" | "random" | "latest_album_cover" | "random_from_album";
		export type LandingCtaPosition = "top-left" | "top" | "top-right" | "left" | "center" | "right" | "bottom-left" | "bottom" | "bottom-right";
		export type LandingFeaturedItemType = "photo" | "album";
		export type LandingFeaturedItemsMode = "automatic" | "manual";
		export type LandingLayoutType = "classic" | "portfolio" | "meridian" | "studio";
		export type LandingLinkPlacement = "nav" | "footer" | "both";
		export type LandingLoginPosition = "side" | "center";
		export type LandingTextPosition = "top_left" | "top_right" | "bottom_left" | "bottom_right" | "center";
		export type LicenseType =
			| "none"
			| "reserved"
			| "CC0"
			| "CC-BY-1.0"
			| "CC-BY-2.0"
			| "CC-BY-2.5"
			| "CC-BY-3.0"
			| "CC-BY-4.0"
			| "CC-BY-ND-1.0"
			| "CC-BY-ND-2.0"
			| "CC-BY-ND-2.5"
			| "CC-BY-ND-3.0"
			| "CC-BY-ND-4.0"
			| "CC-BY-SA-1.0"
			| "CC-BY-SA-2.0"
			| "CC-BY-SA-2.5"
			| "CC-BY-SA-3.0"
			| "CC-BY-SA-4.0"
			| "CC-BY-NC-1.0"
			| "CC-BY-NC-2.0"
			| "CC-BY-NC-2.5"
			| "CC-BY-NC-3.0"
			| "CC-BY-NC-4.0"
			| "CC-BY-NC-ND-1.0"
			| "CC-BY-NC-ND-2.0"
			| "CC-BY-NC-ND-2.5"
			| "CC-BY-NC-ND-3.0"
			| "CC-BY-NC-ND-4.0"
			| "CC-BY-NC-SA-1.0"
			| "CC-BY-NC-SA-2.0"
			| "CC-BY-NC-SA-2.5"
			| "CC-BY-NC-SA-3.0"
			| "CC-BY-NC-SA-4.0";
		export type LightroomAccess = "guest" | "authenticated" | "owner" | "admin" | "none";
		export type LiveMetricsAccess = "logged-in users" | "admin";
		export type LiveMetricsCleanup = "deferred" | "sync" | "disabled";
		export type MagicLinkRejection = "inactive" | "throttled" | "malformed" | "expired" | "unknown_user" | "ineligible" | "bad_mac";
		export type MapProviders = "OpenStreetMap.org" | "OpenStreetMap.de" | "OpenStreetMap.fr" | "RRZE";
		export type MediaKind = "image" | "video" | "other";
		export type MessageType = "info" | "warning" | "error";
		export type MetricsAccess = "public" | "logged-in users" | "owner" | "admin";
		export type MetricsAction = "visit" | "favourite" | "download" | "shared";
		export type ModerationEvent = "held" | "approved";
		export type ModerationSource = "upload" | "nsfw_scan" | "admin";
		export type NsfwBlockFindingAction = "block" | "moderate" | "approve";
		export type NsfwDetectionLabel =
			| "FEMALE_GENITALIA_COVERED"
			| "FACE_FEMALE"
			| "BUTTOCKS_EXPOSED"
			| "FEMALE_BREAST_EXPOSED"
			| "FEMALE_GENITALIA_EXPOSED"
			| "MALE_BREAST_EXPOSED"
			| "ANUS_EXPOSED"
			| "FEET_EXPOSED"
			| "BELLY_COVERED"
			| "FEET_COVERED"
			| "ARMPITS_COVERED"
			| "ARMPITS_EXPOSED"
			| "FACE_MALE"
			| "BELLY_EXPOSED"
			| "MALE_GENITALIA_EXPOSED"
			| "ANUS_COVERED"
			| "FEMALE_BREAST_COVERED"
			| "BUTTOCKS_COVERED";
		export type NsfwPreset = "default" | "strict" | "moderation" | "nude_female" | "permissive" | "social_media";
		export type NsfwSensitiveAlbumAction = "mark_album" | "nothing";
		export type NsfwSensitiveNoAlbumAction = "skip" | "moderate";
		export type NsfwStatus = "pending" | "failed" | "review" | "visible";
		export type OauthProvidersType =
			| "amazon"
			| "apple"
			| "authelia"
			| "authentik"
			| "facebook"
			| "github"
			| "google"
			| "kanidm"
			| "mastodon"
			| "microsoft"
			| "nextcloud"
			| "pocketid"
			| "keycloak";
		export type OgImageAlbumSourceType = "header" | "cover";
		export type OmnipayProviderType = "Dummy" | "Mollie" | "PayPal" | "Stripe";
		export type OrderSortingType = "ASC" | "DESC";
		export type OriginalResizeSkipReason = "symlink" | "animated" | "failed";
		export type PaginationMode = "infinite_scroll" | "load_more_button" | "page_navigation";
		export type PaymentStatusType = "pending" | "cancelled" | "failed" | "refunded" | "processing" | "offline" | "completed" | "closed";
		export type PhotoClickAction = "overlay" | "zoom";
		export type PhotoLayoutType = "square" | "justified" | "masonry" | "grid";
		export type PhotoThumbInfoType = "title" | "description";
		export type PhotoWebhookEvent = "photo.add" | "photo.move" | "photo.delete";
		export type PurchasableLicenseType = "personal" | "commercial" | "extended" | "print";
		export type PurchasableSizeVariantType = "medium" | "medium2x" | "original" | "full";
		export type RejectedPhotosVisibility = "shown" | "hidden_from_visitors" | "hidden_from_everyone";
		export type RenamerModeType = "first" | "all" | "regex" | "trim" | "strtolower" | "strtoupper" | "ucwords" | "ucfirst";
		export type ResizeSkipReason =
			| "video"
			| "raw"
			| "gif"
			| "animated"
			| "is_360"
			| "unsupported_format"
			| "no_original"
			| "symlink"
			| "within_limits"
			| "sold"
			| "purchasable"
			| "busy"
			| "changed"
			| "disabled";
		export type ResizeStatus = "resized" | "skipped" | "failed";
		export type SearchModifier =
			| "title"
			| "description"
			| "location"
			| "tag"
			| "date"
			| "type"
			| "ratio"
			| "color"
			| "colour"
			| "make"
			| "lens"
			| "aperture"
			| "iso"
			| "shutter"
			| "focal"
			| "model"
			| "rating"
			| "label"
			| "cull";
		export type SearchSortingType = "title" | "created_at" | "taken_at";
		export type SeverityType = "emergency" | "alert" | "critical" | "error" | "warning" | "notice" | "info" | "debug";
		export type SharedAlbumsVisibility = "show" | "separate" | "separate_shared_only" | "hide";
		export type ShiftType = "relative" | "absolute";
		export type ShiftX = "left" | "right";
		export type ShiftY = "up" | "down";
		export type SiteImageKey =
			| "watermark_photo_id"
			| "watermark_photo_id_dark"
			| "site_logo"
			| "landing_logo"
			| "landing_header_logo"
			| "landing_background_landscape"
			| "landing_background_portrait"
			| "sm_card_image_url";
		export type SizeVariantAssetType = "small2x" | "small" | "thumb2x" | "thumb" | "placeholder";
		export type SizeVariantFormat = "original" | "jpeg" | "webp" | "jxl";
		export type SizeVariantType = 0 | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9;
		export type SmallLargeType = "small" | "large";
		export type SmartAlbumType =
			| "unsorted"
			| "highlighted"
			| "recent"
			| "on_this_day"
			| "untagged"
			| "unrated"
			| "one_star"
			| "two_stars"
			| "three_stars"
			| "four_stars"
			| "five_stars"
			| "best_pictures"
			| "my_rated_pictures"
			| "my_best_pictures"
			| "timeline";
		export type StorageDiskType = "images" | "s3";
		export type SyncUserEligibility = "eligible" | "no path" | "full access" | "may not import";
		export type ThumbAlbumSubtitleType =
			| "disabled"
			| "description"
			| "takedate"
			| "creation"
			| "oldstyle"
			| "num_photos"
			| "num_albums"
			| "num_photos_albums";
		export type TimelineAlbumGranularity = "default" | "disabled" | "year" | "month" | "day";
		export type TimelineCategory = "first_last" | "device" | "milestone" | "record" | "break";
		export type TimelineEventKind =
			| "first_capture"
			| "first_video"
			| "first_located"
			| "first_with_people"
			| "first_highlighted"
			| "device_first"
			| "milestone"
			| "longest_video"
			| "largest_file"
			| "highest_iso"
			| "longest_exposure"
			| "widest_aperture"
			| "longest_focal"
			| "break_start"
			| "break_end"
			| "streak_start"
			| "streak_end"
			| "device_last"
			| "last_capture";
		export type TimelinePhotoGranularity = "default" | "disabled" | "year" | "month" | "day" | "hour";
		export type TitleBucketMode = "date_prefix" | "alphabetical";
		export type UploadStatus = "processing" | "completed" | "duplicate" | "versioned" | "skipped" | "failed" | "unknown";
		export type UserGroupRole = "member" | "admin";
		export type UserSharedAlbumsVisibility = "default" | "show" | "separate" | "separate_shared_only" | "hide";
		export type UserUploadTrustLevel = "check" | "monitor" | "trust_but_verify" | "trusted";
		export type VersionChannelType = "release" | "git" | "tag";
		export type VideoThumbnailFrameMode = "first" | "middle" | "custom";
		export type VisibilityLevel = "anonymous" | "authenticated" | "editor";
		export type VisibilityType = "never" | "always" | "hover";
		export type WatermarkPosition = "top-left" | "top" | "top-right" | "left" | "center" | "right" | "bottom-left" | "bottom" | "bottom-right";
		export type WatermarkTone = "auto" | "light" | "dark";
		export type WebhookMethod = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
		export type WebhookPayloadFormat = "json" | "query_string";
		export type XmpReadFailure = "missing_file" | "unreadable";
	}
	namespace Http {
		namespace Resources {
			namespace Admin {
				export type BulkAlbumIdsResource = {
					ids: string[];
					capped: boolean;
				};
				export type BulkAlbumResource = {
					id: string;
					title: string;
					owner_id: number;
					owner_name: string;
					description: string | null;
					copyright: string | null;
					license: App.Enum.LicenseType;
					photo_layout: App.Enum.PhotoLayoutType | null;
					photo_sorting_col: App.Enum.ColumnSortingPhotoType | null;
					photo_sorting_order: App.Enum.OrderSortingType | null;
					album_sorting_col: App.Enum.ColumnSortingAlbumType | null;
					album_sorting_order: App.Enum.OrderSortingType | null;
					album_thumb_aspect_ratio: App.Enum.AspectRatioType | null;
					album_timeline: App.Enum.TimelineAlbumGranularity | null;
					photo_timeline: App.Enum.TimelinePhotoGranularity | null;
					is_nsfw: boolean;
					_lft: number;
					_rgt: number;
					is_public: boolean;
					is_link_required: boolean;
					grants_full_photo_access: boolean;
					grants_download: boolean;
					grants_upload: boolean;
					created_at: string;
				};
				export type ImportDirectoryResource = {
					directory: string;
					status: boolean;
					message: string | null;
					jobs_count: number | null;
				};
				export type ImportFromServerOptionsResource = {
					delete_imported: boolean;
					import_via_symlink: boolean;
					skip_duplicates: boolean;
					resync_metadata: boolean;
					delete_missing_photos: boolean;
					delete_missing_albums: boolean;
					directory: string;
					is_root_folder_album: boolean;
				};
				export type ImportFromServerResource = {
					status: boolean;
					message: string;
					results: App.Http.Resources.Admin.ImportDirectoryResource[];
					job_count: number;
				};
				export type PaginatedBulkAlbumResource = {
					data: App.Http.Resources.Admin.BulkAlbumResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
			}
			namespace C2pa {
				export type C2paMaintenanceResource = {
					unchecked: number;
					failed: number;
					is_available: boolean;
				};
				export type C2paResource = {
					state: App.Enum.C2paState;
					trust_list: App.Enum.C2paTrustList | null;
					is_upload_check: boolean;
					is_file_modified: boolean;
					checked_at: string;
					signer: string | null;
					issuer: string | null;
					signed_at: string | null;
					generator: string | null;
					source_type: string | null;
					is_ai_generated: boolean;
					actions: string[];
					ingredients_count: number;
					failure_codes: string[];
				};
				export type C2paResponse = {
					verdict: App.Http.Resources.C2pa.C2paResource | null;
				};
			}
			namespace Collections {
				export type ContactMessageCollectionResource = {
					data: App.Http.Resources.Models.ContactMessageResource[];
					current_page: number;
					per_page: number;
					total: number;
				};
				export type LandingFeaturedItemCollection = {
					landing_featured_items: App.Http.Resources.Models.LandingFeaturedItemResource[];
				};
				export type LandingLinkCollection = {
					landing_links: App.Http.Resources.Models.LandingLinkResource[];
				};
				export type PaginatedAlbumsResource = {
					data: App.Http.Resources.Models.ThumbAlbumResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
				export type PaginatedClustersResource = {
					data: App.Http.Resources.Models.ClusterPreviewResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
				export type PaginatedFaceResource = {
					data: App.Http.Resources.Models.FaceResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
				export type PaginatedModerationHistoryResource = {
					events: App.Http.Resources.Models.ModerationEventResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
				export type PaginatedModerationResource = {
					photos: App.Http.Resources.Models.ModerationResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
					is_delete_confirmation_skipped: boolean;
				};
				export type PaginatedNsfwFindingsResource = {
					photos: App.Http.Resources.Models.NsfwFindingResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
				export type PaginatedPersonPhotosResource = {
					person_ages: Record<string, App.Http.Resources.Models.PersonAgeResource>;
					photos: App.Http.Resources.Models.PhotoResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
				export type PaginatedPersonsResource = {
					data: App.Http.Resources.Models.PersonResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
				export type PaginatedPhotosResource = {
					photos: App.Http.Resources.Models.PhotoResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
				export type PaginatedWebhookResource = {
					webhooks: App.Http.Resources.Models.WebhookResource[];
					current_page: number;
					last_page: number;
					per_page: number;
					total: number;
				};
				export type PositionDataResource = {
					id: string | null;
					title: string | null;
					track_url: string | null;
					tracks: App.Http.Resources.Models.TrackResource[];
					photos: App.Http.Resources.Models.PhotoResource[];
				};
				export type RootAlbumResource = {
					smart_albums: App.Http.Resources.Models.ThumbAlbumResource[];
					tag_albums: App.Http.Resources.Models.ThumbAlbumResource[];
					person_albums: App.Http.Resources.Models.ThumbAlbumResource[];
					pinned_albums: App.Http.Resources.Models.ThumbAlbumResource[];
					albums: App.Http.Resources.Models.ThumbAlbumResource[];
					shared_albums: App.Http.Resources.Models.ThumbAlbumResource[];
					config: App.Http.Resources.GalleryConfigs.RootConfig;
					rights: App.Http.Resources.Rights.RootAlbumRightsResource;
				};
				export type UserGroupDataResource = {
					user_groups: App.Http.Resources.Models.UserGroupResource[];
					can_create_delete_user_groups: boolean;
				};
			}
			namespace Comment {
				export type CommentModerationItemResource = {
					comment: App.Http.Resources.Comment.CommentResource;
					album_title: string;
				};
				export type CommentModerationPageResource = {
					items: App.Http.Resources.Comment.CommentModerationItemResource[];
					current_page: number;
					last_page: number;
					total: number;
				};
				export type CommentPageResource = {
					comments: App.Http.Resources.Comment.CommentResource[];
					next_cursor: number | null;
				};
				export type CommentResource = {
					id: number;
					album_id: string;
					photo_id: string | null;
					author_name: string | null;
					is_guest: boolean;
					is_own: boolean;
					content: string;
					created_at: string;
					edited_at: string | null;
					can_edit: boolean;
					can_delete: boolean;
					changeable_seconds: number | null;
				};
			}
			namespace Diagnostics {
				export type AlbumTree = {
					id: string;
					title: string;
					parent_id: string | null;
					_lft: number;
					_rgt: number;
				};
				export type ChangeLogInfo = {
					version: string;
					date: string;
					changes: string;
				};
				export type CleaningState = {
					path: string;
					base: string;
					is_not_empty: boolean;
				};
				export type ErrorLine = {
					type: App.Enum.MessageType;
					message: string;
					from: string;
					details: string[];
				};
				export type Errors = {
					_note: string;
					errors: App.Http.Resources.Diagnostics.ErrorLine[];
				};
				export type Permissions = {
					left: string;
					right: string;
				};
				export type StatisticsCheckResource = {
					missing_photos: number;
					missing_albums: number;
				};
				export type TreeState = {
					oddness: number;
					duplicates: number;
					wrong_parent: number;
					missing_parent: number;
				};
			}
			namespace Editable {
				export type EditableBaseAlbumResource = {
					id: string;
					title: string;
					slug: string | null;
					description: string | null;
					copyright: string | null;
					license: App.Enum.LicenseType | null;
					photo_sorting: App.DTO.PhotoSortingCriterion | null;
					album_sorting: App.DTO.AlbumSortingCriterion | null;
					aspect_ratio: App.Enum.AspectRatioType | null;
					photo_layout: App.Enum.PhotoLayoutType | null;
					header_id: string | null;
					cover_id: string | null;
					album_timeline: App.Enum.TimelineAlbumGranularity | null;
					photo_timeline: App.Enum.TimelinePhotoGranularity | null;
					is_date_scrubber_enabled: boolean | null;
					is_comments_enabled: boolean | null;
					is_guest_comments_enabled: boolean | null;
					published_at: string | null;
					tags: string[];
					persons: App.Http.Resources.Models.Utils.PersonNameResource[];
					is_and: boolean;
					is_model_album: boolean;
					is_pinned: boolean;
				};
				export type EditableConfigResource = {
					key: string;
					value: string | null;
				};
				export type UploadMetaResource = {
					file_name: string;
					extension: string | null;
					uuid_name: string | null;
					stage: App.Enum.FileStatus;
					chunk_number: number;
					total_chunks: number;
					expected_id: string | null;
					title: string | null;
					description: string | null;
					status: App.Enum.UploadStatus | null;
				};
			}
			namespace Embed {
				export type EmbedAlbumInfo = {
					id: string;
					title: string;
					description: string | null;
					photo_count: number;
					copyright: string | null;
					license: string | null;
				};
				export type EmbedAlbumResource = {
					album: App.Http.Resources.Embed.EmbedAlbumInfo;
					photos: App.Http.Resources.Embed.EmbedPhotoResource[];
				};
				export type EmbedPhotoResource = {
					id: string;
					title: string | null;
					description: string | null;
					is_video: boolean;
					duration: string | null;
					size_variants: App.Http.Resources.Models.SizeVariantsResouce;
					exif: Record<string, string | null>;
				};
				export type EmbedStreamResource = {
					site_title: string;
					photos: App.Http.Resources.Embed.EmbedPhotoResource[];
				};
			}
			namespace Flow {
				export type FlowItemResource = {
					id: string;
					title: string;
					description: string | null;
					min_max_text: string | null;
					published_created_at: string;
					diff_published_created_at: string;
					owner_name: string | null;
					is_nsfw: boolean;
					num_photos: number;
					num_children: number;
					cover: App.Http.Resources.Models.SizeVariantsResouce | null;
					photos: App.Http.Resources.Models.PhotoResource[];
					statistics: App.Http.Resources.Models.AlbumStatisticsResource | null;
				};
				export type FlowResource = {
					albums: App.Http.Resources.Flow.FlowItemResource[];
					current_page: number;
					from: number;
					last_page: number;
					per_page: number;
					to: number;
					total: number;
				};
				export type InitResource = {
					is_mod_flow_enabled: boolean;
					is_open_album_on_click: boolean;
					is_display_open_album_button: boolean;
					is_highlight_first_picture: boolean;
					is_image_header_enabled: boolean;
					image_header_cover: App.Enum.CoverFitType;
					image_header_height: number;
					is_carousel_enabled: boolean;
					carousel_height: number;
					is_blur_nsfw_enabled: boolean;
					is_compact_mode_enabled: boolean;
				};
			}
			namespace Frame {
				export type FrameClockData = {
					is_time_enabled: boolean;
					time_format: App.Enum.FrameTimeFormat;
					is_date_enabled: boolean;
					position: App.Enum.FrameBoxPosition;
					background_color: string;
					background_opacity: number;
					opacity: number;
				};
				export type FrameData = {
					timeout: number;
					src: string;
					srcset: string;
					clock: App.Http.Resources.Frame.FrameClockData;
					info: App.Http.Resources.Frame.FrameInfoData;
					photo: App.Http.Resources.Frame.FramePhotoData | null;
				};
				export type FrameInfoData = {
					is_title_enabled: boolean;
					is_albums_enabled: boolean;
					is_exif_enabled: boolean;
					is_exif_exposure_enabled: boolean;
					is_exif_camera_enabled: boolean;
					is_exif_taken_at_enabled: boolean;
					position: App.Enum.FrameBoxPosition;
					background_color: string;
					background_opacity: number;
					opacity: number;
				};
				export type FramePhotoData = {
					title: string | null;
					albums: string[] | null;
					focal: string | null;
					aperture: string | null;
					shutter: string | null;
					iso: string | null;
					make: string | null;
					model: string | null;
					lens: string | null;
					taken_at: string | null;
				};
			}
			namespace GalleryConfigs {
				export type AlbumConfig = {
					is_base_album: boolean;
					is_model_album: boolean;
					is_password_protected: boolean;
					is_map_accessible: boolean;
					is_map_link_visible: boolean;
					is_mod_frame_enabled: boolean;
					is_search_accessible: boolean;
					is_nsfw_warning_visible: boolean;
					is_breadcrumb_enabled: boolean;
					album_thumb_css_aspect_ratio: App.Enum.AspectRatioCSSType;
					photo_layout: App.Enum.PhotoLayoutType;
					rejected_photos_visibility: App.Enum.RejectedPhotosVisibility;
					is_album_timeline_enabled: boolean;
					is_photo_timeline_enabled: boolean;
					is_date_scrubber_enabled: boolean;
					photo_date_scrubber_field: string | null;
					album_date_scrubber_field: string | null;
				};
				export type ContactConfig = {
					is_contact_form_enabled: boolean;
					security_question: string;
					is_consent_required: boolean;
					header: string;
					headline: string;
					consent_text: string;
					privacy_policy_url: string;
					submit_button_text: string;
					contact_method: string;
					message_label: string;
					message_answer: string;
					thank_you_message: string;
				};
				export type FooterConfig = {
					footer_additional_text: string;
					footer_show_copyright: boolean;
					footer_show_social_media: boolean;
					copyright: string;
					sm_facebook_url: string;
					sm_flickr_url: string;
					sm_instagram_url: string;
					sm_twitter_url: string;
					sm_youtube_url: string;
					sm_pinterest_url: string;
					sm_deviantart_url: string;
					sm_tumblr_url: string;
					sm_500px_url: string;
					sm_pixelfeed_url: string;
					sm_discord_url: string;
					sm_reddit_url: string;
					is_contact_form_enabled: boolean;
					contact_header: string;
				};
				export type InitConfig = {
					is_debug_enabled: boolean;
					are_nsfw_visible: boolean;
					is_nsfw_background_blurred: boolean;
					nsfw_banner_override: string;
					is_nsfw_banner_backdrop_blurred: boolean;
					show_keybinding_help_popup: boolean;
					image_overlay_type: App.Enum.ImageOverlayType;
					can_rotate: boolean;
					can_autoplay: boolean;
					is_video_loop_enabled: boolean;
					is_photo_viewer_highest_quality_enabled: boolean;
					is_low_quality_image_placeholder_enabled: boolean;
					is_exif_disabled: boolean;
					is_favourite_enabled: boolean;
					photo_previous_next_size: App.Enum.SmallLargeType;
					is_details_links_enabled: boolean;
					is_desktop_dock_full_transparency_enabled: boolean;
					is_mobile_dock_full_transparency_enabled: boolean;
					is_photo_details_always_open: boolean;
					is_face_overlay_visible: boolean;
					is_face_recognition_enabled: boolean;
					is_nsfw_classifier_enabled: boolean;
					display_thumb_album_overlay: App.Enum.VisibilityType;
					display_thumb_photo_overlay: App.Enum.VisibilityType;
					album_subtitle_type: App.Enum.ThumbAlbumSubtitleType;
					album_decoration: App.Enum.AlbumDecorationType;
					album_decoration_orientation: App.Enum.AlbumDecorationOrientation;
					number_albums_per_row_mobile: 1 | 2 | 3;
					album_thumb_min_width: number;
					album_thumb_gap: number;
					photo_thumb_info: App.Enum.PhotoThumbInfoType;
					is_photo_thumb_tags_enabled: boolean;
					is_rounded_corners_enabled: boolean;
					is_album_border_enabled: boolean;
					is_selection_border_enabled: boolean;
					is_selection_overlay_enabled: boolean;
					is_photo_ken_burns_on_hover: boolean;
					photo_ken_burns_on_hover_scale: number;
					photo_ken_burns_on_hover_duration: number;
					date_format_album_thumb: string;
					thumb_min_max_order: App.Enum.DateOrderingType;
					date_format_photo_overlay: string;
					date_format_sidebar_uploaded: string;
					date_format_sidebar_taken_at: string;
					date_scrubber_label_format: string;
					date_scrubber_album_label_format: string;
					date_scrubber_format_year: string;
					date_scrubber_format_month: string;
					date_scrubber_format_day: string;
					date_scrubber_format_hour: string;
					album_layout: App.Enum.AlbumLayoutType;
					is_raw_download_enabled: boolean;
					is_download_following_full_photo_access: boolean;
					is_thumb_download_enabled: boolean;
					is_thum2x_download_enabled: boolean;
					is_small_download_enabled: boolean;
					is_small2x_download_enabled: boolean;
					is_medium_download_enabled: boolean;
					is_medium2x_download_enabled: boolean;
					is_download_archive_chunked: boolean;
					clockwork_url: string | null;
					is_log_viewer_enabled: boolean;
					slideshow_timeout: number;
					is_slideshow_enabled: boolean;
					is_timeline_left_border_visible: boolean;
					timeline_lens_height: number;
					timeline_lens_falloff: number;
					timeline_lens_magnification: number;
					is_flow_opt_in_strategy: boolean;
					title: string;
					site_logo: string;
					dropbox_api_key: string;
					is_se_enabled: boolean;
					is_pro_enabled: boolean;
					is_se_preview_enabled: boolean;
					is_se_info_hidden: boolean;
					is_se_expired: boolean;
					lightroom_visibility: App.Enum.LightroomAccess;
					c2pa_visibility: App.Enum.C2paAccess;
					is_live_metrics_enabled: boolean;
					is_white_label_enabled: boolean;
					is_basic_auth_enabled: boolean;
					is_webauthn_enabled: boolean;
					is_registration_enabled: boolean;
					is_email_login_enabled: boolean;
					is_magic_link_enabled: boolean;
					magic_link_lifetime: number;
					is_scroll_to_navigate_photos_enabled: boolean;
					is_swipe_vertically_to_go_back_enabled: boolean;
					disable_swipe_effect: boolean;
					photo_click_action: App.Enum.PhotoClickAction;
					is_photo_minimap_enabled: boolean;
					is_photo_minimap_enabled_mobile: boolean;
					photo_minimap_idle_opacity: number;
					photo_minimap_idle_opacity_mobile: number;
					photo_minimap_fade_delay: number;
					is_gps_coordinate_display_enabled: boolean;
					is_rating_show_avg_in_details_enabled: boolean;
					is_rating_show_avg_in_photo_view_enabled: boolean;
					rating_photo_view_mode: App.Enum.VisibilityType;
					is_rating_show_avg_in_album_view_enabled: boolean;
					rating_album_view_mode: App.Enum.VisibilityType;
					is_embed_enabled: boolean;
					is_gallery_locked: boolean;
					is_photo_share_card_enabled: boolean;
					site_owner: string;
					default_homepage: string;
					is_timeline_page_enabled: boolean;
					is_insights_public_enabled: boolean;
					is_contact_form_enabled: boolean;
					is_contact_form_enabled_on_gallery: boolean;
					is_contact_form_enabled_on_album: boolean;
					photos_pagination_mode: App.Enum.PaginationMode;
					albums_pagination_mode: App.Enum.PaginationMode;
					photos_per_page: number;
					albums_per_page: number;
					photos_infinite_scroll_threshold: number;
					albums_infinite_scroll_threshold: number;
					default_album_protection: App.Enum.DefaultAlbumProtectionType;
					expert_album_settings: boolean;
					is_culling_enabled: boolean;
					is_comments_enabled: boolean;
					is_guest_comments_enabled: boolean;
					is_album_enhanced_display_enabled: boolean;
					album_header_size: App.Enum.AlbumHeaderSize;
					is_album_header_landing_title_enabled: boolean;
					use_admin_dashboard: boolean;
					is_person_album_enabled: boolean;
					is_cover_id_flag_enabled: boolean;
					is_header_id_flag_enabled: boolean;
					is_highlighted_flag_enabled: boolean;
					is_validated_flag_enabled: boolean;
					is_smart_album_flags_enabled: boolean;
					is_album_flags_enabled: boolean;
					is_public_hidden_flag_enabled: boolean;
					is_public_visible_flag_enabled: boolean;
					is_password_flag_enabled: boolean;
					is_sensitive_flag_enabled: boolean;
					description_max_length: number;
				};
				export type LandingFeaturedContentResource = {
					item_type: App.Enum.LandingFeaturedItemType;
					id: string;
					title: string;
					thumb_url: string;
					thumb_url_2x: string | null;
					width: number | null;
					height: number | null;
					url: string;
					num_photos: number | null;
				};
				export type LandingLinkEmbedResource = {
					id: string;
					label: string;
					url: string;
					placement: App.Enum.LandingLinkPlacement;
					open_in_new_tab: boolean;
					is_built_in: boolean;
				};
				export type LandingPageResource = {
					landing_page_enable: boolean;
					landing_background_landscape: string;
					landing_background_portrait: string;
					landing_subtitle: string;
					landing_title: string;
					site_owner: string;
					site_title: string;
					landing_logo: string;
					landing_header_logo: string;
					footer: App.Http.Resources.GalleryConfigs.FooterConfig;
					layout: App.Enum.LandingLayoutType;
					intro_screen_enabled: boolean;
					backdrop_opacity: number;
					hero_text_position: App.Enum.LandingTextPosition;
					hero_text_color: string;
					hero_text_opacity: number;
					animation_preset: App.Enum.LandingAnimationPreset;
					about_enabled: boolean;
					about_text: string;
					featured_items_enabled: boolean;
					featured_items_mode: App.Enum.LandingFeaturedItemsMode;
					featured_items: App.Http.Resources.GalleryConfigs.LandingFeaturedContentResource[];
					links: App.Http.Resources.GalleryConfigs.LandingLinkEmbedResource[];
					cta_text: string;
					cta_position: App.Enum.LandingCtaPosition;
					cta_shift_type: App.Enum.ShiftType;
					cta_shift_x: number;
					cta_shift_x_direction: App.Enum.ShiftX;
					cta_shift_y: number;
					cta_shift_y_direction: App.Enum.ShiftY;
					meridian_explore_offset: number;
					meridian_contact_offset: number;
					meridian_explore_line_position: number;
					meridian_contact_line_position: number;
					login_position: App.Enum.LandingLoginPosition;
				};
				export type MapProviderData = {
					layer: string;
					attribution: string;
				};
				export type PhotoLayoutConfig = {
					photo_layout_justified_row_height: number;
					photo_layout_masonry_column_width: number;
					photo_layout_grid_column_width: number;
					photo_layout_square_column_width: number;
					photo_layout_gap: number;
				};
				export type RegisterData = {
					success: boolean;
				};
				export type RootConfig = {
					is_album_timeline_enabled: boolean;
					is_search_accessible: boolean;
					show_keybinding_help_button: boolean;
					album_thumb_css_aspect_ratio: App.Enum.AspectRatioCSSType;
					back_button_enabled: boolean;
					back_button_text: string;
					back_button_url: string;
					timeline_album_granularity: App.Enum.TimelineAlbumGranularity;
					header_image_url: string;
					is_header_bar_transparent: boolean;
					is_header_bar_gradient: boolean;
					shared_albums_visibility_mode: App.Enum.SharedAlbumsVisibility;
					is_tag_albums_separate_category_enabled: boolean;
					is_person_albums_separate_category_enabled: boolean;
				};
				export type SettingsConfig = {
					default_old_settings: boolean;
					default_expert_settings: boolean;
					default_all_settings: boolean;
				};
				export type TemporaryLinkMacConfig = {
					mac: string;
				};
				export type UploadConfig = {
					upload_processing_limit: number;
					upload_chunk_size: number;
					can_watermark_optout: boolean;
					close_upload_on_success: boolean;
					folder_upload_enabled: boolean;
					folder_upload_max_depth: number;
				};
				export type ZipChunkData = {
					total_chunks: number;
					total_photos: number;
				};
				namespace Nsfw {
					export type NsfwActionCategoryResource = {
						labels: App.Enum.NsfwDetectionLabel[];
						confidence: number | null;
						area_ratio: number | null;
						label_thresholds: number[];
					};
					export type NsfwConfigPresetResource = {
						name: App.Enum.NsfwPreset;
						description: string;
						block: App.Http.Resources.GalleryConfigs.Nsfw.NsfwActionCategoryResource;
						review: App.Http.Resources.GalleryConfigs.Nsfw.NsfwActionCategoryResource;
						sensitive: App.Http.Resources.GalleryConfigs.Nsfw.NsfwActionCategoryResource;
					};
					export type NsfwConfigResource = {
						config: App.Http.Resources.GalleryConfigs.Nsfw.NsfwConfigSettingsResource;
						presets: App.Http.Resources.GalleryConfigs.Nsfw.NsfwConfigPresetResource[];
					};
					export type NsfwConfigSettingsResource = {
						confidence_threshold: string;
						area_ratio_threshold: string;
						debug_detect_threshold: string;
						block: App.Http.Resources.GalleryConfigs.Nsfw.NsfwActionCategoryResource;
						review: App.Http.Resources.GalleryConfigs.Nsfw.NsfwActionCategoryResource;
						sensitive: App.Http.Resources.GalleryConfigs.Nsfw.NsfwActionCategoryResource;
						queue_backend: string;
						queue_max_size: string;
						thread_pool_size: string;
						verify_ssl: string;
						workers: string;
					};
				}
			}
			namespace Insights {
				export type AspectRatioData = {
					group: App.Enum.AspectRatioGroup;
					count: number;
				};
				export type BusiestDayData = {
					date: string;
					count: number;
					photo_id: string;
					thumb_url: string | null;
				};
				export type CalendarData = {
					dates: string[];
					counts: number[];
					low: number;
					medium: number;
					high: number;
				};
				export type CapturePointData = {
					photo_id: string;
					taken_at: string;
					thumb_url: string | null;
				};
				export type DeviceEntryData = {
					name: string | null;
					category: App.Enum.DeviceCategory;
					all: number;
					photos: number;
					videos: number;
					highlighted: number;
					located: number;
					with_people: number;
				};
				export type DeviceFocalData = {
					name: string | null;
					category: App.Enum.DeviceCategory;
					values: number[];
					counts: number[];
				};
				export type DevicesData = {
					devices: App.Http.Resources.Insights.DeviceEntryData[];
					manufacturers: App.Http.Resources.Insights.DeviceEntryData[];
					lenses: App.Http.Resources.Insights.DeviceEntryData[];
					focal_lengths: App.Http.Resources.Insights.DeviceFocalData[];
				};
				export type DimensionsData = {
					widths: number[];
					heights: number[];
					counts: number[];
					formats: number;
					with_dimensions: number;
				};
				export type DistributionData = {
					values: number[];
					counts: number[];
					total: number;
					excluded: number;
					min: number | null;
					max: number | null;
					median: number | null;
					mean: number | null;
					mode: number | null;
				};
				export type ExposureData = {
					iso: App.Http.Resources.Insights.DistributionData;
					focal: App.Http.Resources.Insights.DistributionData;
					shutter: App.Http.Resources.Insights.DistributionData;
					aperture: App.Http.Resources.Insights.DistributionData;
					video_length: App.Http.Resources.Insights.DistributionData;
					total_video_duration: number;
				};
				export type FormatsData = {
					all: App.Http.Resources.Insights.OrientationCountData;
					photos: App.Http.Resources.Insights.OrientationCountData;
					videos: App.Http.Resources.Insights.OrientationCountData;
					aspect_ratios: App.Http.Resources.Insights.AspectRatioData[];
					dimensions: App.Http.Resources.Insights.DimensionsData;
				};
				export type InsightsResource = {
					years: number[];
					overview: App.Http.Resources.Insights.OverviewData;
					storage: App.Http.Resources.Insights.StorageData | null;
					people: App.Http.Resources.Insights.PeopleData;
					places: App.Http.Resources.Insights.PlacesData;
					time_span: App.Http.Resources.Insights.TimeSpanData;
					calendar: App.Http.Resources.Insights.CalendarData;
					rhythm: App.Http.Resources.Insights.RhythmData;
					devices: App.Http.Resources.Insights.DevicesData;
					exposure: App.Http.Resources.Insights.ExposureData;
					formats: App.Http.Resources.Insights.FormatsData;
					timeline: App.Http.Resources.Insights.TimelineEventData[];
				};
				export type OrientationCountData = {
					portrait: number;
					landscape: number;
					square: number;
					unknown: number;
				};
				export type OverviewData = {
					total: number;
					photos: number;
					videos: number;
					others: number;
					highlighted: number;
					albums: number;
					photos_without_album: number;
				};
				export type PeopleData = {
					has_faces: boolean;
					photos_with_people: number;
					people: number;
					faces: number;
					faces_per_photo: number | null;
				};
				export type PlacesData = {
					located: number;
					share: number;
				};
				export type RhythmData = {
					week_hour: number[][];
					months: number[];
					weekdays: number[];
					hours: number[];
				};
				export type SpanData = {
					length: number;
					from: string;
					to: string;
				};
				export type StorageData = {
					total_size: number;
					size_unknown: number;
					average_photo_size: number | null;
					average_video_size: number | null;
				};
				export type TimeSpanData = {
					first: App.Http.Resources.Insights.CapturePointData | null;
					last: App.Http.Resources.Insights.CapturePointData | null;
					busiest_day: App.Http.Resources.Insights.BusiestDayData | null;
					days_with_photos: number;
					calendar_days: number;
					undated: number;
					longest_break: App.Http.Resources.Insights.SpanData | null;
					longest_daily_streak: App.Http.Resources.Insights.SpanData | null;
					longest_weekly_streak: App.Http.Resources.Insights.SpanData | null;
				};
				export type TimelineEventData = {
					kind: App.Enum.TimelineEventKind;
					category: App.Enum.TimelineCategory;
					date: string;
					subject: string | null;
					value: number | null;
					photo_id: string | null;
				};
			}
			namespace Lightroom {
				export type LightroomEditResource = {
					camera_raw_version: string | null;
					process_version: string | null;
					camera_profile: string | null;
					is_monochrome: boolean;
					white_balance: string | null;
					temperature: number | null;
					tint: number | null;
					incremental_temperature: number | null;
					incremental_tint: number | null;
					exposure: number | null;
					contrast: number | null;
					highlights: number | null;
					shadows: number | null;
					whites: number | null;
					blacks: number | null;
					texture: number | null;
					clarity: number | null;
					dehaze: number | null;
					vibrance: number | null;
					saturation: number | null;
					tone_curve_name: string | null;
					has_local_adjustments: boolean;
					look: { name: string; amount: number } | null;
					tone_curves: {
						master: { input: number; output: number }[] | null;
						red: { input: number; output: number }[] | null;
						green: { input: number; output: number }[] | null;
						blue: { input: number; output: number }[] | null;
					} | null;
					parametric_curve: Record<string, number | null> | null;
					hsl: Record<
						string,
						{
							hue: number | null;
							saturation: number | null;
							luminance: number | null;
						} | null
					> | null;
					gray_mixer: Record<string, number | null> | null;
					color_grading: Record<string, number | null> | null;
					sharpening: Record<string, number | null> | null;
					noise_reduction: Record<string, number | null> | null;
					vignette: Record<string, number | null> | null;
					grain: Record<string, number | null> | null;
					lens_corrections: Record<string, number | string | boolean | null> | null;
					transform: Record<string, number | null> | null;
					calibration: Record<string, number | null> | null;
					crop: {
						top: number;
						left: number;
						bottom: number;
						right: number;
						angle: number;
					} | null;
					local_adjustments: {
						mask_groups: Record<string, unknown>[];
						brushes: Record<string, unknown>[];
						linear_gradients: Record<string, unknown>[];
						radial_gradients: Record<string, unknown>[];
						spots: Record<string, unknown>[];
					} | null;
				};
				export type LightroomEditResponse = {
					edit: App.Http.Resources.Lightroom.LightroomEditResource | null;
					can_export_preset: boolean;
				};
				export type LightroomEditsMaintenanceResource = {
					unchecked: number;
					failed: number;
				};
			}
			namespace Models {
				export type AccessPermissionResource = {
					id: number | null;
					user_id: number | null;
					user_group_id: number | null;
					username: string | null;
					user_group_name: string | null;
					album_title: string | null;
					album_id: string | null;
					grants_full_photo_access: boolean;
					grants_download: boolean;
					grants_upload: boolean;
					grants_edit: boolean;
					grants_delete: boolean;
					grants_move: boolean;
					grants_highlight: boolean;
					grants_cull: boolean;
				};
				export type AdminStatsResource = {
					photos_count: number;
					albums_count: number;
					users_count: number;
					storage_bytes: number;
					queued_jobs: number;
					failed_jobs_24h: number;
					last_successful_job_at: string | null;
					cached_at: string;
					errors: string[];
				};
				export type AdminUpdateStatusResource = {
					enabled: boolean;
					is_new_release_available: boolean;
					is_git_update_available: boolean;
					commits_behind: number | null;
					current_version: string | null;
					latest_version: string | null;
				};
				export type AlbumStatisticsResource = {
					visit_count: number;
					download_count: number;
					shared_count: number;
				};
				export type BreadcrumbItemResource = {
					id: string | null;
					title: string;
					slug: string | null;
				};
				export type ClusterPreviewResource = {
					cluster_label: number;
					face_count: number;
					sample_crop_urls: string[];
				};
				export type ColourPaletteResource = {
					colour_1: string;
					colour_2: string;
					colour_3: string;
					colour_4: string;
					colour_5: string;
				};
				export type ConfigCategoryResource = {
					cat: string;
					name: string;
					description: string;
					configs: App.Http.Resources.Models.ConfigResource[];
					priority: number;
				};
				export type ConfigResource = {
					key: string;
					type: App.Enum.ConfigType | string;
					value: string;
					is_set: boolean;
					documentation: string;
					details: string;
					is_expert: boolean;
					require_se: boolean;
					order: number | null;
					required_keys: string[];
					is_site_image: boolean;
					preview_url: string | null;
				};
				export type ContactMessageResource = {
					id: number;
					name: string;
					email: string;
					message: string;
					is_read: boolean;
					created_at: string;
				};
				export type ContactMessageSubmitResource = {
					success: boolean;
					message: string;
				};
				export type FaceResource = {
					id: string;
					photo_id: string;
					person_id: string | null;
					x: number;
					y: number;
					width: number;
					height: number;
					confidence: number;
					laplacian_variance: number;
					is_dismissed: boolean;
					cluster_label: number | null;
					crop_url: string | null;
					person_name: string | null;
					person_age: App.Http.Resources.Models.PersonAgeResource | null;
					suggestions: App.Http.Resources.Models.FaceSuggestionResource[];
				};
				export type FaceSuggestionResource = {
					suggested_face_id: string;
					crop_url: string | null;
					person_name: string | null;
					confidence: number;
				};
				export type HeadAbstractAlbumResource = {
					config: App.Http.Resources.GalleryConfigs.AlbumConfig;
					resource:
						| App.Http.Resources.Models.HeadAlbumResource
						| App.Http.Resources.Models.HeadSmartAlbumResource
						| App.Http.Resources.Models.HeadTagAlbumResource
						| App.Http.Resources.Models.HeadPersonAlbumResource;
				};
				export type HeadAlbumResource = {
					id: string;
					title: string;
					slug: string | null;
					owner_name: string | null;
					owner_id: number | null;
					description: string | null;
					copyright: string | null;
					track_url: string | null;
					tracks: App.Http.Resources.Models.TrackResource[];
					license: string;
					header_id: string | null;
					parent_id: string | null;
					has_albums: boolean;
					num_children: number;
					num_photos: number;
					cover_id: string | null;
					policy: App.Http.Resources.Models.Utils.AlbumProtectionPolicy;
					rights: App.Http.Resources.Rights.AlbumRightsResource;
					preFormattedData: App.Http.Resources.Models.Utils.PreFormattedAlbumData;
					editable: App.Http.Resources.Editable.EditableBaseAlbumResource | null;
					is_pinned: boolean;
					statistics: App.Http.Resources.Models.AlbumStatisticsResource | null;
					breadcrumb: App.Http.Resources.Models.BreadcrumbItemResource[];
				};
				export type HeadPersonAlbumResource = {
					id: string;
					title: string;
					slug: string | null;
					owner_name: string | null;
					copyright: string | null;
					is_person_album: boolean;
					show_persons: App.Http.Resources.Models.Utils.PersonNameResource[];
					policy: App.Http.Resources.Models.Utils.AlbumProtectionPolicy;
					rights: App.Http.Resources.Rights.AlbumRightsResource;
					preFormattedData: App.Http.Resources.Models.Utils.PreFormattedAlbumData;
					editable: App.Http.Resources.Editable.EditableBaseAlbumResource | null;
					statistics: App.Http.Resources.Models.AlbumStatisticsResource | null;
				};
				export type HeadSmartAlbumResource = {
					id: string;
					title: string;
					policy: App.Http.Resources.Models.Utils.AlbumProtectionPolicy;
					rights: App.Http.Resources.Rights.AlbumRightsResource;
					preFormattedData: App.Http.Resources.Models.Utils.PreFormattedAlbumData;
					statistics: null;
				};
				export type HeadTagAlbumResource = {
					id: string;
					title: string;
					slug: string | null;
					owner_name: string | null;
					copyright: string | null;
					cover_id: string | null;
					is_tag_album: boolean;
					show_tags: string[];
					policy: App.Http.Resources.Models.Utils.AlbumProtectionPolicy;
					rights: App.Http.Resources.Rights.AlbumRightsResource;
					preFormattedData: App.Http.Resources.Models.Utils.PreFormattedAlbumData;
					editable: App.Http.Resources.Editable.EditableBaseAlbumResource | null;
					statistics: App.Http.Resources.Models.AlbumStatisticsResource | null;
				};
				export type JobHistoryResource = {
					username: string;
					status: "ready" | "success" | "failure" | "started" | "skipped";
					created_at: string;
					updated_at: string;
					job: string;
				};
				export type LandingFeaturedItemResource = {
					id: string;
					item_type: App.Enum.LandingFeaturedItemType;
					item_id: string;
					title: string | null;
					sort_order: number;
					enabled: boolean;
					created_at: string;
					updated_at: string;
				};
				export type LandingLinkResource = {
					id: string;
					label: string;
					url: string;
					placement: App.Enum.LandingLinkPlacement;
					open_in_new_tab: boolean;
					sort_order: number;
					enabled: boolean;
					is_built_in: boolean;
					created_at: string;
					updated_at: string;
				};
				export type LightUserResource = {
					id: number;
					username: string;
				};
				export type LiveMetricsResource = {
					created_at: string;
					visitor_id: string;
					action: App.Enum.MetricsAction;
					photo_id: string | null;
					album_id: string;
					title: string;
					url: string | null;
				};
				export type ModerationEventResource = {
					id: number;
					photo_id: string;
					photo_title: string;
					thumb_url: string | null;
					owner_username: string;
					event: App.Enum.ModerationEvent;
					source: App.Enum.ModerationSource;
					username: string | null;
					created_at: string;
				};
				export type ModerationResource = {
					photo_id: string;
					title: string;
					thumb_url: string | null;
					owner_username: string;
					album_id: string | null;
					album_title: string | null;
					created_at: string;
					nsfw_status: string | null;
				};
				export type NsfwDetectionResource = {
					id: number;
					photo_id: string;
					label: string;
					confidence: number;
					bbox_x: number;
					bbox_y: number;
					bbox_width: number;
					bbox_height: number;
					is_block: boolean;
					is_review: boolean;
					is_sensitive: boolean;
				};
				export type NsfwFindingResource = {
					photo_id: string;
					title: string;
					thumb_url: string | null;
					owner_username: string;
					nsfw_status: string | null;
					is_validated: boolean;
					detections: App.Http.Resources.Models.NsfwDetectionResource[];
					albums: App.Http.Resources.Models.PhotoAlbumResource[];
					scanned_at: string | null;
				};
				export type PanoramaResource = {
					full_width: number;
					full_height: number;
					crop_left: number;
					crop_top: number;
				};
				export type PersonAgeResource = {
					years: number;
					months: number | null;
					is_approximate: boolean;
				};
				export type PersonResource = {
					id: string;
					name: string;
					user_id: number | null;
					is_searchable: boolean;
					representative_face_id: string | null;
					face_count: number;
					photo_count: number;
					representative_crop_url: string | null;
					birthdate: string | null;
					is_birthdate_hidden: boolean;
					is_age_hidden: boolean;
					current_age: App.Http.Resources.Models.PersonAgeResource | null;
					can_edit_birthdate: boolean;
				};
				export type PhotoAlbumResource = {
					id: string;
					title: string;
				};
				export type PhotoFacesResource = {
					faces: App.Http.Resources.Models.FaceResource[];
					hidden_face_count: number;
					rights: App.Http.Resources.Rights.PhotoRightsResource;
				};
				export type PhotoNsfwDetectionsResource = {
					detections: App.Http.Resources.Models.NsfwDetectionResource[];
					image_width: number;
					image_height: number;
				};
				export type PhotoRatingResource = {
					rating_user: number;
					rating_count: number;
					rating_avg: number;
				};
				export type PhotoResource = {
					id: string;
					album_id: string | null;
					created_at: string;
					description: string;
					is_highlighted: boolean;
					has_lightroom_edit: boolean;
					has_c2pa: boolean;
					license: App.Enum.LicenseType;
					live_photo_content_id: string | null;
					size_variants: App.Http.Resources.Models.SizeVariantsResouce;
					tags: App.Http.Resources.Tags.PhotoTagResource[];
					taken_at: string | null;
					taken_at_orig_tz: string | null;
					title: string;
					mime_type: string;
					updated_at: string;
					next_photo_id: string | null;
					previous_photo_id: string | null;
					preformatted: App.Http.Resources.Models.Utils.PreformattedPhotoData;
					precomputed: App.Http.Resources.Models.Utils.PreComputedPhotoData;
					timeline: App.Http.Resources.Models.Utils.TimelineData | null;
					palette: App.Http.Resources.Models.ColourPaletteResource | null;
					panorama: App.Http.Resources.Models.PanoramaResource | null;
					statistics: App.Http.Resources.Models.PhotoStatisticsResource | null;
					rating: App.Http.Resources.Models.PhotoRatingResource | null;
					face_count: number;
					is_validated: boolean;
					owner_id?: number;
					cull_status: App.Enum.CullStatus | null;
					colour_label: App.Enum.ColourLabel | null;
					watermark_tone: App.Enum.WatermarkTone | null;
				};
				export type PhotoStatisticsResource = {
					visit_count: number;
					download_count: number;
					favourite_count: number;
					shared_count: number;
					rating_count: number;
					rating_avg: number | null;
				};
				export type PhotoVersionResource = {
					size_variant_id: number;
					version: number;
					is_current: boolean;
					width: number;
					height: number;
					filesize: number;
					has_raw: boolean;
					thumb_url: string | null;
					compare_variant: "medium" | "original" | null;
				};
				export type PhotoVersionsResource = {
					photo_id: string;
					can_upload: boolean;
					versions: App.Http.Resources.Models.PhotoVersionResource[];
				};
				export type RenamerPreviewResource = {
					id: string;
					original: string;
					new: string;
				};
				export type RenamerRuleResource = {
					id: number;
					order: number;
					owner_id: number;
					rule: string;
					description: string;
					needle: string;
					replacement: string;
					mode: App.Enum.RenamerModeType;
					is_enabled: boolean;
					is_photo_rule: boolean;
					is_album_rule: boolean;
				};
				export type SecurityAdvisoryResource = {
					readonly cve_id: string | null;
					readonly ghsa_id: string;
					readonly summary: string;
					readonly cvss_score: number | null;
					readonly cvss_vector: string | null;
				};
				export type SiteImageResource = {
					value: string;
					url: string;
				};
				export type SizeVariantResource = {
					type: App.Enum.SizeVariantType;
					locale: string;
					filesize: string;
					height: number;
					width: number;
					url: string | null;
					is_watermarked: boolean;
				};
				export type SizeVariantsResouce = {
					raw: App.Http.Resources.Models.SizeVariantResource | null;
					original: App.Http.Resources.Models.SizeVariantResource | null;
					medium2x: App.Http.Resources.Models.SizeVariantResource | null;
					medium: App.Http.Resources.Models.SizeVariantResource | null;
					small2x: App.Http.Resources.Models.SizeVariantResource | null;
					small: App.Http.Resources.Models.SizeVariantResource | null;
					thumb2x: App.Http.Resources.Models.SizeVariantResource | null;
					thumb: App.Http.Resources.Models.SizeVariantResource | null;
					placeholder: App.Http.Resources.Models.SizeVariantResource | null;
					live: App.Http.Resources.Models.SizeVariantResource | null;
				};
				export type TargetAlbumResource = {
					id: string | null;
					title: string;
					original: string;
					short_title: string;
					thumb: string;
				};
				export type ThumbAlbumResource = {
					id: string;
					title: string;
					description: string | null;
					thumb: App.Http.Resources.Models.ThumbResource | null;
					is_nsfw: boolean;
					is_pinned: boolean;
					is_public: boolean;
					is_link_required: boolean;
					is_password_required: boolean;
					is_locked: boolean;
					is_tag_album: boolean;
					is_person_album: boolean;
					has_subalbum: boolean;
					num_subalbums: number;
					num_photos: number;
					created_at: string;
					formatted_min_max: string | null;
					owner: string | null;
					rights: App.Http.Resources.Rights.AlbumRightsResource;
					timeline: App.Http.Resources.Models.Utils.TimelineData | null;
				};
				export type ThumbResource = {
					id: string;
					mime_type: string;
					thumb: string | null;
					thumb2x: string | null;
					placeholder: string | null;
				};
				export type TrackResource = {
					id: number;
					name: string;
					url: string;
				};
				export type UploadStatusResource = {
					expected_id: string;
					status: App.Enum.UploadStatus;
					photo_id: string | null;
					message: string | null;
				};
				export type UserGroupResource = {
					id: number;
					name: string;
					description: string;
					members: App.Http.Resources.Models.UserMemberGroupResource[];
					rights: App.Http.Resources.Rights.UserGroupRightResource;
				};
				export type UserManagementResource = {
					id: number;
					username: string;
					may_administrate: boolean;
					may_upload: boolean;
					may_share: boolean;
					may_edit: boolean;
					may_use_mcp: boolean;
					may_edit_own_settings: boolean;
					is_owner: boolean;
					upload_trust_level: App.Enum.UserUploadTrustLevel;
					server_path: string | null;
					quota_kb: number | null;
					description: string | null;
					note: string | null;
					space: number | null;
				};
				export type UserMemberGroupResource = {
					id: number;
					username: string;
					role: App.Enum.UserGroupRole;
				};
				export type UserResource = {
					id: number | null;
					has_token: boolean | null;
					username: string | null;
					email: string | null;
					display_name: string | null;
					is_ldap: boolean;
					may_administrate: boolean;
					shared_albums_visibility: App.Enum.UserSharedAlbumsVisibility;
					mcp_url: string | null;
				};
				export type WebAuthnResource = {
					id: string;
					alias: string | null;
					created_at: string;
				};
				export type WebhookResource = {
					id: string;
					name: string;
					event: App.Enum.PhotoWebhookEvent;
					method: App.Enum.WebhookMethod;
					url: string;
					payload_format: App.Enum.WebhookPayloadFormat;
					has_secret: boolean;
					secret_header: string | null;
					enabled: boolean;
					send_photo_id: boolean;
					send_album_id: boolean;
					send_title: boolean;
					send_size_variants: boolean;
					size_variant_types: number[] | null;
					created_at: string;
					updated_at: string;
				};
				namespace Duplicates {
					export type Duplicate = {
						album_id: string;
						album_title: string;
						photo_id: string;
						photo_title: string;
						checksum: string;
						url: string | null;
					};
					export type DuplicateCount = {
						pure_duplicates: number;
						title_duplicates: number;
						duplicates_within_album: number;
					};
				}
				namespace Utils {
					export type AlbumProtectionPolicy = {
						is_public: boolean;
						is_link_required: boolean;
						is_nsfw: boolean;
						grants_full_photo_access: boolean;
						grants_download: boolean;
						grants_upload: boolean;
						grants_highlight: boolean;
						grants_cull: boolean;
						is_password_required: boolean;
					};
					export type HeaderFocusData = {
						x: number;
						y: number;
					};
					export type PersonNameResource = {
						id: string;
						name: string;
					};
					export type PreComputedPhotoData = {
						is_video: boolean;
						is_raw: boolean;
						is_livephoto: boolean;
						is_360: boolean;
						is_camera_date: boolean;
						has_exif: boolean;
						has_location: boolean;
						is_taken_at_modified: boolean;
						is_gps_modified: boolean;
						latitude: number | null;
						longitude: number | null;
						altitude: number | null;
					};
					export type PreFormattedAlbumData = {
						url: string | null;
						title: string;
						min_max_text: string | null;
						album_id: string;
						license: string;
						num_children: number;
						num_photos: number;
						created_at: string | null;
						description: string | null;
						copyright: string | null;
						palette: App.Http.Resources.Models.ColourPaletteResource | null;
						title_color: App.Enum.AlbumTitleColor | null;
						title_position: App.Enum.AlbumTitlePosition | null;
						header_photo_focus: App.Http.Resources.Models.Utils.HeaderFocusData | null;
						is_map_header: boolean;
					};
					export type PreformattedPhotoData = {
						created_at: string;
						taken_at: string | null;
						date_overlay: string;
						make: string | null;
						model: string | null;
						shutter: string;
						aperture: string;
						iso: string;
						lens: string;
						focal: string | null;
						duration: string;
						fps: string;
						filesize: string;
						resolution: string;
						latitude: string | null;
						longitude: string | null;
						altitude: string | null;
						location: string | null;
						license: string;
						description: string;
					};
					export type TimelineData = {
						time_date: string;
						format: string;
					};
					export type UserToken = {
						token: string;
					};
				}
			}
			namespace Oauth {
				export type OauthRegistrationData = {
					provider_type: App.Enum.OauthProvidersType;
					is_enabled: boolean;
					registration_route: string;
				};
			}
			namespace Rights {
				export type AlbumRightsResource = {
					can_edit: boolean;
					can_share: boolean;
					can_share_with_users: boolean;
					can_download: boolean;
					can_upload: boolean;
					can_move: boolean;
					can_move_content: boolean;
					can_merge: boolean;
					can_delete: boolean;
					can_transfer: boolean;
					can_access_original: boolean;
					can_pasword_protect: boolean;
					can_import_from_server: boolean;
					can_make_purchasable: boolean;
					can_view_album_people: boolean;
					can_trigger_scan: boolean;
					can_assign_face: boolean;
					can_batch_face_ops: boolean;
					can_highlight: boolean;
					can_cull: boolean;
					can_see_highlight: boolean;
					can_see_lightroom: boolean;
					can_export_lightroom_preset: boolean;
					can_see_c2pa: boolean;
					can_read_comments: boolean;
					can_comment: boolean;
				};
				export type GlobalRightsResource = {
					root_album: App.Http.Resources.Rights.RootAlbumRightsResource;
					settings: App.Http.Resources.Rights.SettingsRightsResource;
					user_management: App.Http.Resources.Rights.UserManagementRightsResource;
					user: App.Http.Resources.Rights.UserRightsResource;
					modules: App.Http.Resources.Rights.ModulesRightsResource;
				};
				export type ModulesRightsResource = {
					is_map_enabled: boolean;
					is_mod_frame_enabled: boolean;
					is_mod_flow_enabled: boolean;
					is_watermarker_enabled: boolean;
					is_watermarker_available: boolean;
					is_photo_timeline_enabled: boolean;
					is_mod_renamer_enabled: boolean;
					is_mod_webshop_enabled: boolean;
					is_mod_webhook_enabled: boolean;
					is_nsfw_classifier_enabled: boolean;
					is_face_overlay_enabled: boolean;
					is_face_recognition_warning_enabled: boolean;
					can_quick_name_faces: boolean;
					is_contact_enabled: boolean;
					messages_count: number;
					is_design_system_enabled: boolean;
				};
				export type PhotoRightsResource = {
					can_edit: boolean;
					can_download: boolean;
					can_access_full_photo: boolean;
					can_view_face_overlays: boolean;
					can_dismiss_face: boolean;
					can_assign_face: boolean;
					can_trigger_scan: boolean;
				};
				export type RootAlbumRightsResource = {
					can_edit: boolean;
					can_upload: boolean;
					can_share_with_users: boolean;
					can_see_live_metrics: boolean;
					can_import_from_server: boolean;
				};
				export type SettingsRightsResource = {
					can_edit: boolean;
					can_see_logs: boolean;
					can_see_diagnostics: boolean;
					can_update: boolean;
					can_access_dev_tools: boolean;
					can_acess_user_groups: boolean;
				};
				export type UserGroupRightResource = {
					can_edit: boolean;
					can_manage: boolean;
				};
				export type UserManagementRightsResource = {
					can_create: boolean;
					can_list: boolean;
					can_edit: boolean;
					can_delete: boolean;
					can_edit_server_path: boolean;
				};
				export type UserRightsResource = {
					can_edit: boolean;
				};
			}
			namespace Root {
				export type AuthConfig = {
					readonly oauthProviders: App.Enum.OauthProvidersType[];
					readonly u2f_enabled: boolean;
				};
				export type VersionResource = {
					version: string | null;
					is_new_release_available: boolean;
					is_git_update_available: boolean;
				};
			}
			namespace Search {
				export type InitResource = {
					search_minimum_length: number;
					photo_layout: App.Enum.PhotoLayoutType;
				};
				export type ResultsResource = {
					albums: App.Http.Resources.Models.ThumbAlbumResource[];
					photos: App.Http.Resources.Models.PhotoResource[];
					current_page: number;
					from: number;
					last_page: number;
					per_page: number;
					to: number;
					total: number;
				};
			}
			namespace Shop {
				export type CatalogResource = {
					album_purchasable: App.Http.Resources.Shop.PurchasableResource | null;
					children_purchasables: App.Http.Resources.Shop.PurchasableResource[];
					photo_purchasables: App.Http.Resources.Shop.PurchasableResource[];
				};
				export type CatalogueSizesResource = {
					print_sizes: App.Http.Resources.Shop.PurchasablePrintSizeResource[];
					pixel_sizes: App.Http.Resources.Shop.PurchasablePixelSizeResource[];
				};
				export type CheckoutOptionResource = {
					currency: string;
					allow_guest_checkout: boolean;
					is_offline: boolean;
					terms_url: string;
					privacy_url: string;
					payment_providers: App.Enum.OmnipayProviderType[];
					mollie_profile_id: string;
					stripe_public_key: string;
					paypal_client_id: string;
					is_test_mode: boolean;
					is_lycheeorg_disclaimer_enabled: boolean;
				};
				export type CheckoutResource = {
					readonly is_success: boolean;
					readonly is_redirect: boolean;
					readonly redirect_url: string | null;
					readonly complete_url: string | null;
					readonly message: string;
					readonly order: App.Http.Resources.Shop.OrderResource | null;
				};
				export type ConfigOptionResource = {
					currency: string;
					default_price_cents: number;
					default_license: App.Enum.PurchasableLicenseType;
					default_size: App.Enum.PurchasableSizeVariantType;
				};
				export type EditablePurchasableResource = {
					purchasable_id: number;
					album_id: string | null;
					album_title: string | null;
					photo_id: string | null;
					photo_title: string | null;
					photo_url: string | null;
					prices: App.Http.Resources.Shop.PriceResource[] | null;
					print_sizes: App.Http.Resources.Shop.PurchasablePrintSizeResource[];
					pixel_sizes: App.Http.Resources.Shop.PurchasablePixelSizeResource[];
					owner_notes: string | null;
					description: string | null;
					is_active: boolean;
				};
				export type OrderItemResource = {
					id: number;
					order_id: number;
					purchasable_id: number | null;
					album_id: string | null;
					photo_id: string | null;
					title: string;
					license_type: App.Enum.PurchasableLicenseType;
					price: string;
					size_variant_type: App.Enum.PurchasableSizeVariantType;
					item_notes: string | null;
					content_url: string | null;
					is_print: boolean;
					print_size_id: number | null;
					print_width: number | null;
					print_height: number | null;
					print_unit: string | null;
					print_paper_type: string | null;
					pixel_size_id: number | null;
					pixel_width: number | null;
					pixel_height: number | null;
					album_title: string | null;
					thumb_url: string | null;
				};
				export type OrderResource = {
					id: number;
					provider: App.Enum.OmnipayProviderType | null;
					transaction_id: string;
					username: string | null;
					email: string | null;
					status: App.Enum.PaymentStatusType;
					amount: string;
					paid_at: string | null;
					created_at: string | null;
					updated_at: string | null;
					comment: string | null;
					items: App.Http.Resources.Shop.OrderItemResource[] | null;
					can_process_payment: boolean;
					shipping_street_name: string | null;
					shipping_street_number: string | null;
					shipping_additional_info: string | null;
					shipping_city: string | null;
					shipping_post_code: string | null;
					shipping_country: string | null;
				};
				export type PixelSizeResource = {
					id: number;
					label: string;
					width: number;
					height: number;
					is_active: boolean;
				};
				export type PriceResource = {
					size_variant: App.Enum.PurchasableSizeVariantType;
					license_type: App.Enum.PurchasableLicenseType;
					price: string;
					price_cents: number;
				};
				export type PrintSizeResource = {
					id: number;
					label: string;
					width: number;
					height: number;
					unit: string;
					paper_type: string | null;
					is_active: boolean;
				};
				export type PurchasablePixelSizeResource = {
					id: number;
					pixel_size_id: number;
					label: string;
					width: number;
					height: number;
					price: string;
					price_cents: number;
					license_type: App.Enum.PurchasableLicenseType;
				};
				export type PurchasablePrintSizeResource = {
					id: number;
					print_size_id: number;
					label: string;
					width: number;
					height: number;
					unit: string;
					paper_type: string | null;
					price: string;
					price_cents: number;
				};
				export type PurchasableResource = {
					purchasable_id: number;
					album_id: string | null;
					photo_id: string | null;
					prices: App.Http.Resources.Shop.PriceResource[] | null;
					description: string;
					is_active: boolean;
				};
			}
			namespace Statistics {
				export type Album = {
					id: string;
					username: string;
					title: string;
					is_nsfw: boolean;
					left: number;
					right: number;
					num_photos: number;
					num_descendants: number;
					size: number;
				};
				export type CountsData = {
					data: App.Http.Resources.Statistics.DayCount[];
					low_number_of_shoots_per_day: number;
					medium_number_of_shoots_per_day: number;
					high_number_of_shoots_per_day: number;
					min_created_at: string;
					min_taken_at: string;
				};
				export type DayCount = {
					date: string;
					count: number;
				};
				export type Sizes = {
					type: App.Enum.SizeVariantType;
					label: string;
					size: number;
				};
			}
			namespace Tags {
				export type PhotoTagResource = {
					id: number;
					name: string;
				};
				export type TagResource = {
					id: number;
					name: string;
					num_photos: number;
					num_albums: number;
				};
				export type TagWithPhotosAndAlbumsResource = {
					id: number;
					name: string;
					photos: App.Http.Resources.Models.PhotoResource[];
					albums: App.Http.Resources.Models.ThumbAlbumResource[];
				};
				export type TagsResource = {
					can_edit: boolean;
					tags: App.Http.Resources.Tags.TagResource[];
				};
			}
			namespace Timeline {
				export type InitResource = {
					photo_layout: App.Enum.PhotoLayoutType;
					is_timeline_page_enabled: boolean;
					config: App.Http.Resources.GalleryConfigs.RootConfig;
					rights: App.Http.Resources.Rights.RootAlbumRightsResource;
				};
				export type TimelineResource = {
					photos: App.Http.Resources.Models.PhotoResource[];
					current_page: number;
					from: number;
					last_page: number;
					per_page: number;
					to: number;
					total: number;
				};
			}
			namespace V3 {
				export type AlbumAccessPermissionResource = {
					album_ids: string[];
					album_titles: string[];
					_lft: number[];
					_rgt: number[];
					owner_ids: number[];
					owner_names: string[];
					permission_ids: (number | null)[];
					user_ids: (number | null)[];
					user_names: (string | null)[];
					group_ids: (number | null)[];
					group_names: (string | null)[];
					grants_full_photo_accesses: (boolean | null)[];
					grants_downloads: (boolean | null)[];
					grants_uploads: (boolean | null)[];
					grants_edits: (boolean | null)[];
					grants_deletes: (boolean | null)[];
					grants_moves: (boolean | null)[];
					grants_highlights: (boolean | null)[];
					grants_culls: (boolean | null)[];
				};
				export type AlbumBucketResource = {
					bucket_ids: string[];
					counts: number[];
					labels: string[];
					bucketable: boolean;
				};
				export type AlbumCategoryResource = {
					ids: string[];
					titles: string[];
					cover_ids: (string | null)[];
					owner_ids: string[];
				};
				export type AlbumCategoryRightsResource = {
					ids: string[];
					grants_edit: boolean[];
					grants_download: boolean[];
					grants_delete: boolean[];
				};
				export type AlbumDataResource = {
					ids: string[];
					titles: string[];
					descriptions: string[];
					cover_ids: (string | null)[];
					bucket_ids: string[];
					owner_ids: string[];
					is_password_requireds: boolean[];
					is_nsfws: boolean[];
					is_pinneds: boolean[];
					is_publics: boolean[];
					is_link_requireds: boolean[];
					has_subalbums: boolean[];
					num_photos: number[];
					num_subalbums: number[];
					created_ats: string[];
					min_taken_ats: (string | null)[];
					max_taken_ats: (string | null)[];
				};
				export type AlbumExifStatisticsResource = {
					lens: App.Http.Resources.V3.ExifCountsResource;
					shutter: App.Http.Resources.V3.ExifCountsResource;
					aperture: App.Http.Resources.V3.ExifCountsResource;
					iso: App.Http.Resources.V3.ExifCountsResource;
					model: App.Http.Resources.V3.ExifCountsResource;
				};
				export type AlbumListBulkEditFieldsResource = {
					owner_ids: number[];
					owner_names: string[];
					descriptions: (string | null)[];
					copyrights: (string | null)[];
					licenses: string[];
					photo_layouts: (string | null)[];
					photo_sorting_cols: (string | null)[];
					photo_sorting_orders: (string | null)[];
					album_sorting_cols: (string | null)[];
					album_sorting_orders: (string | null)[];
					album_thumb_aspect_ratios: (string | null)[];
					album_timelines: (string | null)[];
					photo_timelines: (string | null)[];
					is_nsfws: boolean[];
					is_publics: boolean[];
					is_link_requireds: boolean[];
					grants_full_photo_accesses: boolean[];
					grants_downloads: boolean[];
					grants_uploads: boolean[];
					created_ats: string[];
					min_taken_ats: (string | null)[];
					max_taken_ats: (string | null)[];
				};
				export type AlbumListResource = {
					ids: string[];
					titles: string[];
					_lft: number[];
					_rgt: number[];
					cover_ids: (string | null)[];
					can_edits: boolean[];
					parent_ids: (string | null)[] | null;
					bulk_edit: App.Http.Resources.V3.AlbumListBulkEditFieldsResource | null;
				};
				export type AlbumRightsResource = {
					owner_id?: string;
					can_delete_children: boolean;
					can_move_children: boolean;
					ids: string[];
					grants_edit: boolean[];
					grants_download: boolean[];
					grants_move: boolean[];
				};
				export type AlbumRootConfigResource = {
					config: App.Http.Resources.GalleryConfigs.RootConfig;
					rights: App.Http.Resources.Rights.RootAlbumRightsResource;
				};
				export type AssetUrlResource = {
					url: string;
				};
				export type ExifCountsResource = {
					keys: string[];
					counts: number[];
				};
				export type FaceQueueResource = {
					ids: string[];
					photo_ids: string[];
					xs: number[];
					ys: number[];
					widths: number[];
					heights: number[];
					crop_urls: (string | null)[];
					cluster_labels: (number | null)[];
					suggested_person_ids: (string | null)[];
					suggested_person_names: (string | null)[];
					laplacian_variances: number[];
					is_truncated: boolean;
				};
				export type FlowListResource = {
					ids: string[];
					titles: string[];
					descriptions: string[];
					cover_ids: (string | null)[];
					owner_names: (string | null)[];
					is_nsfws: boolean[];
					num_photos: number[];
					num_children: number[];
					min_max_texts: (string | null)[];
					published_created_ats: string[];
					diff_published_created_ats: string[];
					statistics: (App.Http.Resources.Models.AlbumStatisticsResource | null)[];
				};
				export type LiveMetricsListResource = {
					created_ats: string[];
					actions: App.Enum.MetricsAction[];
					album_ids: string[];
					photo_ids: (string | null)[];
					titles: string[];
					thumb_photo_ids: (string | null)[];
					counts: number[];
					is_truncated: boolean;
				};
				export type MapBucketResource = {
					bucket_ids: string[];
					counts: number[];
					centroid_latitudes: number[];
					centroid_longitudes: number[];
					singleton_photos: App.Http.Resources.V3.MapPhotoResource;
				};
				export type MapPhotoResource = {
					ids: string[];
					album_ids: (string | null)[];
					titles: string[];
					taken_ats: (string | null)[];
					latitudes: number[];
					longitudes: number[];
				};
				export type MapPointResource = {
					ids: string[];
					album_ids: (string | null)[];
					latitudes: number[];
					longitudes: number[];
				};
				export type PeopleListResource = {
					ids: string[];
					names: string[];
					face_counts: number[];
					crop_urls: (string | null)[];
				};
				export type PhotoBucketResource = {
					bucket_ids: string[];
					counts: number[];
					labels: string[];
					bucketable: boolean;
				};
				export type PhotoDetailResource = {
					ids: string[];
					descriptions: (string | null)[];
					preformatted_descriptions: string[];
					tags: string[][];
					rating_avgs: (number | null)[];
					licenses: string[];
					owner_ids: number[];
					nsfw_statuses: (string | null)[];
					updated_ats: string[];
					live_photo_content_ids: (string | null)[];
					panoramas: (App.Http.Resources.Models.PanoramaResource | null)[];
					face_counts: number[];
					is_camera_dates: boolean[];
					is_taken_at_modifieds: boolean[];
					palette: (App.Http.Resources.Models.ColourPaletteResource | null)[];
					size_variants: (App.Http.Resources.Models.SizeVariantsResouce | null)[];
					statistics: (App.Http.Resources.Models.PhotoStatisticsResource | null)[];
					makes?: (string | null)[];
					models?: (string | null)[];
					lenses?: (string | null)[];
					apertures?: (string | null)[];
					shutters?: (string | null)[];
					focals?: (string | null)[];
					isos?: (string | null)[];
					durations?: string[];
					fps?: string[];
					latitudes?: (number | null)[];
					longitudes?: (number | null)[];
					altitudes?: (number | null)[];
					is_gps_modifieds?: boolean[];
					locations?: (string | null)[];
					has_lightroom_edits: boolean[];
					has_c2pa: boolean[];
					watermark_tones?: App.Enum.WatermarkTone[];
				};
				export type PhotoPlaceholderResource = {
					ids: string[];
					placeholders: string[];
				};
				export type PhotoRatioResource = {
					ids: string[];
					titles: string[];
					mime_types: string[];
					bucket_ids: string[];
					ratios: number[];
					owner_ids: number[];
					is_highlighteds: boolean[];
					is_validateds: boolean[];
					is_videos: boolean[];
					is_raws: boolean[];
					is_live_photos: boolean[];
					is_360s: boolean[];
					taken_ats: (string | null)[];
					created_ats: string[];
					taken_at_orig_tzs: (string | null)[];
					rating_avgs?: number[];
					rating_users?: (number | null)[];
					thumb_infos?: (string | null)[];
					tags?: string[][];
					cull_statuses?: App.Enum.CullStatus[];
					colour_labels?: (App.Enum.ColourLabel | null)[];
				};
				export type PhotoUrlResource = {
					ids: string[];
					grid_urls: (string | null)[];
					thumb_urls: (string | null)[];
				};
				export type SearchPhotoResource = {
					ids: string[];
					album_ids: string[];
					titles: string[];
					mime_types: string[];
					ratios: number[];
					owner_ids: number[];
					is_highlighteds: boolean[];
					is_validateds: boolean[];
					is_videos: boolean[];
					is_raws: boolean[];
					is_live_photos: boolean[];
					is_360s: boolean[];
					taken_ats: (string | null)[];
					created_ats: string[];
					taken_at_orig_tzs: (string | null)[];
					is_truncated: boolean;
					rating_avgs?: number[];
					rating_users?: (number | null)[];
					thumb_infos?: (string | null)[];
					tags?: string[][];
				};
			}
		}
	}
}
declare namespace Illuminate {
	export type CursorPaginator<TKey, TValue> = {
		data: TKey extends string ? Record<TKey, TValue> : TValue[];
		links: {
			url: string | null;
			label: string;
			active: boolean;
		}[];
		meta: {
			path: string;
			per_page: number;
			next_cursor: string | null;
			next_page_url: string | null;
			prev_cursor: string | null;
			prev_page_url: string | null;
		};
	};
	export type CursorPaginatorInterface<TKey, TValue> = Illuminate.CursorPaginator<TKey, TValue>;
	export type LengthAwarePaginator<TKey, TValue> = {
		data: TKey extends string ? Record<TKey, TValue> : TValue[];
		links: {
			url: string | null;
			label: string;
			active: boolean;
		}[];
		meta: {
			total: number;
			current_page: number;
			first_page_url: string;
			from: number | null;
			last_page: number;
			last_page_url: string;
			next_page_url: string | null;
			path: string;
			per_page: number;
			prev_page_url: string | null;
			to: number | null;
		};
	};
	export type LengthAwarePaginatorInterface<TKey, TValue> = Illuminate.LengthAwarePaginator<TKey, TValue>;
}
declare namespace Spatie {
	namespace LaravelData {
		export type CursorPaginatedDataCollection<TKey, TValue> = Illuminate.CursorPaginator<TKey, TValue>;
		export type PaginatedDataCollection<TKey, TValue> = Illuminate.LengthAwarePaginator<TKey, TValue>;
	}
}
