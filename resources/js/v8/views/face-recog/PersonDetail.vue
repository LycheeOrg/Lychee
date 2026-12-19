<template>
	<div class="h-svh overflow-y-auto">
		<UHeader :toggle="false">
			<template #left>
				<UButton
					icon="lucide:chevron-left"
					color="neutral"
					variant="ghost"
					@click="
						() => {
							$router.push({ name: 'people' });
						}
					"
				/>
			</template>
			<template v-if="person">{{ person.name }}</template>
		</UHeader>

		<div v-if="loading" class="flex justify-center items-center mt-20">
			<LycheeLoadingIcon fast />
		</div>

		<template v-else-if="person">
			<!-- Person header -->
			<div class="flex flex-col sm:flex-row items-center gap-6 p-6 border-b border-default">
				<div class="w-24 h-24 rounded-full overflow-hidden bg-elevated flex items-center justify-center shrink-0">
					<img
						v-if="person.representative_crop_url"
						:src="person.representative_crop_url"
						:alt="person.name"
						class="w-full h-full object-cover"
					/>
					<UIcon v-else name="lucide:user" class="text-4xl text-muted" />
				</div>
				<div class="flex flex-col gap-2 text-center sm:text-left">
					<h1 v-if="!isEditing" class="text-2xl font-bold text-highlighted cursor-text" @click="canEdit && openEdit()">
						{{ person.name }}
						<UIcon v-if="canEdit" name="lucide:pencil" class="text-sm text-muted ml-2 opacity-50" />
					</h1>
					<UInput
						v-else
						v-model="editName"
						class="text-2xl font-bold"
						autofocus
						@keydown.enter="saveEdit"
						@keydown.escape="isEditing = false"
						@blur="saveEditIfChanged"
					/>
					<div class="text-muted text-sm">
						{{ $tChoice("people.photos_count", person.photo_count) }} &bull; {{ $tChoice("people.faces_count", person.face_count) }}
					</div>
					<!-- Birthdate and current age (Feature 128, FR-128-13) -->
					<div
						v-if="birthdateText !== ''"
						data-testid="person-birthdate"
						class="text-muted text-sm flex items-center gap-1.5 justify-center sm:justify-start"
					>
						<UIcon v-if="person.birthdate !== null" data-testid="birthdate-icon" name="lucide:cake" />
						<span>{{ birthdateText }}</span>
						<UTooltip v-if="person.can_edit_birthdate" :text="$t('people.birthdate.edit')">
							<UButton
								data-testid="birthdate-edit"
								icon="lucide:pencil"
								size="xs"
								color="neutral"
								variant="ghost"
								:aria-label="$t('people.birthdate.edit')"
								@click="isBirthdateDialogOpen = true"
							/>
						</UTooltip>
					</div>
					<UButton
						v-else-if="person.can_edit_birthdate"
						data-testid="birthdate-edit"
						icon="lucide:cake"
						size="xs"
						color="neutral"
						variant="ghost"
						class="w-fit mx-auto sm:mx-0"
						:label="$t('people.birthdate.add')"
						@click="isBirthdateDialogOpen = true"
					/>
					<UBadge v-if="!person.is_searchable" color="neutral" variant="subtle" class="w-fit mx-auto sm:mx-0">{{
						$t("people.not_searchable")
					}}</UBadge>
					<div v-if="canEdit" class="flex gap-2 flex-wrap justify-center sm:justify-start mt-2">
						<UTooltip v-if="!isBatchMode" :text="$t('people.batch_select')">
							<UButton icon="lucide:check-square" color="neutral" variant="ghost" @click="startBatchMode" />
						</UTooltip>
						<template v-else>
							<UButton :label="$t('people.batch_cancel')" color="neutral" variant="ghost" @click="cancelBatchMode" />
							<UButton
								:label="$t('people.batch_unassign')"
								icon="lucide:minus-circle"
								color="error"
								variant="ghost"
								:disabled="selectedPhotoIds.length === 0"
								:loading="batchLoading"
								@click="batchUnassign"
							/>
						</template>
						<UTooltip :text="$t('people.merge.title')">
							<UButton
								icon="lucide:shrink"
								color="neutral"
								variant="ghost"
								@click="
									() => {
										isMergeModalOpen = true;
									}
								"
							/>
						</UTooltip>

						<UTooltip :text="$t('people.person.toggle_searchable')">
							<UButton
								:icon="person.is_searchable ? 'lucide:eye' : 'lucide:eye-off'"
								color="neutral"
								variant="ghost"
								@click="toggleSearchable"
							/>
						</UTooltip>
						<UTooltip :text="$t('people.person.delete')">
							<UButton icon="lucide:trash" color="error" variant="ghost" @click="confirmDelete" />
						</UTooltip>
					</div>
				</div>
			</div>

			<!-- Batch mode info bar -->
			<div v-if="isBatchMode" class="px-6 py-2 bg-elevated flex items-center gap-3 text-sm">
				<UCheckbox :model-value="allSelected ? true : partiallySelected ? 'indeterminate' : false" @update:model-value="toggleSelectAll" />
				<span>{{ $t("people.batch_selected", { count: String(selectedPhotoIds.length) }) }}</span>
			</div>

			<!-- Photos grid -->
			<div v-if="photos.length === 0 && photosLoading" class="flex justify-center items-center mt-10 p-4">
				<LycheeLoadingIcon fast class="text-2xl" />
			</div>
			<div v-else-if="photos.length === 0" class="text-muted text-center mt-10 p-4">
				{{ $t("search.no_results") }}
			</div>
			<div
				v-else
				ref="photoListingRef"
				class="relative mx-4 my-4"
				:style="{ height: photoListingHeight + 'px' }"
				@mousedown="isBatchMode ? startDragSelect($event) : undefined"
			>
				<!-- Rubber-band selection rectangle -->
				<div v-if="dragVisible" class="absolute pointer-events-none border border-primary bg-primary/20 z-10" :style="dragRectStyle" />
				<div
					v-for="(photo, idx) in photos"
					:key="photo.id"
					class="absolute overflow-hidden rounded-lg bg-elevated group cursor-pointer"
					:class="{ 'outline-2 outline-primary': isBatchMode && isPhotoSelected(photo) }"
					:data-width="photo.size_variants.original?.width ?? photo.size_variants.small?.width ?? 1"
					:data-height="photo.size_variants.original?.height ?? photo.size_variants.small?.height ?? 1"
					:data-photo-id="photo.id"
					@click="isBatchMode ? togglePhotoSelection(photo, idx, $event) : openPhoto(photo.id)"
				>
					<img
						v-if="photo.size_variants.small?.url ?? photo.size_variants.thumb?.url"
						:src="photo.size_variants.small?.url ?? photo.size_variants.thumb?.url ?? ''"
						:alt="photo.title"
						class="w-full h-full object-cover"
						loading="lazy"
					/>
					<div v-else class="w-full h-full flex items-center justify-center">
						<UIcon name="lucide:image" class="text-3xl text-muted" />
					</div>
					<!-- Age of the person on this photo (Feature 128, FR-128-13, UI-128-06) -->
					<span
						v-if="personAges[photo.id]"
						data-testid="photo-age"
						class="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-black/60 text-inverted text-xs pointer-events-none"
						>{{ formatPersonAge(personAges[photo.id]) }}</span
					>
					<!-- Remove from person compact × badge (shown on hover when not in batch mode) -->
					<button
						v-if="canEdit && !isBatchMode"
						class="absolute top-1 right-1 w-6 h-6 rounded-full bg-black/60 text-inverted text-xs flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity hover:bg-red-600"
						:title="$t('people.remove_from_person')"
						@click.stop="promptRemoveFromPerson(photo)"
					>
						×
					</button>
				</div>
			</div>
			<PaginationInfiniteScroll :loading="photosLoadingMore" :has-more="hasMorePhotos" @load-more="loadMorePhotos" />
		</template>

		<PersonDeleteDialog v-if="person" v-model:open="deletePersonVisible" :person="person" @deleted="router.push({ name: 'people' })" />
		<PersonBirthdateDialog
			v-if="person && person.can_edit_birthdate"
			v-model:open="isBirthdateDialogOpen"
			:person="person"
			@saved="onBirthdateSaved"
		/>
		<MergePersonModal v-if="person && isMergeModalOpen" v-model:visible="isMergeModalOpen" :source-person="person" @merged="onMerged" />
		<RemovePhotoFromPersonDialog
			v-if="person && photoToRemove"
			v-model:open="removePhotoDialogVisible"
			:photo="photoToRemove"
			:person-id="props.personId"
			:person-name="person.name"
			@removed="onPhotoRemoved($event)"
		/>

		<!-- Photo lightbox overlay -->
		<PhotoPanel
			v-if="photoStore.isLoaded"
			:is-map-visible="false"
			no-photo-actions
			@go-back="closePhoto"
			@next="next"
			@previous="previous"
			@toggle-slide-show="slideshow"
			@rotate-overlay="rotateOverlay"
			@rotate-photo-c-w="() => {}"
			@rotate-photo-c-c-w="() => {}"
			@set-album-header="() => {}"
			@toggle-highlight="() => {}"
			@toggle-move="() => {}"
			:can-delete="false"
			@updated="() => {}"
		/>
	</div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUpdated, onUnmounted, watch } from "vue";
import { useRouter } from "vue-router";
import { useAppToast } from "@/v8/composables/useAppToast";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import { trans } from "laravel-vue-i18n";
import { useDebounceFn } from "@vueuse/core";
import { initLayouts, justified } from "@/v8/layouts/wasmLayouts";
import MergePersonModal from "@/v8/components/modals/faceRecog/MergePersonModal.vue";
import PaginationInfiniteScroll from "@/v8/components/pagination/PaginationInfiniteScroll.vue";
import PhotoPanel from "@/v8/components/gallery/photoModule/PhotoPanel.vue";
import PersonDeleteDialog from "@/v8/components/forms/people/PersonDeleteDialog.vue";
import RemovePhotoFromPersonDialog from "@/v8/components/forms/people/RemovePhotoFromPersonDialog.vue";
import PersonBirthdateDialog from "@/v8/components/forms/people/PersonBirthdateDialog.vue";
import { formatBirthdate, formatPersonAge } from "@/utils/personAge";
import { intlLocale } from "@/utils/intlLocale";
import PeopleService from "@/services/people-service";
import FaceBatchService from "@/services/face-batch-service";
import { useUserStore } from "@/stores/UserState";
import { usePhotoStore } from "@/stores/PhotoState";
import { usePhotosStore } from "@/stores/PhotosState";
import { usePhotoFacesStore } from "@/stores/PhotoFacesState";
import { getNextPreviousPhoto } from "@/composables/photo/getNextPreviousPhoto";
import { storeToRefs } from "pinia";
import { shouldIgnoreKeystroke } from "@/utils/keybindings-utils";
import { useLtRorRtL } from "@/utils/Helpers";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useSlideshowFunction } from "@/composables/photo/slideshow";
import { definePanelShortcuts } from "@/v8/composables/usePanelShortcuts";

const props = defineProps<{ personId: string; photoId?: string }>();

const router = useRouter();
const toast = useAppToast();
const userStore = useUserStore();
const { user } = storeToRefs(userStore);
const canEdit = ref(false);
const togglableStore = useTogglablesStateStore();
const lycheeStore = useLycheeStateStore();
const { isLTR } = useLtRorRtL();
const { are_details_open, is_slideshow_active } = storeToRefs(togglableStore);
const { slideshow_timeout, is_slideshow_enabled } = storeToRefs(lycheeStore);

const videoElement = ref<HTMLVideoElement | null>(null);

// Photo lightbox stores
const photoStore = usePhotoStore();
const photosStore = usePhotosStore();
const facesStore = usePhotoFacesStore();
const { getNext, getPrevious } = getNextPreviousPhoto(router, photoStore);
const {
	slideshow,
	next: nextSlideshow,
	previous: previousSlideshow,
	stop,
} = useSlideshowFunction(1000, is_slideshow_active, slideshow_timeout, videoElement, getNext, getPrevious);

const person = ref<App.Http.Resources.Models.PersonResource | undefined>(undefined);
const loading = ref(false);
const isEditing = ref(false);
const editName = ref("");

const photos = ref<App.Http.Resources.Models.PhotoResource[]>([]);
// Age of the person on each dated photo, by photo id (Feature 128, FR-128-09).
const personAges = ref<Record<string, App.Http.Resources.Models.PersonAgeResource>>({});
const isBirthdateDialogOpen = ref(false);

// "<birthdate> (<age>)", or the part the viewer may see (FR-128-13).
const birthdateText = computed(() => {
	const parts: string[] = [];
	if (person.value?.birthdate) {
		parts.push(formatBirthdate(person.value.birthdate, intlLocale()));
	}
	if (person.value?.current_age) {
		parts.push(`(${formatPersonAge(person.value.current_age)})`);
	}
	return parts.join(" ");
});
const photosLoading = ref(false);
const photosLoadingMore = ref(false);
const photosPage = ref(1);
const hasMorePhotos = ref(false);
// Bumped by each first-page load: a page asked before it (e.g. before a birthdate change) is dropped.
let photosGeneration = 0;

function isCurrentPhotos(person_id: string, generation: number): boolean {
	return person_id === props.personId && generation === photosGeneration;
}

// Justified layout state
const photoListingRef = ref<HTMLElement | null>(null);
const photoListingHeight = ref(0);

async function runJustifiedLayout() {
	const el = photoListingRef.value;
	if (!el) return;
	const containerWidth = el.clientWidth;
	if (containerWidth <= 0) return;
	const items = [...el.childNodes].filter((n) => n.nodeType === 1) as HTMLElement[];
	const ratios = Float64Array.from(
		items.map((item) => {
			const w = parseFloat(item.dataset.width ?? "1");
			const h = parseFloat(item.dataset.height ?? "1");
			return h > 0 ? w / h : 1;
		}),
	);
	if (ratios.length === 0) {
		photoListingHeight.value = 0;
		return;
	}
	await initLayouts();
	const geometry = justified(ratios, containerWidth, 220, 4);
	photoListingHeight.value = geometry.containerHeight;
	items.forEach((item, i) => {
		const box = geometry.boxes[i];
		if (!box) return;
		item.style.position = "absolute";
		item.style.top = box.top + "px";
		item.style.left = box.left + "px";
		item.style.width = box.width + "px";
		item.style.height = box.height + "px";
	});
}

const debouncedLayout = useDebounceFn(runJustifiedLayout, 100);

let resizeObserver: ResizeObserver | null = null;

// Batch selection state
const isBatchMode = ref(false);
const selectedPhotoIds = ref<string[]>([]);
const batchLoading = ref(false);
const lastSelectedIndex = ref<number>(-1);

// Rubber-band drag selection
const dragVisible = ref(false);
const dragAnchor = ref({ x: 0, y: 0 });
const dragCurrent = ref({ x: 0, y: 0 });

const dragRectStyle = computed(() => {
	const left = Math.min(dragAnchor.value.x, dragCurrent.value.x);
	const top = Math.min(dragAnchor.value.y, dragCurrent.value.y);
	const width = Math.abs(dragCurrent.value.x - dragAnchor.value.x);
	const height = Math.abs(dragCurrent.value.y - dragAnchor.value.y);
	return { left: left + "px", top: top + "px", width: width + "px", height: height + "px" };
});

function startDragSelect(e: MouseEvent) {
	if (e.button !== 0) return;
	const target = e.target as HTMLElement;
	// Only start drag on empty space (not on a photo tile or interactive child)
	if (target.closest("[data-photo-id], button, input")) return;
	e.preventDefault();
	const containerRect = photoListingRef.value!.getBoundingClientRect();
	const containerScrollTop = photoListingRef.value!.parentElement?.scrollTop ?? 0;
	dragAnchor.value = { x: e.clientX - containerRect.left, y: e.clientY - containerRect.top + containerScrollTop };
	dragCurrent.value = { ...dragAnchor.value };
	dragVisible.value = true;
	document.addEventListener("mousemove", onDragMove);
	document.addEventListener("mouseup", onDragEnd);
}

function onDragMove(e: MouseEvent) {
	const containerRect = photoListingRef.value?.getBoundingClientRect();
	if (!containerRect) return;
	const containerScrollTop = photoListingRef.value?.parentElement?.scrollTop ?? 0;
	dragCurrent.value = { x: e.clientX - containerRect.left, y: e.clientY - containerRect.top + containerScrollTop };
}

function onDragEnd(e: MouseEvent) {
	document.removeEventListener("mousemove", onDragMove);
	document.removeEventListener("mouseup", onDragEnd);
	if (dragVisible.value && photoListingRef.value) {
		const selLeft = Math.min(dragAnchor.value.x, dragCurrent.value.x);
		const selTop = Math.min(dragAnchor.value.y, dragCurrent.value.y);
		const selRight = Math.max(dragAnchor.value.x, dragCurrent.value.x);
		const selBottom = Math.max(dragAnchor.value.y, dragCurrent.value.y);
		if (selRight - selLeft > 4 || selBottom - selTop > 4) {
			const containerRect = photoListingRef.value.getBoundingClientRect();
			const containerScrollTop = photoListingRef.value.parentElement?.scrollTop ?? 0;
			const tiles = photoListingRef.value.querySelectorAll<HTMLElement>("[data-photo-id]");
			const intersected: string[] = [];
			tiles.forEach((tile) => {
				const tileRect = tile.getBoundingClientRect();
				const tileLeft = tileRect.left - containerRect.left;
				const tileTop = tileRect.top - containerRect.top + containerScrollTop;
				const tileRight = tileLeft + tileRect.width;
				const tileBottom = tileTop + tileRect.height;
				if (tileLeft < selRight && tileRight > selLeft && tileTop < selBottom && tileBottom > selTop) {
					const photoId = tile.dataset.photoId;
					if (photoId) intersected.push(photoId);
				}
			});
			if (e.ctrlKey || e.metaKey) {
				const toAdd = intersected.filter((id) => !selectedPhotoIds.value.includes(id));
				selectedPhotoIds.value = [...selectedPhotoIds.value, ...toAdd];
			} else {
				selectedPhotoIds.value = intersected;
			}
		}
	}
	dragVisible.value = false;
}

const allPhotoIds = computed(() => photos.value.map((p) => p.id));

const allSelected = computed(() => allPhotoIds.value.length > 0 && selectedPhotoIds.value.length === allPhotoIds.value.length);
const partiallySelected = computed(() => selectedPhotoIds.value.length > 0 && selectedPhotoIds.value.length < allPhotoIds.value.length);

function isPhotoSelected(photo: App.Http.Resources.Models.PhotoResource): boolean {
	return selectedPhotoIds.value.includes(photo.id);
}

function togglePhotoSelection(photo: App.Http.Resources.Models.PhotoResource, idx: number, event: MouseEvent) {
	if (event.shiftKey && lastSelectedIndex.value >= 0) {
		const from = Math.min(lastSelectedIndex.value, idx);
		const to = Math.max(lastSelectedIndex.value, idx);
		const rangeIds = photos.value.slice(from, to + 1).map((p) => p.id);
		const allAlreadySelected = rangeIds.every((id) => selectedPhotoIds.value.includes(id));
		if (allAlreadySelected) {
			selectedPhotoIds.value = selectedPhotoIds.value.filter((id) => !rangeIds.includes(id));
		} else {
			const toAdd = rangeIds.filter((id) => !selectedPhotoIds.value.includes(id));
			selectedPhotoIds.value = [...selectedPhotoIds.value, ...toAdd];
		}
	} else {
		const existing = selectedPhotoIds.value.indexOf(photo.id);
		if (existing === -1) {
			selectedPhotoIds.value.push(photo.id);
		} else {
			selectedPhotoIds.value.splice(existing, 1);
		}
		lastSelectedIndex.value = idx;
	}
}

function toggleSelectAll() {
	if (selectedPhotoIds.value.length === allPhotoIds.value.length) {
		selectedPhotoIds.value = [];
	} else {
		selectedPhotoIds.value = [...allPhotoIds.value];
	}
}

function startBatchMode() {
	isBatchMode.value = true;
	selectedPhotoIds.value = [];
}

function cancelBatchMode() {
	isBatchMode.value = false;
	selectedPhotoIds.value = [];
	lastSelectedIndex.value = -1;
}

function batchUnassign() {
	if (selectedPhotoIds.value.length === 0) return;
	batchLoading.value = true;
	FaceBatchService.batchUnassignByPhotos(selectedPhotoIds.value, props.personId)
		.then((data) => {
			toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("people.remove_from_person_success"), life: 3000 });
			const unassigned = new Set(selectedPhotoIds.value);
			photos.value = photos.value.filter((p) => !unassigned.has(p.id));
			if (person.value) {
				person.value.face_count = Math.max(0, person.value.face_count - data.affected_count);
				person.value.photo_count = Math.max(0, person.value.photo_count - data.affected_count);
			}
			cancelBatchMode();
		})
		.catch((e: { response?: { data?: { message?: string } } }) => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
		})
		.finally(() => {
			batchLoading.value = false;
		});
}

const photoToRemove = ref<App.Http.Resources.Models.PhotoResource | undefined>(undefined);
const removePhotoDialogVisible = ref(false);

function promptRemoveFromPerson(photo: App.Http.Resources.Models.PhotoResource) {
	photoToRemove.value = photo;
	removePhotoDialogVisible.value = true;
}

function onPhotoRemoved(affectedCount: number) {
	const removedId = photoToRemove.value?.id;
	if (!removedId) {
		return;
	}
	photos.value = photos.value.filter((p) => p.id !== removedId);
	if (person.value) {
		person.value.face_count = Math.max(0, person.value.face_count - affectedCount);
		person.value.photo_count = Math.max(0, person.value.photo_count - affectedCount);
	}
	photoToRemove.value = undefined;
}

function load() {
	const person_id = props.personId;
	loading.value = true;
	PeopleService.getPerson(person_id)
		.then((response) => {
			// The route may have switched to another person while this request was in flight.
			if (person_id !== props.personId) {
				return;
			}
			person.value = response.data;
			editName.value = response.data.name;
			canEdit.value = user.value?.id !== undefined && user.value?.id !== null;
			loadPhotos();
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
		})
		.finally(() => {
			if (person_id === props.personId) {
				loading.value = false;
			}
		});
}

function loadPhotos() {
	const person_id = props.personId;
	const generation = ++photosGeneration;
	photosLoading.value = true;
	// No next page until the first one is back: it would mix two generations.
	hasMorePhotos.value = false;
	photosLoadingMore.value = false;
	PeopleService.getPhotos(person_id, 1)
		.then((response) => {
			if (!isCurrentPhotos(person_id, generation)) {
				return;
			}
			photos.value = response.data.photos;
			personAges.value = { ...response.data.person_ages };
			photosPage.value = 1;
			hasMorePhotos.value = response.data.current_page < response.data.last_page;
		})
		.finally(() => {
			if (isCurrentPhotos(person_id, generation)) {
				photosLoading.value = false;
			}
		});
}

function loadMorePhotos() {
	const person_id = props.personId;
	const generation = photosGeneration;
	photosLoadingMore.value = true;
	const nextPage = photosPage.value + 1;
	PeopleService.getPhotos(person_id, nextPage)
		.then((response) => {
			if (!isCurrentPhotos(person_id, generation)) {
				return;
			}
			photos.value = [...photos.value, ...response.data.photos];
			personAges.value = { ...personAges.value, ...response.data.person_ages };
			photosPage.value = nextPage;
			hasMorePhotos.value = response.data.current_page < response.data.last_page;
			// Keep photosStore in sync so lightbox navigation works
			photosStore.photos = photos.value;
		})
		.finally(() => {
			if (isCurrentPhotos(person_id, generation)) {
				photosLoadingMore.value = false;
			}
		});
}

// Lightbox actions
function openPhoto(photoId: string) {
	router.push({ name: "person", params: { personId: props.personId, photoId } });
}

function closePhoto() {
	photoStore.reset();
	router.push({ name: "person", params: { personId: props.personId } });
}

function next() {
	if (is_slideshow_active.value) {
		nextSlideshow();
	} else {
		getNext();
	}
}

function previous() {
	if (is_slideshow_active.value) {
		previousSlideshow();
	} else {
		getPrevious();
	}
}

function toggleDetails() {
	are_details_open.value = !are_details_open.value;
}

function rotateOverlay() {
	const overlays = ["none", "desc", "date", "exif"] as App.Enum.ImageOverlayType[];
	for (let i = 0; i < overlays.length; i++) {
		if (lycheeStore.image_overlay_type === overlays[i]) {
			lycheeStore.image_overlay_type = overlays[(i + 1) % overlays.length];
			return;
		}
	}
}

// Sync photoStore when photoId route param changes
watch(
	() => props.photoId,
	(id) => {
		if (id) {
			photosStore.photos = photos.value;
			photoStore.photoId = id;
			photoStore.load();
		} else {
			photoStore.reset();
		}
	},
	{ immediate: true },
);

function openEdit() {
	editName.value = person.value?.name ?? "";
	isEditing.value = true;
}

function saveEditIfChanged() {
	if (editName.value.trim() && editName.value.trim() !== person.value?.name) {
		saveEdit();
	} else {
		isEditing.value = false;
	}
}

function saveEdit() {
	if (!editName.value.trim() || !person.value) {
		return;
	}
	PeopleService.update(person.value.id, { name: editName.value.trim() })
		.then((response) => {
			person.value = response.data;
			isEditing.value = false;
			toast.add({ severity: "success", summary: trans("toasts.success"), life: 3000 });
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
		});
}

// The ages depend on the birthdate: list the photos again, and drop the cached faces showing the person.
function onBirthdateSaved(updated: App.Http.Resources.Models.PersonResource) {
	person.value = updated;
	facesStore.forgetPerson(updated.id);
	loadPhotos();
}

function toggleSearchable() {
	if (!person.value) {
		return;
	}
	PeopleService.update(person.value.id, { is_searchable: !person.value.is_searchable })
		.then((response) => {
			person.value = response.data;
			toast.add({ severity: "success", summary: trans("toasts.success"), life: 3000 });
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
		});
}

// Merge modal
const isMergeModalOpen = ref(false);

// Delete dialog
const deletePersonVisible = ref(false);

function confirmDelete() {
	deletePersonVisible.value = true;
}

onMounted(() => {
	load();
	resizeObserver = new ResizeObserver(debouncedLayout);
	if (photoListingRef.value) resizeObserver.observe(photoListingRef.value);
});

onUpdated(() => {
	runJustifiedLayout();
	if (resizeObserver && photoListingRef.value) {
		resizeObserver.observe(photoListingRef.value);
	}
});

onUnmounted(() => {
	resizeObserver?.disconnect();
	document.removeEventListener("mousemove", onDragMove);
	document.removeEventListener("mouseup", onDragEnd);
});

function onMerged(targetPersonId: string) {
	router.push({ name: "person", params: { personId: targetPersonId } });
}

// The router reuses this view when only the person changes (e.g. after a merge):
// drop the previous person's state and load the new one.
watch(
	() => props.personId,
	() => {
		isEditing.value = false;
		cancelBatchMode();
		person.value = undefined;
		photos.value = [];
		personAges.value = {};
		isBirthdateDialogOpen.value = false;
		hasMorePhotos.value = false;
		photosLoadingMore.value = false;
		load();
	},
);

// Keybindings
definePanelShortcuts(
	{
		// Photo operations (arrow keys are flipped for RTL languages)
		arrowleft: () => photoStore.isLoaded && (isLTR() ? photoStore.hasPrevious && previous() : photoStore.hasNext && next()),
		arrowright: () => photoStore.isLoaded && (isLTR() ? photoStore.hasNext && next() : photoStore.hasPrevious && previous()),
		i: () => photoStore.isLoaded && toggleDetails(),
		o: () => photoStore.isLoaded && rotateOverlay(),
		" ": () => photoStore.isLoaded && is_slideshow_enabled.value && slideshow(),
		f: () => photoStore.isLoaded && togglableStore.toggleFullScreen(),

		// Escape handling
		escape: {
			usingInput: true,
			handler: () => {
				// Stop slideshow if active
				if (is_slideshow_active.value) {
					stop();
					return;
				}

				// Lose focus if input is focused
				if (shouldIgnoreKeystroke() && document.activeElement instanceof HTMLElement) {
					document.activeElement.blur();
					return;
				}

				// If photo is open, close it
				if (photoStore.isLoaded) {
					closePhoto();
					return;
				}

				if (isBatchMode.value) {
					cancelBatchMode();
					return;
				}

				// Otherwise, go back to people list
				router.push({ name: "people" });
			},
		},
	},
	{
		localSelection: {
			has: () => selectedPhotoIds.value.length > 0,
			clear: () => {
				selectedPhotoIds.value = [];
				lastSelectedIndex.value = -1;
			},
		},
		// The page's own dialogs live outside the togglables store: Escape closes them, not the page.
		extraModalOpen: () => isBirthdateDialogOpen.value || isMergeModalOpen.value || deletePersonVisible.value || removePhotoDialogVisible.value,
	},
);
</script>
