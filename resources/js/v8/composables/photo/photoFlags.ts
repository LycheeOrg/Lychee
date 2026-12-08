import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";
import { CullStatus } from "@/utils/cullStatus";
import { COLOUR_LABEL_SHADOW } from "@/v8/composables/photo/culling";
import { storeToRefs } from "pinia";
import { computed, type Ref } from "vue";

export function usePhotoFlags(photo: Ref<App.Http.Resources.Models.PhotoResource>, isCoverId: Ref<boolean>, isHeaderId: Ref<boolean>) {
	const lycheeStore = useLycheeStateStore();
	const userStore = useUserStore();
	const albumStore = useAlbumStore();

	const { is_highlighted_flag_enabled, is_cover_id_flag_enabled, is_header_id_flag_enabled, is_validated_flag_enabled } = storeToRefs(lycheeStore);

	// Feature 129, FR-129-08: display only, whoever `highlight_visibility` names (Q-129-36, Q-129-37).
	const canSeeHighlight = computed(() => albumStore.rights?.can_see_highlight ?? false);

	const showHighlightedFlag = computed(() => is_highlighted_flag_enabled.value && photo.value.is_highlighted && canSeeHighlight.value);

	const showCoverIdFlag = computed(() => is_cover_id_flag_enabled.value && userStore.isLoggedIn && isCoverId.value);

	const showHeaderIdFlag = computed(() => is_header_id_flag_enabled.value && userStore.isLoggedIn && isHeaderId.value);

	const showValidatedFlag = computed(() => is_validated_flag_enabled.value && !photo.value.is_validated);

	// Feature 129, FR-129-13: the fields only come for curators, on every edition (Q-129-28).
	const colourLabel = computed<App.Enum.ColourLabel | null>(() => photo.value.colour_label ?? null);
	const isPicked = computed(() => photo.value.cull_status === CullStatus.PICKED);
	const isRejected = computed(() => photo.value.cull_status === CullStatus.REJECTED);
	// UI-129-04: the colour label is a glow around the thumbnail, no offset, every side (owner 2026-12-09).
	const shadowClass = computed(() =>
		colourLabel.value === null ? "shadow-md shadow-black/25" : `shadow-[0_0_12px_4px] ${COLOUR_LABEL_SHADOW[colourLabel.value]}`,
	);

	return {
		showHighlightedFlag,
		showCoverIdFlag,
		showHeaderIdFlag,
		showValidatedFlag,
		colourLabel,
		isPicked,
		isRejected,
		shadowClass,
	};
}
