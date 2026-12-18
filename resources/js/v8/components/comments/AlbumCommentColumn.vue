<template>
	<template v-if="isShown && albumId !== undefined">
		<div
			v-if="isDesktop"
			class="sticky top-(--ui-header-height) h-[calc(100svh-var(--ui-header-height))] w-(--nav-bar-width) shrink-0 overflow-hidden border-e border-default"
			data-part="comment-column"
		>
			<CommentPanel
				ref="panel"
				:album-id="albumId"
				:photo-id="null"
				:can-comment="canComment"
				:active="true"
				@close="close"
				@open-photo="openPhoto"
			/>
		</div>
		<USlideover v-else :open="true" :side="isLTR() ? 'left' : 'right'" @update:open="(open: boolean) => !open && close()">
			<template #content>
				<CommentPanel
					class="h-full"
					:album-id="albumId"
					:photo-id="null"
					:can-comment="canComment"
					:active="true"
					@close="close"
					@open-photo="openPhoto"
				/>
			</template>
		</USlideover>
	</template>
</template>

<script setup lang="ts">
/**
 * Feature 133 (FR-133-08, UI-133-01): the album's comments in the left column
 * of the album page, in place of the album tree (D16); a slide-over from the
 * start side on narrow screens, as the tree.
 */
import { computed, useTemplateRef, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { breakpointsTailwind, useBreakpoints } from "@vueuse/core";
import CommentPanel from "@/v8/components/comments/CommentPanel.vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { usePhotoRoute } from "@/composables/photo/photoRoute";
import { useFocusReturn } from "@/v8/composables/comments/useFocusReturn";
import { areCommentsShown } from "@/v8/utils/leftColumn";
import { useLtRorRtL } from "@/utils/Helpers";

const { isLTR } = useLtRorRtL();
const router = useRouter();
const route = useRoute();
const albumStore = useAlbumStore();
const togglablesStateStore = useTogglablesStateStore();
const { isCommentsOpen } = storeToRefs(togglablesStateStore);
const { photoRoute } = usePhotoRoute(router);
const isDesktop = useBreakpoints(breakpointsTailwind).greaterOrEqual("lg");

const albumId = computed(() => albumStore.album?.id);
const canComment = computed(() => albumStore.rights?.can_comment === true);
const isShown = computed(() => areCommentsShown(isCommentsOpen.value, albumStore.rights));

// NFR-133-04: the inline column takes the focus and gives it back; the slide-over does so itself.
const panel = useTemplateRef<{ $el: HTMLElement }>("panel");
useFocusReturn(
	() => isShown.value && isDesktop.value,
	() => panel.value?.$el ?? null,
);

function close(): void {
	togglablesStateStore.closeComments();
}

function openPhoto(photoId: string): void {
	router.push(photoRoute(photoId));
}

// Narrow screens: the slide-over covers the page, so it closes on navigation, as the tree's does.
watch(
	() => route.fullPath,
	() => {
		if (!isDesktop.value && isCommentsOpen.value) {
			close();
		}
	},
);
</script>
