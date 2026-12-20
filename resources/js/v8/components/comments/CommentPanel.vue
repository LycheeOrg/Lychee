<template>
	<section class="flex h-full min-h-0 flex-col outline-none" tabindex="-1" :aria-label="title" data-part="comment-panel">
		<header class="flex shrink-0 items-center justify-between gap-2 border-b border-default px-3 py-2">
			<h2 class="truncate text-sm font-semibold">{{ title }}</h2>
			<div class="flex items-center gap-1">
				<slot name="actions" />
				<UButton
					v-if="userStore.isAdmin && comments.length > 0"
					:icon="selecting ? 'lucide:list' : 'lucide:list-checks'"
					color="neutral"
					variant="ghost"
					size="sm"
					square
					:aria-label="selecting ? $t('comments.select_done') : $t('comments.select')"
					:aria-pressed="selecting"
					data-part="select-mode"
					@click="toggleSelecting"
				/>
				<UButton
					icon="lucide:x"
					color="neutral"
					variant="ghost"
					size="sm"
					square
					:aria-label="$t('comments.close')"
					data-part="close"
					@click="emits('close')"
				/>
			</div>
		</header>
		<div v-if="selecting" class="flex shrink-0 items-center justify-between gap-2 border-b border-default px-3 py-2 text-xs">
			<span data-part="selected-count">
				{{ selection.selected.length }} {{ $t("comments.selected") }}
				<span v-if="selection.selected.length >= MAX_SELECTION" class="text-warning-600">· {{ $t("comments.selection_full") }}</span>
			</span>
			<UButton
				size="xs"
				color="error"
				icon="lucide:trash"
				:disabled="selection.selected.length === 0"
				data-part="delete-selected"
				@click="deleteSelected"
			>
				{{ $t("comments.delete_selected") }}
			</UButton>
		</div>
		<div v-if="!isPhotoView" class="shrink-0 border-b border-default px-3 py-2" data-part="without-photo">
			<USwitch v-model="withoutPhoto" size="sm" :label="$t('comments.only_without_photo')" />
		</div>
		<!-- Positioned but not scrolling: the "scroll to the newest" button stays at the bottom of the visible list. -->
		<div class="relative flex min-h-0 flex-1 flex-col">
			<div class="min-h-0 flex-1 overflow-y-auto px-3 py-2" data-part="comment-list">
				<div v-if="nextCursor !== null" class="pb-2 text-center">
					<UButton size="xs" variant="ghost" color="neutral" :loading="loadingOlder" data-part="show-older" @click="loadOlder">{{
						$t("comments.show_older")
					}}</UButton>
				</div>
				<div v-if="loading" class="flex items-center gap-2 text-sm text-muted">
					<LycheeLoadingIcon fast class="inline-block" />
					{{ $t("comments.loading") }}
				</div>
				<p v-else-if="failed" class="text-sm text-warning-600">⚠ {{ $t("comments.load_failed") }}</p>
				<p v-else-if="comments.length === 0" class="text-sm text-muted" data-part="empty">
					{{ canComment ? $t("comments.empty_write") : $t("comments.empty") }}
				</p>
				<!-- Nuxt UI's chat list: it opens on the newest comment and offers a button back to it. -->
				<UChatMessages v-else ref="list" :ui="{ root: 'px-0' }" data-part="comments">
					<CommentItem
						v-for="comment in comments"
						:key="comment.id"
						:comment="comment"
						:album-id="albumId"
						:show-photo="!isPhotoView"
						:can-reply="canComment && !isPhotoView"
						:editing="editingId === comment.id"
						:selectable="selecting"
						:selected="selection.selected.includes(comment.id)"
						@select="(shift: boolean) => select(comment.id, shift)"
						@reply="reply"
						@open-photo="(photoId) => emits('openPhoto', photoId)"
						@start-edit="editingId = comment.id"
						@cancel-edit="editingId = null"
						@save="(content) => save(comment.id, content)"
						@delete="removeOne(comment.id)"
					/>
				</UChatMessages>
			</div>
		</div>
		<CommentComposer
			v-if="canComment"
			ref="composer"
			v-model:content="draft"
			v-model:guest-name="guestName"
			:album-id="albumId"
			:is-guest="isGuest"
			:reply-photo-id="replyPhotoId"
			:sending="sending"
			@clear-reply="replyPhotoId = null"
			@send="sendDraft"
		/>
		<p v-else class="shrink-0 border-t border-default px-3 py-2 text-xs text-muted" data-part="read-only">{{ $t("comments.read_only") }}</p>
	</section>
</template>

<script setup lang="ts">
/**
 * Feature 133 (FR-133-08, FR-133-09): the comments of an album, or of one of
 * its photos when `photoId` is set, oldest first (D5), with the writing box.
 * The album view adds the "Only comments without a photo" toggle (D17) and replies
 * about the photo of a comment (FR-133-14); the photo view writes about its
 * photo (D6).
 */
import { computed, nextTick, ref, useTemplateRef, watch } from "vue";
import { trans } from "laravel-vue-i18n";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import CommentItem from "@/v8/components/comments/CommentItem.vue";
import CommentComposer from "@/v8/components/comments/CommentComposer.vue";
import { useComments } from "@/v8/composables/comments/useComments";
import { useAppToast } from "@/v8/composables/useAppToast";
import { useConfirmDialog } from "@/v8/composables/useConfirmDialog";
import { useUserStore } from "@/stores/UserState";
import { canSend } from "@/v8/utils/comments";
import { clickSelect, EMPTY_SELECTION, keepListed, MAX_SELECTION, type RangeSelection } from "@/v8/utils/shiftRangeSelection";

const props = defineProps<{
	albumId: string;
	/** The photo view's photo; `null` in the album view. */
	photoId: string | null;
	canComment: boolean;
	/** Loads only while shown. */
	active: boolean;
}>();

const emits = defineEmits<{ close: []; openPhoto: [photoId: string] }>();

const userStore = useUserStore();
const toast = useAppToast();
const { confirm } = useConfirmDialog();

const isPhotoView = computed(() => props.photoId !== null);
const isGuest = computed(() => !userStore.isLoggedIn);
const title = computed(() => (isPhotoView.value ? trans("comments.title_photo") : trans("comments.title")));

const withoutPhoto = ref(false);
/** The list shown: a send that ends after the reader moved on (another photo, the toggle) leaves the new list alone. */
const listKey = (): string => `${props.albumId}|${props.photoId ?? ""}|${withoutPhoto.value}`;
const { comments, nextCursor, loading, loadingOlder, failed, loadOlder, send, edit, remove } = useComments(() => ({
	albumId: props.albumId,
	photoId: props.photoId ?? undefined,
	withoutPhoto: withoutPhoto.value,
	active: props.active,
}));

const draft = ref("");
const guestName = ref("");
const replyPhotoId = ref<string | null>(null);
const sending = ref(false);
const editingId = ref<number | null>(null);
// D15: admins select comments, a range with Shift, and delete them at once (FR-133-12).
const selecting = ref(false);
const selection = ref<RangeSelection>(EMPTY_SELECTION);

// A reply or an edit belongs to the list they were started on.
watch(
	() => [props.albumId, props.photoId],
	() => {
		replyPhotoId.value = null;
		editingId.value = null;
		selecting.value = false;
		selection.value = EMPTY_SELECTION;
	},
);

// A comment deleted here or in another panel (D21) leaves the selection.
watch(comments, (list) => {
	const listed = list.map((c) => c.id);
	selection.value = keepListed(selection.value, listed);
});

function failure(detail: string): void {
	toast.add({ severity: "error", summary: trans("toasts.error"), detail: trans(detail), life: 3000 });
}

const composer = useTemplateRef<InstanceType<typeof CommentComposer>>("composer");
const list = useTemplateRef<{ scrollToBottom: (smooth?: boolean) => void }>("list");

// A reply is written at once: the focus goes to the writing box.
function reply(photoId: string): void {
	replyPhotoId.value = photoId;
	composer.value?.focus();
}

// What is typed or picked while the comment is on its way stays for the next one.
async function sendDraft(): Promise<void> {
	const name = isGuest.value ? guestName.value.trim() : null;
	if (!canSend(draft.value, name)) {
		return;
	}
	const submitted = draft.value;
	const replyTo = replyPhotoId.value;
	const sentFrom = listKey();
	sending.value = true;
	const sent = await send(submitted.trim(), name, props.photoId ?? replyTo);
	sending.value = false;
	if (!sent) {
		failure("comments.send_failed");
		return;
	}
	if (draft.value === submitted) {
		draft.value = "";
	}
	if (replyPhotoId.value === replyTo) {
		replyPhotoId.value = null;
	}
	// The comment just sent is the newest: the list it was sent from shows it.
	await nextTick();
	if (listKey() === sentFrom) {
		list.value?.scrollToBottom();
	}
}

// The save closes its own editor only: another one may have opened meanwhile.
async function save(id: number, content: string): Promise<void> {
	if (!canSend(content, null)) {
		return;
	}
	if (await edit(id, content.trim())) {
		if (editingId.value === id) {
			editingId.value = null;
		}
		return;
	}
	failure("comments.save_failed");
}

function toggleSelecting(): void {
	selecting.value = !selecting.value;
	selection.value = EMPTY_SELECTION;
	editingId.value = null;
}

function select(id: number, shift: boolean): void {
	selection.value = clickSelect(
		comments.value.map((c) => c.id),
		selection.value,
		id,
		shift,
	);
}

async function deleteSelected(): Promise<void> {
	const confirmed = await confirm({
		title: trans("comments.delete_selected"),
		message: trans("comments.delete_selected_confirm"),
		acceptLabel: trans("comments.delete"),
		severity: "danger",
	});
	// Read once confirmed: another panel may have deleted some of them meanwhile (D21), and one unknown id fails the whole list.
	const ids = selection.value.selected;
	if (!confirmed || ids.length === 0) {
		return;
	}
	if (!(await remove(ids))) {
		failure("comments.delete_failed");
		return;
	}
	selecting.value = false;
	selection.value = EMPTY_SELECTION;
}

async function removeOne(id: number): Promise<void> {
	const confirmed = await confirm({
		title: trans("comments.delete_title"),
		message: trans("comments.delete_confirm"),
		acceptLabel: trans("comments.delete"),
		severity: "danger",
	});
	if (confirmed && !(await remove([id]))) {
		failure("comments.delete_failed");
	}
}
</script>
