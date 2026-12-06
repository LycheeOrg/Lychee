import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";
import { CullStatus } from "@/utils/cullStatus";
import { storeToRefs } from "pinia";
import { computed, type Ref } from "vue";

export function usePhotoFlags(photo: Ref<App.Http.Resources.Models.PhotoResource>, isCoverId: Ref<boolean>, isHeaderId: Ref<boolean>) {
	const lycheeStore = useLycheeStateStore();
	const userStore = useUserStore();
	const albumStore = useAlbumStore();

	const { is_highlighted_flag_enabled, is_cover_id_flag_enabled, is_header_id_flag_enabled, is_validated_flag_enabled } = storeToRefs(lycheeStore);

	// In a regular album its highlight right; elsewhere read-only for editors (Feature 129, FR-129-08).
	const canHighlight = computed(() => albumStore.rights?.can_highlight || albumStore.rights?.can_edit);

	const showHighlightedFlag = computed(() => is_highlighted_flag_enabled.value && photo.value.is_highlighted && canHighlight.value);

	const showCoverIdFlag = computed(() => is_cover_id_flag_enabled.value && userStore.isLoggedIn && isCoverId.value);

	const showHeaderIdFlag = computed(() => is_header_id_flag_enabled.value && userStore.isLoggedIn && isHeaderId.value);

	const showValidatedFlag = computed(() => is_validated_flag_enabled.value && !photo.value.is_validated);

	// Feature 129, FR-129-13: the fields only come for curators on Pro.
	const colourLabel = computed<App.Enum.ColourLabel | null>(() => (lycheeStore.is_pro_enabled ? (photo.value.colour_label ?? null) : null));
	const isPicked = computed(() => lycheeStore.is_pro_enabled && photo.value.cull_status === CullStatus.PICKED);
	const isRejected = computed(() => lycheeStore.is_pro_enabled && photo.value.cull_status === CullStatus.REJECTED);

	return {
		showHighlightedFlag,
		showCoverIdFlag,
		showHeaderIdFlag,
		showValidatedFlag,
		colourLabel,
		isPicked,
		isRejected,
	};
}
