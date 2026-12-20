<template>
	<div class="flex flex-col gap-3">
		<p class="text-center text-sm text-muted">{{ $t("comments.moderation_description") }}</p>
		<div class="flex flex-wrap items-center justify-between gap-2">
			<div class="flex items-center gap-2 text-sm">
				<span v-if="albumFilter !== null" class="flex items-center gap-1 rounded-md bg-elevated px-2 py-1" data-part="album-chip">
					{{ $t("comments.album") }}: {{ albumFilter.title }}
					<UButton
						size="xs"
						variant="ghost"
						color="neutral"
						icon="lucide:x"
						square
						:aria-label="$t('comments.all_albums')"
						@click="filterBy(null)"
					/>
				</span>
				<span data-part="selected-count" class="text-muted">
					{{ selection.selected.length }} {{ $t("comments.selected") }}
					<span v-if="selection.selected.length >= MAX_SELECTION" class="text-warning-600">· {{ $t("comments.selection_full") }}</span>
				</span>
			</div>
			<UButton
				size="sm"
				color="error"
				icon="lucide:trash"
				:disabled="selection.selected.length === 0"
				data-part="delete-selected"
				@click="deleteSelected"
			>
				{{ $t("comments.delete_selected") }}
			</UButton>
		</div>
		<div v-if="loading && items.length === 0" class="flex items-center justify-center gap-2 py-8 text-muted">
			<LycheeLoadingIcon fast class="inline-block" />
			{{ $t("comments.loading") }}
		</div>
		<p v-else-if="items.length === 0 && !failed" class="py-8 text-center text-muted">{{ $t("comments.empty") }}</p>
		<div v-else-if="items.length > 0" class="max-h-[65vh] overflow-y-auto">
			<table class="w-full text-sm">
				<thead class="sticky top-0 bg-default text-start text-xs text-muted">
					<tr>
						<th class="w-8 p-2"></th>
						<th class="p-2 text-start">{{ $t("comments.date") }}</th>
						<th class="p-2 text-start">{{ $t("comments.album") }}</th>
						<th class="p-2 text-start">{{ $t("comments.photo") }}</th>
						<th class="p-2 text-start">{{ $t("comments.author") }}</th>
						<th class="p-2 text-start">{{ $t("comments.title") }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in items" :key="row.comment.id" class="border-t border-default align-top" data-part="row">
						<td class="p-2">
							<button
								type="button"
								role="checkbox"
								class="cursor-pointer"
								:aria-checked="isSelected(row.comment.id)"
								:aria-label="$t('comments.select_one')"
								data-part="select"
								@click="(event: MouseEvent) => select(row.comment.id, event.shiftKey)"
							>
								<UIcon
									:name="isSelected(row.comment.id) ? 'lucide:square-check' : 'lucide:square'"
									class="size-4"
									:class="isSelected(row.comment.id) ? 'text-primary' : 'text-muted'"
								/>
							</button>
						</td>
						<td class="p-2 whitespace-nowrap text-muted">{{ formatDate(row.comment.created_at) }}</td>
						<td class="p-2">
							<button
								type="button"
								class="cursor-pointer text-start hover:underline"
								data-part="album-filter"
								@click="filterBy({ id: row.comment.album_id, title: row.album_title })"
							>
								{{ row.album_title }}
							</button>
						</td>
						<td class="p-2">
							<Thumb
								v-if="row.comment.photo_id !== null"
								:album-id="row.comment.album_id"
								:photo-id="row.comment.photo_id"
								type="thumb"
								class="size-8 rounded object-cover"
							/>
						</td>
						<td class="p-2">
							{{ row.comment.author_name ?? $t("comments.unknown_author") }}
							<span v-if="row.comment.is_guest" class="text-muted">({{ $t("comments.guest") }})</span>
						</td>
						<!-- NFR-133-02: text only. -->
						<td class="max-w-md p-2 break-words whitespace-pre-line">{{ row.comment.content }}</td>
					</tr>
				</tbody>
			</table>
		</div>
		<!-- The first page failed: only it may be asked for again, the rows shown may stand on old offsets. -->
		<div v-if="failed" class="flex flex-col items-center gap-2 py-2" data-part="load-failed">
			<p class="text-sm text-warning-600">⚠ {{ $t("comments.load_failed") }}</p>
			<UButton size="sm" variant="ghost" color="neutral" icon="lucide:rotate-cw" :loading="loading" data-part="retry" @click="load(1)">
				{{ $t("comments.retry") }}
			</UButton>
		</div>
		<div v-else-if="page < lastPage" class="text-center">
			<UButton size="sm" variant="ghost" color="neutral" :loading="loading" data-part="load-more" @click="load(page + 1)">
				{{ $t("comments.load_more") }}
			</UButton>
		</div>
	</div>
</template>

<script setup lang="ts">
/**
 * Feature 133 (FR-133-12, UI-133-08): every stored comment for admins,
 * newest first, 100 per page (D20). A click selects a row, Shift-click the
 * range from the last clicked one, at most 500 (D12); clicking an album
 * title shows that album's comments only.
 */
import { onMounted, ref, watch } from "vue";
import { trans } from "laravel-vue-i18n";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import Thumb from "@/v8/components/thumbs/Thumb.vue";
import CommentService from "@/services/comment-service";
import { useAppToast } from "@/v8/composables/useAppToast";
import { useConfirmDialog } from "@/v8/composables/useConfirmDialog";
import { clickSelect, EMPTY_SELECTION, keepListed, MAX_SELECTION, type RangeSelection } from "@/v8/utils/shiftRangeSelection";

type Item = App.Http.Resources.Comment.CommentModerationItemResource;

const toast = useAppToast();
const { confirm } = useConfirmDialog();

const items = ref<Item[]>([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(false);
/** The first page failed to load: a retry is offered in place of "Load more". */
const failed = ref(false);
const albumFilter = ref<{ id: string; title: string } | null>(null);
const selection = ref<RangeSelection>(EMPTY_SELECTION);
let generation = 0;

// Rows the first page replaces leave the selection, even those selected while it was on its way.
watch(items, (list) => {
	selection.value = keepListed(
		selection.value,
		list.map((row) => row.comment.id),
	);
});

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short" });

function formatDate(iso: string): string {
	return dateFormat.format(new Date(iso));
}

function isSelected(id: number): boolean {
	return selection.value.selected.includes(id);
}

async function load(next: number = 1): Promise<void> {
	const current = ++generation;
	loading.value = true;
	if (next === 1) {
		failed.value = false;
	}
	try {
		const response = await CommentService.moderationList(next, albumFilter.value?.id);
		if (current !== generation) {
			return;
		}
		items.value = next === 1 ? response.data.items : [...items.value, ...response.data.items];
		page.value = response.data.current_page;
		lastPage.value = response.data.last_page;
	} catch {
		if (current !== generation) {
			return;
		}
		failed.value = next === 1;
		toast.add({ severity: "error", summary: trans("toasts.error"), detail: trans("comments.load_failed"), life: 3000 });
	} finally {
		if (current === generation) {
			loading.value = false;
		}
	}
}

// Nothing of the previous list stays under the new filter, even if its first page fails.
function filterBy(album: { id: string; title: string } | null): void {
	albumFilter.value = album;
	selection.value = EMPTY_SELECTION;
	items.value = [];
	page.value = 1;
	lastPage.value = 1;
	void load(1);
}

function select(id: number, shift: boolean): void {
	selection.value = clickSelect(
		items.value.map((row) => row.comment.id),
		selection.value,
		id,
		shift,
	);
}

async function deleteSelected(): Promise<void> {
	const ids = selection.value.selected;
	const confirmed = await confirm({
		title: trans("comments.delete_selected"),
		message: trans("comments.delete_selected_confirm"),
		acceptLabel: trans("comments.delete"),
		severity: "danger",
	});
	if (!confirmed) {
		return;
	}
	try {
		await CommentService.delete(ids);
	} catch {
		toast.add({ severity: "error", summary: trans("toasts.error"), detail: trans("comments.delete_failed"), life: 3000 });
		return;
	}
	const gone = new Set(ids);
	items.value = items.value.filter((row) => !gone.has(row.comment.id));
	selection.value = EMPTY_SELECTION;
	toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("comments.deleted"), life: 3000 });
	// The deleted rows shift the pages: start again from the first one, which also drops any page read before.
	// Until it is back (or if it fails) no "Load more" may ask for a page by the old offsets.
	page.value = 1;
	lastPage.value = 1;
	void load(1);
}

onMounted(() => void load(1));
</script>
