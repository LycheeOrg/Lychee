<template>
	<AlbumHeaderPanel
		v-if="albumStore.album && albumStore.album.preFormattedData.url"
		:album="albumStore.album"
		@scroll-to-pictures="emits('scrollToPictures')"
	/>
	<AlbumMapHeader
		v-else-if="albumStore.album && albumStore.album.preFormattedData.is_map_header"
		:key="`map_header_${albumStore.album.id}`"
		:album-id="albumStore.album.id"
		:tracks="albumStore.modelAlbum?.tracks ?? []"
	/>
	<UCard
		class="w-full rounded-b-none"
		v-if="albumStore.album"
		:class="{ '-mt-22 z-10 relative': album_header_size !== 'half_screen' && albumStore.album && albumStore.album.preFormattedData.url }"
		:ui="{ body: 'p-4 sm:p-6 lg:px-8' }"
	>
		<div class="w-full flex flex-col gap-2 md:flex-row-reverse items-start">
			<div class="order-1 flex flex-col w-full">
				<h1 v-if="!albumStore.album.preFormattedData.url" class="font-bold text-2xl">{{ albumStore.album.title }}</h1>
				<span v-if="albumStore.album.preFormattedData.created_at" class="block text-muted text-sm">
					{{ $t("gallery.album.hero.created") }} {{ albumStore.album.preFormattedData.created_at }}
				</span>
				<span v-if="albumStore.album.preFormattedData.copyright" class="block text-muted text-sm">
					{{ $t("gallery.album.hero.copyright") }} {{ albumStore.album.preFormattedData.copyright }}
				</span>
				<span v-if="albumStore.album.preFormattedData.num_children" class="block text-muted text-sm">
					{{ albumStore.album.preFormattedData.num_children }} {{ $t("gallery.album.hero.subalbums") }}
				</span>
				<span v-if="albumStore.album.preFormattedData.num_photos" class="block text-muted text-sm">
					{{ albumStore.album.preFormattedData.num_photos }} {{ $t("gallery.album.hero.images") }}
					<span v-if="albumStore.album.preFormattedData.license" class="text-muted text-sm">
						&mdash; {{ albumStore.album.preFormattedData.license }}
					</span>
				</span>
				<span v-if="albumTags.length > 0" class="flex flex-wrap gap-1.5 mt-1">
					<span v-for="tag in albumTags" :key="`album-tag-${tag}`" class="text-xs rounded-full py-1 px-2.5 bg-black/50 cursor-default">
						{{ tag }}
					</span>
				</span>
				<span
					v-if="is_face_recognition_enabled && albumStore.album_people_total > 0"
					class="block text-muted text-sm cursor-pointer hover:text-default transition-colors duration-150"
					@click="isPeopleOpen = !isPeopleOpen"
				>
					{{ trans_choice("people.people_detected", albumStore.album_people_total, { count: albumStore.album_people_total.toString() }) }}
					<UIcon :name="isPeopleOpen ? 'lucide:chevron-up' : 'lucide:chevron-down'" class="text-xs ml-1" />
				</span>
			</div>
			<div class="flex flex-col w-full gap-2">
				<div class="flex flex-row-reverse items-center">
					<UTooltip v-if="albumStore.rights?.can_download" :text="$t('gallery.album.hero.download')">
						<a
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							:aria-label="$t('gallery.album.hero.download')"
							@click="download"
						>
							<UIcon name="lucide:cloud-download" />
						</a>
					</UTooltip>
					<UTooltip v-if="albumStore.rights?.can_share" :text="$t('gallery.album.hero.share')">
						<a
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							:aria-label="$t('gallery.album.hero.share')"
							@click="openSharingModal"
						>
							<UIcon name="lucide:share-2" />
						</a>
					</UTooltip>
					<UTooltip v-if="albumStore.rights?.can_share" :text="$t('gallery.album.hero.share_card')">
						<a
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							:aria-label="$t('gallery.album.hero.share_card')"
							@click="isShareCardOpen = !isShareCardOpen"
						>
							<UIcon name="lucide:qr-code" />
						</a>
					</UTooltip>
					<UTooltip v-if="isEmbeddable" :text="$t('gallery.album.hero.embed')">
						<a
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							@click="openEmbedCode"
							:aria-label="$t('gallery.album.hero.embed')"
						>
							<UIcon name="lucide:code" />
						</a>
					</UTooltip>
					<template v-if="userStore.isLoggedIn && photosStore.photos.length > 0">
						<UTooltip v-if="is_se_enabled" :text="$t('statistics.title')">
							<a
								class="shrink-0 px-3 cursor-pointer inline-block transform duration-300 hover:scale-150 hover:text-default"
								@click="openStatistics"
								:aria-label="$t('statistics.title')"
							>
								<UIcon name="lucide:chart-scatter" class="text-primary" />
							</a>
						</UTooltip>
						<UTooltip v-else-if="is_se_preview_enabled && userStore.isLoggedIn" :text="$t('gallery.album.hero.stats_only_se')">
							<a class="shrink-0 px-3 cursor-not-allowed text-primary" :aria-label="$t('gallery.album.hero.stats_only_se')">
								<UIcon name="lucide:chart-scatter" />
							</a>
						</UTooltip>
					</template>
					<UTooltip v-if="albumStore.config?.is_mod_frame_enabled" :text="$t('left-menu.frame')">
						<RouterLink
							:to="{ name: 'frame', params: { albumId: albumStore.album.id } }"
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							:aria-label="$t('left-menu.frame')"
						>
							<UIcon name="lucide:monitor" />
						</RouterLink>
					</UTooltip>
					<UTooltip v-if="albumStore.config?.is_map_accessible && hasCoordinates" :text="$t('left-menu.map')">
						<RouterLink
							:to="{ name: 'map', params: { albumId: albumStore.album.id } }"
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							:aria-label="$t('left-menu.map')"
						>
							<UIcon name="lucide:map" />
						</RouterLink>
					</UTooltip>
					<UTooltip v-if="photosStore.photos.length > 0 && is_slideshow_enabled" :text="$t('gallery.album.hero.slideshow')">
						<a
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							:aria-label="$t('gallery.album.hero.slideshow')"
							@click="emits('toggleSlideShow')"
						>
							<UIcon name="lucide:play" />
						</a>
					</UTooltip>
					<UTooltip v-if="isRenamerEnabled" :text="$t('gallery.album.hero.apply_renamer')">
						<a
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							@click="emits('toggleApplyRenamer')"
							:aria-label="$t('gallery.album.hero.apply_renamer')"
						>
							<UIcon name="lucide:pencil" />
						</a>
					</UTooltip>
					<UTooltip v-if="isWatermarkerEnabled" :text="$t('gallery.album.hero.watermark')">
						<a
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							@click="emits('toggleWatermarkConfirm')"
							:aria-label="$t('gallery.album.hero.watermark')"
						>
							<UIcon name="lucide:barcode" />
						</a>
					</UTooltip>
					<UTooltip v-if="isFaceScanEnabled" :text="$t('people.scan_faces')">
						<a
							class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
							@click="emits('toggleScanFaces')"
							:aria-label="$t('people.scan_faces')"
						>
							<UIcon name="lucide:smile" />
						</a>
					</UTooltip>

					<!-- Album view toggle buttons -->
					<UTooltip v-if="lycheeStore.album_view_mode === 'list' && albumsStore.albums.length > 0" :text="$t('gallery.menus.view_grid')">
						<UButton
							icon="lucide:layout-grid"
							color="neutral"
							variant="ghost"
							:aria-label="$t('gallery.menus.view_grid')"
							@click="toggleAlbumView('grid')"
						/>
					</UTooltip>
					<UTooltip v-else-if="albumsStore.albums.length > 0" :text="$t('gallery.menus.view_list')">
						<UButton
							icon="lucide:list"
							color="neutral"
							variant="ghost"
							:aria-label="$t('gallery.menus.view_list')"
							@click="toggleAlbumView('list')"
						/>
					</UTooltip>

					<template v-if="isTouchDevice() && userStore.isLoggedIn">
						<UTooltip v-if="albumsStore.hasHidden && are_nsfw_visible" :text="$t('gallery.menus.hide_nsfw')">
							<a
								class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
								@click="are_nsfw_visible = false"
								:aria-label="$t('gallery.menus.hide_nsfw')"
							>
								<UIcon name="lucide:eye-off" />
							</a>
						</UTooltip>
						<UTooltip v-if="albumsStore.hasHidden && !are_nsfw_visible" :text="$t('gallery.menus.show_nsfw')">
							<a
								class="shrink-0 px-3 cursor-pointer text-muted inline-block transform duration-300 hover:scale-150 hover:text-default"
								@click="are_nsfw_visible = true"
								:aria-label="$t('gallery.menus.show_nsfw')"
							>
								<UIcon name="lucide:eye" />
							</a>
						</UTooltip>
					</template>
				</div>
				<AlbumStatistics v-if="albumStore.album.statistics" :stats="albumStore.album.statistics" />
			</div>
		</div>
		<div
			v-if="albumStore.album.preFormattedData.description"
			class="w-full max-w-full my-4 text-justify text-muted text-base/5 prose dark:prose-invert prose-sm"
			v-html="albumStore.album.preFormattedData.description"
		/>
		<AlbumPeopleFilter v-if="is_face_recognition_enabled && isPeopleOpen && albumStore.album_people.length > 0" class="mt-2" />
	</UCard>
	<ShareCard
		v-if="albumStore.album"
		v-model:open="isShareCardOpen"
		:title="albumStore.album.title"
		:license="albumStore.album.preFormattedData.license"
	/>
</template>
<script setup lang="ts">
import { trans_choice } from "laravel-vue-i18n";
import { useUserStore } from "@/stores/UserState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { isTouchDevice } from "@/utils/keybindings-utils";
import { storeToRefs } from "pinia";
import { computed, defineAsyncComponent, ref, watch } from "vue";
import AlbumStatistics from "./AlbumStatistics.vue";
import AlbumPeopleFilter from "./AlbumPeopleFilter.vue";
import { useGlobalRights } from "@/composables/useGlobalRights";
import { useAlbumStore } from "@/stores/AlbumState";
import { usePhotosStore } from "@/stores/PhotosState";
import { useAlbumsStore } from "@/stores/AlbumsState";
import AlbumHeaderPanel from "./AlbumHeaderPanel.vue";
import { needSizeVariantsWatermark } from "@/utils/watermarkHelpers";
import ShareCard from "@/v8/components/modals/ShareCard.vue";

// Feature 086: Leaflet only loads for albums whose header is a map (NFR-086-05).
const AlbumMapHeader = defineAsyncComponent(() => import("./AlbumMapHeader.vue"));

const userStore = useUserStore();
const { rights } = useGlobalRights();
const lycheeStore = useLycheeStateStore();
const albumStore = useAlbumStore();
const albumsStore = useAlbumsStore();
const photosStore = usePhotosStore();

const {
	is_se_enabled,
	is_se_preview_enabled,
	are_nsfw_visible,
	is_slideshow_enabled,
	album_header_size,
	is_embed_enabled,
	is_face_recognition_enabled,
} = storeToRefs(lycheeStore);

function toggleAlbumView(mode: "grid" | "list") {
	lycheeStore.album_view_mode = mode;
}

const hasCoordinates = computed(() =>
	photosStore.photos.some((photo) => photo.precomputed.latitude !== null && photo.precomputed.longitude !== null),
);

const isRenamerEnabled = computed(() => rights.value?.modules.is_mod_renamer_enabled && albumStore.rights?.can_edit);

const isWatermarkerEnabled = computed(
	() =>
		rights.value?.modules.is_watermarker_enabled &&
		albumStore.rights?.can_edit &&
		photosStore.photos.some((p) => needSizeVariantsWatermark(p.size_variants)),
);

// `editable` is only populated by the backend when the current user has edit
// rights on the album (owner or admin), so its presence is enough to gate
// display of the album's own tags here.
const albumTags = computed(() => albumStore.tagOrModelAlbum?.editable?.tags ?? []);

const isPeopleOpen = ref(false);
const isShareCardOpen = ref(false);

// Load people whenever the album changes (and AI vision is on)
watch(
	() => albumStore.albumId,
	(id) => {
		if (id && is_face_recognition_enabled.value) {
			isPeopleOpen.value = false;
			albumStore.loadAlbumPeople();
		}
	},
	{ immediate: true },
);

const isFaceScanEnabled = computed(() => is_face_recognition_enabled.value && albumStore.rights?.can_edit && photosStore.photos.length > 0);

const emits = defineEmits<{
	openSharingModal: [];
	openStatistics: [];
	toggleSlideShow: [];
	openEmbedCode: [];
	scrollToPictures: [];
	toggleApplyRenamer: [];
	toggleWatermarkConfirm: [];
	toggleDownloadAlbum: [];
	toggleScanFaces: [];
}>();

// Check if album is embeddable (public, no password, no link requirement)
// and if user is logged in
const isEmbeddable = computed(() => {
	if (!is_embed_enabled.value) {
		return false;
	}
	if (!userStore.isLoggedIn) {
		return false;
	}
	if (!albumStore.album) {
		return false;
	}
	const policy = albumStore.album.policy;
	return policy.is_public && !policy.is_password_required && !policy.is_link_required;
});

function openSharingModal() {
	emits("openSharingModal");
}

function openStatistics() {
	emits("openStatistics");
}

function openEmbedCode() {
	emits("openEmbedCode");
}

function download() {
	if (albumStore.album === undefined) {
		return;
	}
	emits("toggleDownloadAlbum");
}
</script>
