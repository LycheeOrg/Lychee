import { useTogglablesStateStore } from "@/stores/ModalsState";
import { usePhotoStore, type ZoomControls } from "@/stores/PhotoState";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";
import { defineShortcuts, type ShortcutsConfig, type ShortcutsOptions } from "@nuxt/ui/composables/defineShortcuts";
import { computed, toValue, type MaybeRefOrGetter } from "vue";

export type LocalSelection = {
	has: MaybeRefOrGetter<boolean>;
	clear: () => void;
};

export type PanelShortcutsOptions = ShortcutsOptions & {
	localSelection?: LocalSelection;
	// Gate for modals that live outside the Pinia-backed togglables store
	// (e.g. module-level singleton state shared with v7), so shortcuts still
	// pause while they're open.
	extraModalOpen?: MaybeRefOrGetter<boolean>;
};

const RATING_KEYS = ["1", "2", "3", "4", "5"];

/**
 * Feature 078 (FR-078-11, FR-078-21): zoom keys for the open photo. `z`, `+`/`=`
 * and `-` while it is zoomable; while it is zoomed, `escape` and `0` reset the
 * zoom instead of the view's binding and the rating keys `1`–`5` are inactive.
 */
function withZoomShortcuts(shortcuts: ShortcutsConfig, controls: ZoomControls | undefined, isZoomed: boolean): ShortcutsConfig {
	if (controls === undefined) {
		return shortcuts;
	}

	const zoomable: ShortcutsConfig = { ...shortcuts, z: controls.toggle, "+": controls.zoomIn, "=": controls.zoomIn, "-": controls.zoomOut };
	if (!isZoomed) {
		return zoomable;
	}

	const withoutRatings = Object.fromEntries(Object.entries(zoomable).filter(([key]) => !RATING_KEYS.includes(key)));
	return { ...withoutRatings, escape: controls.reset, "0": controls.reset };
}

/** Feature 082 (FR-082-09): `v` switches an open 360° photo between the sphere and the flat image. */
function withSphereShortcut(shortcuts: ShortcutsConfig, isSphereCapable: boolean, toggle: () => void): ShortcutsConfig {
	if (!isSphereCapable) {
		return shortcuts;
	}
	return { ...shortcuts, v: toggle };
}

/**
 * Feature 134 (FR-134-19): while two versions are compared, the view's keys
 * pause; Escape ends the comparison and closes the versions drawer (Q-134-16 A),
 * from its slider too, unless one of its version menus is open (Escape closes
 * that menu first).
 */
function comparingShortcuts(isMenuOpen: boolean, close: () => void): ShortcutsConfig {
	return isMenuOpen ? {} : { escape: { usingInput: true, handler: close } };
}

/** Feature 134 (FR-134-18): with the versions drawer open and nothing compared, Escape closes the drawer. */
function withVersionsDrawerEscape(shortcuts: ShortcutsConfig, isOpen: boolean, close: () => void): ShortcutsConfig {
	return isOpen ? { ...shortcuts, escape: close } : shortcuts;
}

export function definePanelShortcuts(config: MaybeRefOrGetter<ShortcutsConfig>, options?: PanelShortcutsOptions) {
	const togglableStore = useTogglablesStateStore();
	const photoStore = usePhotoStore();
	const versionsStore = usePhotoVersionsStore();

	const { localSelection, extraModalOpen, ...shortcutsOptions } = options ?? {};

	const hasSelection = computed(
		() =>
			togglableStore.selectedPhotosIds.length > 0 ||
			togglableStore.selectedAlbumsIds.length > 0 ||
			(localSelection !== undefined && toValue(localSelection.has)),
	);

	function clearSelection() {
		togglableStore.selectedPhotosIds = [];
		togglableStore.selectedAlbumsIds = [];
		localSelection?.clear();
	}

	const panelConfig = computed<ShortcutsConfig>(() => {
		if (togglableStore.is_modal_open || toValue(extraModalOpen)) {
			return {};
		}
		if (versionsStore.isComparing(photoStore.photo?.id)) {
			return comparingShortcuts(versionsStore.is_menu_open, versionsStore.closeVersions);
		}

		const shortcuts = photoStore.isLoaded
			? withVersionsDrawerEscape(
					withSphereShortcut(
						withZoomShortcuts(toValue(config), photoStore.zoom_controls, photoStore.is_zoomed),
						photoStore.isSphereCapable,
						photoStore.toggleSphereFlat,
					),
					versionsStore.is_open,
					versionsStore.closeVersions,
				)
			: toValue(config);
		if (!hasSelection.value || photoStore.isLoaded) {
			return shortcuts;
		}

		return { ...shortcuts, escape: { usingInput: true, handler: clearSelection } };
	});

	return defineShortcuts(panelConfig, shortcutsOptions);
}
