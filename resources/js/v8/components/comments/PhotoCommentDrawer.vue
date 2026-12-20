<template>
	<USidebar
		v-model:open="open"
		id="lychee_comments_container"
		:side="isLTR() ? 'left' : 'right'"
		:style="{ '--sidebar-width': '22rem' }"
		:ui="{
			container:
				'border-r-0 bg-white dark:bg-neutral-900' +
				(is_full_screen ? '' : ' top-(--ui-header-height) h-[calc(100%-var(--ui-header-height))]'),
			gap: 'h-[calc(100%-var(--ui-header-height))]',
			body: 'p-0 sm:p-0 gap-0',
			header: 'hidden',
		}"
		:aria-label="$t('comments.title_photo')"
		:menu="{ ui: { content: SCROLLING_DRAWER_CLASS } }"
	>
		<!-- `ui.header` is hidden: on phones the sidebar adds a header with a second close button, and the panel has its own. -->
		<CommentPanel
			v-if="albumId !== undefined && photoId !== undefined"
			ref="panel"
			:album-id="albumId"
			:photo-id="photoId"
			:can-comment="albumStore.rights?.can_comment === true"
			:active="open"
			@close="open = false"
		/>
	</USidebar>
</template>

<script setup lang="ts">
/**
 * Feature 133 (FR-133-09, UI-133-03): the comments of the open photo, on the
 * start side of the photo view (D8); the details and Lightroom drawers stay
 * on the end side. Same open state as the album page's column (D7).
 */
import { computed, useTemplateRef } from "vue";
import { storeToRefs } from "pinia";
import CommentPanel from "@/v8/components/comments/CommentPanel.vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { usePhotoStore } from "@/stores/PhotoState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useLtRorRtL } from "@/utils/Helpers";
import { SCROLLING_DRAWER_CLASS } from "@/v8/utils/wheelTarget";
import { useFocusReturn } from "@/v8/composables/comments/useFocusReturn";

const { isLTR } = useLtRorRtL();
const albumStore = useAlbumStore();
const photoStore = usePhotoStore();
const togglablesStateStore = useTogglablesStateStore();
const { isCommentsOpen, is_full_screen } = storeToRefs(togglablesStateStore);

const albumId = computed(() => albumStore.album?.id);
const photoId = computed(() => photoStore.photo?.id);

const open = computed({
	get: () => isCommentsOpen.value && albumStore.rights?.can_read_comments === true,
	set: (value: boolean) => (value ? togglablesStateStore.openComments() : togglablesStateStore.closeComments()),
});

// NFR-133-04: focus into the drawer on open, back to the dock button on close.
const panel = useTemplateRef<{ $el: HTMLElement }>("panel");
useFocusReturn(open, () => panel.value?.$el ?? null);
</script>
