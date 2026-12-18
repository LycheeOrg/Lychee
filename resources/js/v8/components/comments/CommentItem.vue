<template>
	<!-- D22: Nuxt UI's chat message, on the end side for the reader's own comments, the start side for others'; the tail points that way. -->
	<UChatMessage
		:id="String(comment.id)"
		:role="comment.is_own ? 'user' : 'assistant'"
		:parts="[{ type: 'text', text: comment.content }]"
		:side="comment.is_own ? 'right' : 'left'"
		variant="soft"
		:color="comment.is_own ? 'primary' : 'neutral'"
		compact
		:ui="ui"
		:data-side="comment.is_own ? 'end' : 'start'"
		data-part="comment"
	>
		<template #header>
			<div class="flex max-w-full items-baseline gap-2 px-1 text-xs">
				<button
					v-if="selectable"
					type="button"
					role="checkbox"
					class="shrink-0 cursor-pointer self-center"
					:aria-checked="selected"
					:aria-label="$t('comments.select_one')"
					data-part="select"
					@click="(event: MouseEvent) => emits('select', event.shiftKey)"
				>
					<UIcon
						:name="selected ? 'lucide:square-check' : 'lucide:square'"
						class="size-4"
						:class="selected ? 'text-primary' : 'text-muted'"
					/>
				</button>
				<span class="min-w-0 truncate font-semibold text-highlighted" data-part="author">
					{{ comment.author_name ?? $t("comments.unknown_author") }}
					<span v-if="comment.is_guest" class="font-normal text-muted">({{ $t("comments.guest") }})</span>
				</span>
				<span class="shrink-0 text-muted">
					<time :datetime="comment.created_at">{{ date }}</time>
					<span v-if="comment.edited_at !== null" class="ms-1" data-part="edited">({{ $t("comments.edited") }})</span>
				</span>
			</div>
		</template>
		<template v-if="showPhoto && comment.photo_id !== null" #leading>
			<button
				type="button"
				class="size-6 shrink-0 cursor-pointer overflow-hidden rounded"
				:aria-label="$t('comments.open_photo')"
				data-part="comment-photo"
				@click="openPhoto"
			>
				<Thumb :album-id="albumId" :photo-id="comment.photo_id" type="thumb" class="size-full object-cover" />
			</button>
		</template>
		<template #content>
			<span
				aria-hidden="true"
				class="absolute top-0 size-0 border-t-8"
				:class="
					comment.is_own
						? '-end-2 border-e-8 border-e-transparent border-t-primary/15'
						: '-start-2 border-s-8 border-s-transparent border-t-(--ui-bg-elevated)'
				"
			/>
			<div v-if="editing">
				<div data-part="edit-input">
					<UTextarea
						v-model="editDraft"
						autoresize
						:rows="2"
						:maxrows="8"
						class="w-full"
						:aria-label="$t('comments.edit')"
						@keydown.esc="blurOnEscape"
					/>
				</div>
				<div class="mt-1 flex justify-end gap-1">
					<UButton size="xs" variant="ghost" color="neutral" data-part="cancel" @click="emits('cancelEdit')">
						{{ $t("dialogs.button.cancel") }}
					</UButton>
					<UButton size="xs" :disabled="!canSave" data-part="save" @click="emits('save', editDraft)">{{ $t("comments.save") }}</UButton>
				</div>
			</div>
			<!-- D2, NFR-133-02: text interpolation only, never HTML. -->
			<p v-else class="text-sm break-words whitespace-pre-line" data-part="comment-content">{{ comment.content }}</p>
		</template>
		<!-- Under the bubble; on screens with a mouse they show on hover or focus, as Nuxt UI's chat does. -->
		<template v-if="hasActions" #actions>
			<UButton v-if="canReplyHere" size="xs" variant="ghost" color="neutral" icon="lucide:reply" data-part="reply" @click="reply">
				{{ $t("comments.reply") }}
			</UButton>
			<UButton
				v-if="canEdit"
				size="xs"
				variant="ghost"
				color="neutral"
				icon="lucide:pencil"
				square
				:aria-label="$t('comments.edit')"
				data-part="edit"
				@click="emits('startEdit')"
			/>
			<UButton
				v-if="canDelete"
				size="xs"
				variant="ghost"
				color="error"
				icon="lucide:trash"
				square
				:aria-label="$t('comments.delete')"
				data-part="delete"
				@click="emits('delete')"
			/>
		</template>
	</UChatMessage>
</template>

<script setup lang="ts">
/**
 * Feature 133: one comment of the panel (UI-133-01, UI-133-05), Nuxt UI's
 * chat message: on the end side for the reader's own comments, the start side for others'
 * (D22). Only the author edits (FR-133-13), the author and admins delete
 * (FR-133-10), the author only during the 10 minutes after posting (D23);
 * the album view offers "Reply" on comments about a photo (FR-133-14).
 * Escape leaves the edit box, as the writing box.
 */
import { computed, ref, watch } from "vue";
import Thumb from "@/v8/components/thumbs/Thumb.vue";
import { useAuthorTime } from "@/v8/composables/comments/useAuthorTime";
import { useUserStore } from "@/stores/UserState";
import { blurOnEscape, canSend } from "@/v8/utils/comments";

const props = defineProps<{
	comment: App.Http.Resources.Comment.CommentResource;
	albumId: string;
	/** Album view: the comment's photo shows and opens it. */
	showPhoto: boolean;
	/** Album view, with the right to write. */
	canReply: boolean;
	editing: boolean;
	/** Admin selection mode (D15). */
	selectable?: boolean;
	selected?: boolean;
}>();

const emits = defineEmits<{
	reply: [photoId: string];
	openPhoto: [photoId: string];
	startEdit: [];
	cancelEdit: [];
	save: [content: string];
	delete: [];
	/** `shift`: Shift was held, select the range (FR-133-12). */
	select: [shift: boolean];
}>();

const userStore = useUserStore();
const canReplyHere = computed(() => props.canReply && props.comment.photo_id !== null);
// D23: the author's actions go when their 10 minutes end, even with the panel left open; admins keep delete.
const authorTime = useAuthorTime(() => props.comment.changeable_until);
const canEdit = computed(() => props.comment.can_edit && authorTime.value);
const canDelete = computed(() => props.comment.can_delete && (userStore.isAdmin || authorTime.value));
const hasActions = computed(() => !props.editing && !props.selectable && (canReplyHere.value || canEdit.value || canDelete.value));
// The bubble keeps the panel's colours and the corner its tail leaves; an edit takes the full width.
// The photo goes on the side away from the tail: before the reader's own bubbles, after others'.
const ui = computed(() => ({
	leading: props.comment.is_own ? "" : "order-last",
	content: props.comment.is_own ? "rounded-se-none bg-primary/15 text-default" : "rounded-ss-none bg-elevated",
	body: props.editing ? "w-full" : "",
}));
const date = computed(() =>
	new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short" }).format(new Date(props.comment.created_at)),
);

const editDraft = ref("");
const canSave = computed(() => canSend(editDraft.value, null));
watch(
	() => props.editing,
	(editing) => editing && (editDraft.value = props.comment.content),
	{ immediate: true },
);

function reply(): void {
	if (props.comment.photo_id !== null) {
		emits("reply", props.comment.photo_id);
	}
}

function openPhoto(): void {
	if (props.comment.photo_id !== null) {
		emits("openPhoto", props.comment.photo_id);
	}
}
</script>
