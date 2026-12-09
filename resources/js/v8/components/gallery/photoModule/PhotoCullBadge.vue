<template>
	<!-- Feature 129, Q-129-44 B, UI-129-12: the open photo's pick or reject, where thumbnails carry theirs. -->
	<span
		v-if="badge !== undefined"
		class="absolute top-0 ltr:left-6 rtl:right-6 z-20 pointer-events-none px-3 pt-3 pb-2 rounded-md rounded-t-none border border-t-0 border-white text-white shadow-md"
		:class="badge.class"
		:title="$t(badge.label)"
		:aria-label="$t(badge.label)"
		role="img"
	>
		<UIcon :name="badge.icon" class="size-6 block" />
	</span>
</template>
<script setup lang="ts">
import { usePhotoStore } from "@/stores/PhotoState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { CullStatus } from "@/utils/cullStatus";
import { storeToRefs } from "pinia";
import { computed } from "vue";

const photoStore = usePhotoStore();
const { is_slideshow_active } = storeToRefs(useTogglablesStateStore());

const BADGES: Partial<Record<App.Enum.CullStatus, { icon: string; class: string; label: string }>> = {
	[CullStatus.PICKED]: { icon: "lucide:check", class: "bg-green-600", label: "gallery.filter.picked" },
	[CullStatus.REJECTED]: { icon: "lucide:x", class: "bg-red-700", label: "gallery.filter.rejected" },
};

// `cull_status` is null for whoever `culling_visibility` does not name, and outside a regular album.
const badge = computed(() => {
	const status = photoStore.photo?.cull_status;
	if (is_slideshow_active.value || status === null || status === undefined) {
		return undefined;
	}
	return BADGES[status];
});
</script>
