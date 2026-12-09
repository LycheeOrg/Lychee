<template>
	<!-- Feature 129, Q-129-44 B, UI-129-12: the open photo's pick or reject, top left, a half-transparent circle. -->
	<span
		v-if="badge !== undefined"
		class="absolute top-4 ltr:left-4 rtl:right-4 z-20 pointer-events-none flex items-center justify-center size-10 rounded-full text-white opacity-50"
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
