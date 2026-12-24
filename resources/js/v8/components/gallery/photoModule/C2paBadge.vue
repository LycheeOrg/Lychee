<template>
	<!-- Feature 138, FR-138-13: the Content Credentials of this photo's file. -->
	<UPopover v-if="isShown" :content="{ align: 'end' }">
		<UTooltip :text="label">
			<UButton
				variant="ghost"
				color="neutral"
				:icon="tone.icon"
				:class="tone.colour"
				:aria-label="label"
				data-part="c2pa-badge"
				:data-tone="toneName"
			/>
		</UTooltip>
		<template #content>
			<div class="p-4 w-80 max-w-[90vw] max-h-(--reka-popover-content-available-height) overflow-y-auto">
				<h2 class="text-highlighted text-base font-bold mb-2">{{ $t("gallery.c2pa.title") }}</h2>
				<C2paPanel :verdict="verdict" :loading="isLoading" :failed="hasFailed" />
			</div>
		</template>
	</UPopover>
</template>

<script setup lang="ts">
/**
 * Feature 138, FR-138-13 (UI-138-01): a badge in the photo header for a
 * photo whose file carries Content Credentials, coloured by what their
 * validation found. Clicking it shows the summary.
 */
import { computed } from "vue";
import { trans } from "laravel-vue-i18n";
import C2paPanel from "@/v8/components/gallery/photoModule/C2paPanel.vue";
import { useC2pa } from "@/v8/composables/photo/c2pa";
import { C2PA_TONES, c2paStateKey, c2paTone } from "@/v8/utils/c2pa";

const { isShown, verdict, isLoading, hasFailed } = useC2pa();

const toneName = computed(() => c2paTone(verdict.value));
const tone = computed(() => C2PA_TONES[toneName.value]);
const label = computed(() => (verdict.value ? trans(`gallery.c2pa.states.${c2paStateKey(verdict.value)}`) : trans("gallery.c2pa.title")));
</script>
