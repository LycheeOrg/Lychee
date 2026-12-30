<template>
	<UHeader
		v-if="albumStore.album"
		:class="{
			'max-h-14': !is_full_screen,
			'max-h-0 overflow-hidden': is_full_screen,
		}"
		:toggle="false"
		to=""
	>
		<template #title>
			<LycheeBreadcrumb
				v-if="showBreadcrumb"
				:key="`albumheader-${albumStore.albumId}`"
				:items="albumStore.modelAlbum?.breadcrumb ?? []"
				:current-title="albumStore.album?.title ?? ''"
				@go-back="emits('goBack')"
			/>
			<GoBack v-else @go-back="emits('goBack')" />
		</template>

		<span v-if="!showBreadcrumb">{{ albumStore.album.title }}</span>

		<template #right>
			<!-- The header sits outside the context menu wrapping the gallery, so the actions of the selection open in a menu of their own. -->
			<UDropdownMenu v-if="is_touch_select_mode && (selectedPhotosIds.length > 0 || selectedAlbumsIds.length > 0)" :items="selectionMenu">
				<UTooltip :text="$t('gallery.album.photo_actions')">
					<UButton icon="lucide:ellipsis-vertical" color="neutral" variant="ghost" :aria-label="$t('gallery.album.photo_actions')" />
				</UTooltip>
			</UDropdownMenu>
			<UTooltip v-if="isTouchDevice() && canInteractPhoto()" :text="$t('gallery.album.toggle_touch_select')">
				<UButton
					:icon="is_touch_select_mode ? 'lucide:check-square' : 'lucide:square'"
					color="neutral"
					variant="ghost"
					:class="{ 'text-primary': is_touch_select_mode }"
					:aria-label="$t('gallery.album.toggle_touch_select')"
					:aria-pressed="is_touch_select_mode"
					@click="togglableStore.toggleTouchSelectMode()"
				/>
			</UTooltip>
			<template v-if="!is_touch_select_mode">
				<UTooltip v-if="is_se_enabled && albumStore.album.rights?.can_edit" :text="$t('gallery.album.copy_highlighted_names')">
					<UButton
						icon="lucide:copy"
						color="neutral"
						variant="ghost"
						class="hover:text-default"
						:aria-label="$t('gallery.album.copy_highlighted_names')"
						@click="emits('showSelected')"
					/>
				</UTooltip>
				<UTooltip v-if="orderManagementStore.hasItems" :text="$t('gallery.menus.basket')">
					<RouterLink :to="{ name: 'basket' }" class="hidden sm:block">
						<UButton
							icon="lucide:shopping-cart"
							:color="orderManagementStore.order?.status === 'processing' ? 'error' : 'neutral'"
							variant="ghost"
							:aria-label="$t('gallery.menus.basket')"
						/>
					</RouterLink>
				</UTooltip>
				<UTooltip v-if="is_favourite_enabled && (favourites.photos?.length ?? 0) > 0" :text="$t('gallery.menus.favourites')">
					<RouterLink :to="{ name: 'favourites' }" class="hidden sm:block">
						<UButton icon="lucide:heart" color="neutral" variant="ghost" :aria-label="$t('gallery.menus.favourites')" />
					</RouterLink>
				</UTooltip>
				<UTooltip v-if="isDateScrubberAvailable" :text="$t('gallery.album.date_scrubber.toggle')">
					<UButton
						icon="lucide:calendar-range"
						color="neutral"
						variant="ghost"
						class="hidden sm:inline-flex"
						:class="{ 'text-primary': !isDateScrubberHidden }"
						:aria-label="$t('gallery.album.date_scrubber.toggle')"
						:aria-pressed="!isDateScrubberHidden"
						@click="toggleDateScrubberHidden"
					/>
				</UTooltip>
				<!-- Feature 133, FR-133-08: the album's comments, in the left column. -->
				<UTooltip v-if="albumStore.rights?.can_read_comments" :text="$t('comments.toggle')">
					<UButton
						icon="lucide:message-square"
						color="neutral"
						variant="ghost"
						:class="{ 'text-primary': isCommentsOpen }"
						:aria-label="$t('comments.toggle')"
						:aria-pressed="isCommentsOpen"
						data-part="comments-toggle"
						@click="togglableStore.toggleComments()"
					/>
				</UTooltip>
				<UTooltip v-if="albumStore.config?.is_search_accessible" :text="$t('gallery.menus.search')">
					<UButton
						icon="lucide:search"
						color="neutral"
						variant="ghost"
						class="hidden sm:inline-flex"
						:aria-label="$t('gallery.menus.search')"
						@click="emits('openSearch')"
					/>
				</UTooltip>
				<UDropdownMenu v-if="albumStore.rights?.can_upload" :items="addMenuSections">
					<UTooltip :text="$t('gallery.menus.add')">
						<UButton icon="lucide:plus" color="neutral" variant="ghost" :aria-label="$t('gallery.menus.add')" />
					</UTooltip>
				</UDropdownMenu>
				<UTooltip v-if="albumStore.hasAlbumSettings" :text="$t('gallery.album.edit_title')">
					<UButton
						icon="lucide:settings"
						color="neutral"
						variant="ghost"
						:class="{ 'ltr:mr-2 rtl:ml-2': true, 'text-primary': is_album_edit_open }"
						:aria-label="$t('gallery.album.edit_title')"
						@click="emits('toggleEdit')"
					/>
				</UTooltip>
			</template>
		</template>
	</UHeader>
</template>
<script setup lang="ts">
import LycheeBreadcrumb from "./LycheeBreadcrumb.vue";
import { useContextMenuAlbumAdd, type AddMenuItem } from "@/v8/composables/contextMenus/contextMenuAlbumAdd";
import { useGalleryModals } from "@/composables/modalsTriggers/galleryModals";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { storeToRefs } from "pinia";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useFavouriteStore } from "@/stores/FavouriteState";
import GoBack from "./GoBack.vue";
import { computed, onMounted } from "vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { useOrderManagementStore } from "@/stores/OrderManagement";
import { isTouchDevice } from "@/utils/keybindings-utils";
import { useAlbumActions } from "@/composables/album/albumActions";
import { useAlbumDateScrubberState } from "@/v8/composables/album/albumDateScrubberState";
import { trans } from "laravel-vue-i18n";
import type { DropdownMenuItem } from "@nuxt/ui";

const togglableStore = useTogglablesStateStore();
const lycheeStore = useLycheeStateStore();
const favourites = useFavouriteStore();
const albumStore = useAlbumStore();
const orderManagementStore = useOrderManagementStore();
// Feature 071 (FR-071-07): viewer show/hide for the album date scrubber rail.
const { isAvailable: isDateScrubberAvailable, isHidden: isDateScrubberHidden, toggleHidden: toggleDateScrubberHidden } = useAlbumDateScrubberState();

const { dropbox_api_key, is_favourite_enabled, is_se_enabled } = storeToRefs(lycheeStore);
const { canInteractPhoto } = useAlbumActions();
const { is_album_edit_open, is_full_screen, is_touch_select_mode, selectedPhotosIds, selectedAlbumsIds, isCommentsOpen } =
	storeToRefs(togglableStore);

const { toggleCreateAlbum, toggleImportFromLink, toggleImportFromDropbox, toggleUpload, toggleImportFromServer, toggleCameraCapture } =
	useGalleryModals(togglableStore);

const emits = defineEmits<{
	refresh: [];
	toggleEdit: [];
	goBack: [];
	openSearch: [];
	showSelected: [];
}>();

defineProps<{
	/** Actions of the current selection, as shown by the context menu of the gallery. */
	selectionMenu?: DropdownMenuItem[][];
}>();

const showBreadcrumb = computed(() => albumStore.config?.is_breadcrumb_enabled ?? false);

const { addMenu } = useContextMenuAlbumAdd(
	albumStore,
	{
		toggleUpload,
		toggleCameraCapture,
		toggleCreateAlbum,
		toggleImportFromLink,
		toggleImportFromDropbox,
		toggleImportFromServer,
	},
	dropbox_api_key,
);

const addMenuSections = computed<DropdownMenuItem[][]>(() => {
	const sections: DropdownMenuItem[][] = [[]];
	for (const entry of addMenu.value as AddMenuItem[]) {
		if ("if" in entry && entry.if === false) {
			continue;
		}
		if ("is_divider" in entry) {
			sections.push([]);
			continue;
		}
		sections[sections.length - 1].push({
			label: trans(entry.label),
			icon: entry.icon,
			onSelect: entry.callback,
		});
	}
	return sections.filter((s) => s.length > 0);
});

onMounted(() => {
	lycheeStore.load();
});
</script>
