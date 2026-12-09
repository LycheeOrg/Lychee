import { useAlbumStore } from "@/stores/AlbumState";
import { useGlobalRights } from "@/composables/useGlobalRights";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useUserStore } from "@/stores/UserState";
import { computed, Ref, ref } from "vue";
import { useRouter } from "vue-router";
import { albumHref, openInNewTab } from "@/composables/album/openAlbumInNewTab";
import { COLOUR_LABELS, COLOUR_LABEL_TEXT } from "@/v8/composables/photo/culling";
import { CullStatus } from "@/utils/cullStatus";
import { trans } from "laravel-vue-i18n";
import type { ContextMenuItem } from "@nuxt/ui";

export type Selectors = {
	config?: Ref<App.Http.Resources.GalleryConfigs.AlbumConfig | undefined>;
	album?: Ref<
		| App.Http.Resources.Models.HeadAlbumResource
		| App.Http.Resources.Models.HeadTagAlbumResource
		| App.Http.Resources.Models.HeadPersonAlbumResource
		| App.Http.Resources.Models.HeadSmartAlbumResource
		| undefined
	>;
	selectedPhotosIds?: Ref<string[]>;
	/** False where photos cannot be deleted (views without an album, Feature 119); defaults to the album store's rule. */
	canDeletePhotos?: Ref<boolean>;
	selectedPhoto?: Ref<App.Http.Resources.Models.PhotoResource | undefined>;
	selectedPhotos?: Ref<App.Http.Resources.Models.PhotoResource[]>;
	selectedAlbumsIds?: Ref<string[]>;
	selectedAlbum?: Ref<App.Http.Resources.Models.ThumbAlbumResource | undefined>;
	selectedAlbums?: Ref<App.Http.Resources.Models.ThumbAlbumResource[]>;
};

export type PhotoCallbacks = {
	/** Only where the view is a regular album (Feature 129, FR-129-09). */
	star?: () => void;
	unstar?: () => void;
	/** Pick/reject and colour labels of the selection (Feature 129, FR-129-12); only in a regular album. */
	setCullStatus?: (cull_status: App.Enum.CullStatus) => void;
	setColourLabel?: (colour_label: App.Enum.ColourLabel | null) => void;
	setAsCover: () => void;
	setAsHeader: () => void;
	toggleTag: () => void;
	toggleLicense: () => void;
	toggleRename: () => void;
	toggleCopyTo: () => void;
	toggleMove: () => void;
	toggleDelete: () => void;
	toggleDownload: () => void;
	toggleApplyRenamer: () => void;
	toggleScanFaces: () => void;
	toggleApprove?: () => void;
};

export type AlbumCallbacks = {
	setAsCover: () => void;
	toggleRename: () => void;
	toggleMerge: () => void;
	toggleMove: () => void;
	togglePin: () => void;
	toggleDelete: () => void;
	toggleDownload: () => void;
	toggleApplyRenamer: () => void;
	toggleScanFaces: () => void;
};

export type MenuItem = {
	is_divider?: boolean;
	label?: string;
	icon?: string;
	/** Classes of the leading icon (Feature 129: the colour dots, UI-129-11). */
	iconClass?: string;
	access?: boolean;
	callback?: () => void;
	/** A submenu (Feature 129, UI-129-11). */
	children?: MenuItem[];
};

/** The menu as Nuxt UI context-menu sections: dividers split sections, `children` become submenus. */
export function toMenuSections(menu: MenuItem[]): ContextMenuItem[][] {
	const sections: ContextMenuItem[][] = [[]];
	for (const entry of menu) {
		if (entry.is_divider) {
			sections.push([]);
			continue;
		}
		sections[sections.length - 1].push(toContextMenuItem(entry));
	}
	return sections.filter((s) => s.length > 0);
}

function toContextMenuItem(entry: MenuItem): ContextMenuItem {
	return {
		label: trans(entry.label ?? ""),
		icon: entry.icon,
		onSelect: entry.callback,
		...(entry.iconClass !== undefined ? { ui: { itemLeadingIcon: entry.iconClass } } : {}),
		...(entry.children !== undefined ? { children: entry.children.map(toContextMenuItem) } : {}),
	};
}

/**
 * Feature 129, FR-129-12, UI-129-11: two submenus, Pick / Reject (Pick,
 * Reject, Clear) and Colour label (the four colours, each behind a filled dot
 * of its colour, then Clear), on Pro, where the view wires them and the album
 * grants the cull right.
 */
function cullingItems(photoCallbacks: PhotoCallbacks, canCull: boolean): MenuItem[] {
	const access = canCull && photoCallbacks.setCullStatus !== undefined && photoCallbacks.setColourLabel !== undefined;
	return [
		{
			label: "gallery.menus.cull",
			icon: "lucide:list-checks",
			access,
			children: [
				{ label: "gallery.menus.pick", icon: "lucide:check", callback: () => photoCallbacks.setCullStatus?.(CullStatus.PICKED) },
				{ label: "gallery.menus.reject", icon: "lucide:x", callback: () => photoCallbacks.setCullStatus?.(CullStatus.REJECTED) },
				{
					label: "gallery.menus.clear_cull",
					icon: "lucide:circle-off",
					callback: () => photoCallbacks.setCullStatus?.(CullStatus.UNFLAGGED),
				},
			],
		},
		{
			label: "gallery.menus.colour_label",
			icon: "lucide:palette",
			access,
			children: [
				...COLOUR_LABELS.map((colour) => ({
					label: `gallery.filter.colour_${colour}`,
					icon: "lucide:circle",
					// lucide draws a <circle>, which FILL_OVERRIDE_CLASS (<path>) does not reach.
					iconClass: `${COLOUR_LABEL_TEXT[colour]} [&>circle]:fill-current`,
					callback: () => photoCallbacks.setColourLabel?.(colour),
				})),
				{ label: "gallery.menus.clear_label", icon: "lucide:circle-dashed", callback: () => photoCallbacks.setColourLabel?.(null) },
			],
		},
	];
}

/** Whether at least one entry survives the `access` filter: gates the divider that precedes a group. */
function hasAccessibleItem(items: MenuItem[]): boolean {
	return items.some((item) => item.access !== false);
}

// Helpers functions to reduce.
function canMove(accumulator: boolean, currentValue: App.Http.Resources.Models.ThumbAlbumResource) {
	return accumulator && currentValue.rights.can_move;
}

function canMerge(accumulator: boolean, currentValue: App.Http.Resources.Models.ThumbAlbumResource) {
	return accumulator && currentValue.rights.can_merge;
}

function canDelete(accumulator: boolean, currentValue: App.Http.Resources.Models.ThumbAlbumResource) {
	return accumulator && currentValue.rights.can_delete;
}

function canDownload(accumulator: boolean, currentValue: App.Http.Resources.Models.ThumbAlbumResource) {
	return accumulator && currentValue.rights.can_download;
}

export function useContextMenu(selectors: Selectors, photoCallbacks: PhotoCallbacks, albumCallbacks: AlbumCallbacks) {
	const { rights } = useGlobalRights();
	const router = useRouter();
	const menu = ref();
	// Feature 119 (FR-119-09): photo delete only where the server accepts it.
	function canDeletePhotos(): boolean {
		return selectors.canDeletePhotos?.value ?? useAlbumStore().canDeletePhotos;
	}

	const Menu = computed<MenuItem[]>(() => {
		let menu: MenuItem[] = [];
		if (selectors.selectedPhoto !== undefined && selectors.selectedPhoto.value !== undefined) {
			menu = photoMenu();
		}
		if (selectors.selectedPhotos !== undefined && selectors.selectedPhotos.value.length > 1) {
			menu = photosMenu();
		}
		if (selectors.selectedAlbum !== undefined && selectors.selectedAlbum.value !== undefined) {
			menu = albumMenu();
		}
		if (selectors.selectedAlbums !== undefined && selectors.selectedAlbums.value.length > 1) {
			menu = albumsMenu();
		}
		return menu.filter((item) => item.access !== false);
	});

	// Define the photo Menu when only one photo is selected
	function photoMenu(): MenuItem[] {
		if (selectors.selectedPhoto === undefined) {
			return [];
		}

		const menuItems = [];
		const selectedPhoto = selectors.selectedPhoto.value as App.Http.Resources.Models.PhotoResource;
		const albumStore = useAlbumStore();
		const userStore = useUserStore();
		const lycheeStateStore = useLycheeStateStore();

		menuItems.push({
			label: "gallery.menus.approve",
			icon: "lucide:check-circle",
			callback: photoCallbacks.toggleApprove ?? (() => {}),
			access: userStore.isAdmin && !selectedPhoto.is_validated,
		});

		if (selectedPhoto.is_highlighted) {
			menuItems.push({
				label: "gallery.menus.unhighlight",
				icon: "lucide:flag",
				callback: photoCallbacks.unstar ?? (() => {}),
				access: photoCallbacks.unstar !== undefined && (selectors.album?.value?.rights.can_highlight ?? false),
			});
		} else {
			menuItems.push({
				label: "gallery.menus.highlight",
				icon: "lucide:flag",
				callback: photoCallbacks.star ?? (() => {}),
				access: photoCallbacks.star !== undefined && (selectors.album?.value?.rights.can_highlight ?? false),
			});
		}

		menuItems.push(...cullingItems(photoCallbacks, useLycheeStateStore().is_pro_enabled && (selectors.album?.value?.rights.can_cull ?? false)));

		if (
			selectors.album !== undefined &&
			selectors.album.value !== undefined &&
			(selectors.config?.value?.is_model_album === true || albumStore.tagAlbum !== undefined)
		) {
			const cover_album = selectors.album.value as App.Http.Resources.Models.HeadAlbumResource | App.Http.Resources.Models.HeadTagAlbumResource;
			menuItems.push({
				label: cover_album.cover_id === selectedPhoto.id ? "gallery.menus.remove_cover" : "gallery.menus.set_cover",
				icon: "lucide:id-card",
				callback: photoCallbacks.setAsCover,
				access: cover_album.rights.can_edit ?? false,
			});
		}

		if (selectors.config?.value?.is_model_album === true && selectors.album !== undefined && selectors.album.value !== undefined) {
			const parent_album = selectors.album.value as App.Http.Resources.Models.HeadAlbumResource;
			if (parent_album.header_id === selectedPhoto.id) {
				menuItems.push({
					label: "gallery.menus.remove_header",
					icon: "lucide:image",
					callback: photoCallbacks.setAsHeader,
					access: parent_album.rights.can_edit ?? false,
				});
			} else {
				menuItems.push({
					label: "gallery.menus.set_header",
					icon: "lucide:image",
					callback: photoCallbacks.setAsHeader,
					access: parent_album.rights.can_edit ?? false,
				});
			}
		}

		menuItems.push(
			{
				label: "gallery.menus.tag",
				icon: "lucide:tag",
				callback: photoCallbacks.toggleTag,
				access: albumStore.rights?.can_edit ?? false,
			},
			{
				label: "gallery.menus.license",
				icon: "lucide:id-card",
				callback: photoCallbacks.toggleLicense,
				access: albumStore.rights?.can_edit ?? false,
			},
			{
				label: "gallery.menus.apply_renamer",
				icon: "lucide:pencil",
				callback: photoCallbacks.toggleApplyRenamer,
				access: (albumStore.rights?.can_edit ?? false) && (rights.value?.modules.is_mod_renamer_enabled ?? false),
			},
			{
				label: "gallery.menus.scan_faces",
				icon: "lucide:smile",
				callback: photoCallbacks.toggleScanFaces,
				access: (albumStore.rights?.can_edit ?? false) && (lycheeStateStore.is_face_recognition_enabled ?? false),
			},
			{
				is_divider: true,
				access: albumStore.rights?.can_edit ?? false,
			},
			{
				label: "gallery.menus.rename",
				icon: "lucide:square-pen",
				callback: photoCallbacks.toggleRename,
				access: albumStore.rights?.can_edit ?? false,
			},
			{
				label: "gallery.menus.copy_to",
				icon: "lucide:copy",
				callback: photoCallbacks.toggleCopyTo,
				access: albumStore.rights?.can_move_content ?? false,
			},
			{
				label: "gallery.menus.move",
				icon: "lucide:folder",
				callback: photoCallbacks.toggleMove,
				access: albumStore.rights?.can_move_content ?? false,
			},
			{
				label: "gallery.menus.delete",
				icon: "lucide:trash",
				callback: photoCallbacks.toggleDelete,
				access: canDeletePhotos(),
			},
			{
				label: "gallery.menus.download",
				icon: "lucide:cloud-download",
				callback: photoCallbacks.toggleDownload,
				access: albumStore.rights?.can_download ?? false,
			},
		);

		return menuItems;
	}

	// Define the photo Menu when multiple photos are selected
	function photosMenu(): MenuItem[] {
		if (selectors.selectedPhotos === undefined) {
			return [];
		}

		const menuItems = [];
		const albumStore = useAlbumStore();
		const userStore = useUserStore();
		const lycheeStateStore = useLycheeStateStore();

		menuItems.push({
			label: "gallery.menus.approve_all",
			icon: "lucide:check-circle",
			callback: photoCallbacks.toggleApprove ?? (() => {}),
			access: userStore.isAdmin && (selectors.selectedPhotos?.value.some((p) => !p.is_validated) ?? false),
		});
		if (
			selectors.selectedPhotos.value.reduce((acc: boolean, photo: App.Http.Resources.Models.PhotoResource) => acc && photo.is_highlighted, true)
		) {
			menuItems.push({
				label: "gallery.menus.unhighlight_all",
				icon: "lucide:flag",
				callback: photoCallbacks.unstar ?? (() => {}),
				access: photoCallbacks.unstar !== undefined && (selectors.album?.value?.rights.can_highlight ?? false),
			});
		} else {
			menuItems.push({
				label: "gallery.menus.highlight_all",
				icon: "lucide:flag",
				callback: photoCallbacks.star ?? (() => {}),
				access: photoCallbacks.star !== undefined && (selectors.album?.value?.rights.can_highlight ?? false),
			});
		}

		menuItems.push(...cullingItems(photoCallbacks, useLycheeStateStore().is_pro_enabled && (selectors.album?.value?.rights.can_cull ?? false)));

		menuItems.push(
			{
				label: "gallery.menus.tag_all",
				icon: "lucide:tag",
				callback: photoCallbacks.toggleTag,
				access: albumStore.rights?.can_edit ?? false,
			},
			{
				label: "gallery.menus.license_all",
				icon: "lucide:id-card",
				callback: photoCallbacks.toggleLicense,
				access: albumStore.rights?.can_edit ?? false,
			},
			{
				label: "gallery.menus.apply_renamer_all",
				icon: "lucide:pencil",
				callback: photoCallbacks.toggleApplyRenamer,
				access: (albumStore.rights?.can_edit ?? false) && (rights.value?.modules.is_mod_renamer_enabled ?? false),
			},
			{
				label: "gallery.menus.scan_faces_all",
				icon: "lucide:smile",
				callback: photoCallbacks.toggleScanFaces,
				access: (albumStore.rights?.can_edit ?? false) && (lycheeStateStore.is_face_recognition_enabled ?? false),
			},
			{
				is_divider: true,
				access: albumStore.rights?.can_edit ?? false,
			},
			{
				label: "gallery.menus.copy_all_to",
				icon: "lucide:copy",
				callback: photoCallbacks.toggleCopyTo,
				access: albumStore.rights?.can_move_content ?? false,
			},
			{
				label: "gallery.menus.move_all",
				icon: "lucide:folder",
				callback: photoCallbacks.toggleMove,
				access: albumStore.rights?.can_move_content ?? false,
			},
			{
				label: "gallery.menus.delete_all",
				icon: "lucide:trash",
				callback: photoCallbacks.toggleDelete,
				access: canDeletePhotos(),
			},
			{
				label: "gallery.menus.download_all",
				icon: "lucide:cloud-download",
				callback: photoCallbacks.toggleDownload,
				access: albumStore.rights?.can_download ?? false,
			},
		);

		return menuItems;
	}

	function albumMenu() {
		if (selectors.selectedAlbum === undefined) {
			return [];
		}

		const actions: MenuItem[] = [];
		const selectedAlbum = selectors.selectedAlbum.value as App.Http.Resources.Models.ThumbAlbumResource;
		const lycheeStateStore = useLycheeStateStore();

		if (selectors.config?.value?.is_model_album) {
			const parent_album = selectors.album?.value as App.Http.Resources.Models.HeadAlbumResource | undefined;
			actions.push({
				label: parent_album?.cover_id === selectedAlbum.thumb?.id ? "gallery.menus.remove_cover" : "gallery.menus.set_cover",
				icon: "lucide:id-card",
				callback: albumCallbacks.setAsCover,
				access: parent_album?.rights.can_edit ?? false,
			});
		}

		actions.push(
			{
				label: "gallery.menus.rename",
				icon: "lucide:square-pen",
				callback: albumCallbacks.toggleRename,
				access: selectedAlbum.rights.can_edit ?? false,
			},
			{
				label: "gallery.menus.apply_renamer",
				icon: "lucide:pencil",
				callback: albumCallbacks.toggleApplyRenamer,
				access: (selectedAlbum.rights.can_edit ?? false) && (rights.value?.modules.is_mod_renamer_enabled ?? false),
			},
			{
				label: "gallery.menus.scan_faces",
				icon: "lucide:smile",
				callback: albumCallbacks.toggleScanFaces,
				access: (selectedAlbum.rights.can_edit ?? false) && (lycheeStateStore.is_face_recognition_enabled ?? false),
			},
			{
				label: "gallery.menus.merge",
				icon: "lucide:shrink",
				callback: albumCallbacks.toggleMerge,
				access: selectedAlbum.rights.can_merge ?? false,
			},
			{
				label: "gallery.menus.move",
				icon: "lucide:folder",
				callback: albumCallbacks.toggleMove,
				access: selectedAlbum.rights.can_move ?? false,
			},
			{
				label: selectedAlbum.is_pinned ? "gallery.menus.unpin" : "gallery.menus.pin",
				icon: "lucide:pin",
				callback: albumCallbacks.togglePin,
				access: selectedAlbum.rights.can_edit ?? false,
			},
			{
				label: "gallery.menus.delete",
				icon: "lucide:trash",
				callback: albumCallbacks.toggleDelete,
				access: selectedAlbum.rights.can_delete ?? false,
			},
			{
				label: "gallery.menus.download",
				icon: "lucide:cloud-download",
				callback: albumCallbacks.toggleDownload,
				access: selectedAlbum.rights.can_download ?? false,
			},
		);

		function openSelectedAlbumInNewTab(): void {
			openInNewTab(albumHref(router, selectedAlbum.id));
		}

		return [
			{
				label: "gallery.menus.open_in_new_tab",
				icon: "lucide:external-link",
				callback: openSelectedAlbumInNewTab,
				access: true,
			},
			{ is_divider: true, access: hasAccessibleItem(actions) },
			...actions,
		];
	}

	function albumsMenu() {
		return [
			{
				label: "gallery.menus.merge_all",
				icon: "lucide:shrink",
				callback: albumCallbacks.toggleMerge,
				access: selectors.selectedAlbums?.value.reduce(canMerge, true),
			},
			{
				label: "gallery.menus.move_all",
				icon: "lucide:folder",
				callback: albumCallbacks.toggleMove,
				access: selectors.selectedAlbums?.value.reduce(canMove, true),
			},
			{
				label: "gallery.menus.delete_all",
				icon: "lucide:trash",
				callback: albumCallbacks.toggleDelete,
				access: selectors.selectedAlbums?.value.reduce(canDelete, true),
			},
			{
				label: "gallery.menus.download_all",
				icon: "lucide:cloud-download",
				callback: albumCallbacks.toggleDownload,
				access: selectors.selectedAlbums?.value.reduce(canDownload, true),
			},
		];
	}

	function photoMenuOpen(photoId: string, e: MouseEvent): void {
		// Clear up Album selection (if any)
		if (selectors.selectedAlbumsIds !== undefined) {
			selectors.selectedAlbumsIds.value = [];
		}

		if (selectors.selectedPhotosIds === undefined) {
			return;
		}

		// Check if photo was selected already.
		// If not, we replace entire selection.
		if (!selectors.selectedPhotosIds.value.includes(photoId)) {
			selectors.selectedPhotosIds.value = [photoId]; // This allows to add to selection photos which should not be selected.
			// Fix me later.
		}

		// Show menu
		menu.value.show(e);
	}

	function albumMenuOpen(e: MouseEvent, albumId: string): void {
		// Clear up Photo selection (if any)
		if (selectors.selectedPhotosIds !== undefined) {
			selectors.selectedPhotosIds.value = [];
		}

		if (selectors.selectedAlbumsIds === undefined) {
			return;
		}

		// Check if album was selected already.
		// If not, we replace entire selection.
		if (!selectors.selectedAlbumsIds.value.includes(albumId)) {
			selectors.selectedAlbumsIds.value = [albumId]; // This allows to add to the selection albums which should not be selected.
			// Fix me later.
		}

		// Show menu
		menu.value.show(e);
	}

	return { menu, Menu, photoMenuOpen, albumMenuOpen };
}
