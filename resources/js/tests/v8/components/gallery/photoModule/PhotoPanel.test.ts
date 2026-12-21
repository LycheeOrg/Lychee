/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { defineComponent, h, type VNode } from "vue";
import PhotoPanel from "@/v8/components/gallery/photoModule/PhotoPanel.vue";
import { usePhotoStore, type ZoomControls } from "@/stores/PhotoState";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";
import { useUserStore } from "@/stores/UserState";
import PhotoVersionsService from "@/services/photo-versions-service";
import type { ContextMenuItem } from "@nuxt/ui";

/**
 * The right-click menu of the open photo: built from the album rights, shown
 * at fit for the mouse only, and pausing the panel shortcuts while open.
 */
const { globalRights } = vi.hoisted(() => ({ globalRights: { value: undefined as unknown } }));
vi.mock("@/composables/useGlobalRights", () => ({ useGlobalRights: () => ({ rights: globalRights }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@/services/photo-versions-service", () => ({ default: { list: vi.fn(() => new Promise(() => {})) } }));
const pickVersionFile = vi.hoisted(() => vi.fn());
vi.mock("@/v8/composables/photo/useVersionUpload", () => ({ useVersionUpload: () => ({ pick: pickVersionFile }) }));

/** Props given to the element the menu wraps (its trigger, as-child). */
let triggerProps: Record<string, unknown> | null = null;

const contextMenu = defineComponent({
	name: "ContextMenuStub",
	props: { items: { type: Array, default: () => [] }, disabled: { type: Boolean, default: false } },
	emits: ["update:open"],
	setup(_props, { slots }) {
		return () => {
			const children: VNode[] = slots.default?.() ?? [];
			triggerProps = children.find((child) => typeof child.type === "string")?.props ?? null;
			return h("div", children);
		};
	},
});
const slot = { template: "<div><slot /></div>" };
/** The modal's content element, with the classes the panel gives it through `ui.content`. */
const modal = defineComponent({
	name: "ModalStub",
	props: { ui: { type: Object, default: () => ({}) } },
	setup(props, { slots }) {
		return () => h("div", { "data-slot": "content", class: (props.ui as { content?: string }).content }, slots.content?.());
	},
});

let wrapper: VueWrapper | undefined;

function setup(options: { canEdit?: boolean; is360?: boolean } = {}) {
	const canEdit = options.canEdit ?? true;
	usePhotoStore().photo = {
		id: "p1",
		title: "Photo 1",
		is_highlighted: false,
		previous_photo_id: null,
		next_photo_id: null,
		precomputed: { is_video: false, is_raw: false, is_livephoto: false, is_360: options.is360 ?? false },
		size_variants: { medium: null, original: null },
	} as unknown as App.Http.Resources.Models.PhotoResource;
	useAlbumStore().modelAlbum = {
		id: "a1",
		header_id: null,
		cover_id: "p1",
		rights: { can_edit: canEdit, can_highlight: canEdit, can_download: true, can_move_content: canEdit },
	} as unknown as App.Http.Resources.Models.HeadAlbumResource;
	const lycheeStore = useLycheeStateStore();
	lycheeStore.can_rotate = true;
	lycheeStore.is_exif_disabled = true;
}

function zoomControls(): ZoomControls & { zoomAt: ReturnType<typeof vi.fn> } {
	const controls = { toggle: vi.fn(), zoomAt: vi.fn(), zoomIn: vi.fn(), zoomOut: vi.fn(), reset: vi.fn() };
	usePhotoStore().zoom_controls = controls;
	return controls;
}

function mountPanel(props: Record<string, unknown> = {}) {
	wrapper = mount(PhotoPanel, {
		props: { isMapVisible: false, canDelete: true, inAlbum: true, ...props },
		global: {
			mocks: { $t: (key: string) => key },
			// Nuxt UI components resolve with and without their `U` prefix, so both names are stubbed.
			stubs: {
				Modal: modal,
				UModal: modal,
				Main: slot,
				UMain: slot,
				DashboardGroup: slot,
				UDashboardGroup: slot,
				ContextMenu: contextMenu,
				UContextMenu: contextMenu,
				PhotoHeader: true,
				PhotoDetails: true,
				PhotoBox: true,
				NextPrevious: true,
				Overlay: true,
				PhotoRatingOverlay: true,
				Dock: true,
				PhotoCullBadge: true,
				PhotoVersionCompare: true,
				PhotoVersionsDrawer: true,
				PhotoCommentDrawer: true,
				LightroomEditDrawer: true,
			},
		},
	});
	return wrapper;
}

function menu(panel: VueWrapper) {
	return panel.findComponent(contextMenu);
}

function items(panel: VueWrapper): ContextMenuItem[][] {
	return menu(panel).props("items") as ContextMenuItem[][];
}

function labels(panel: VueWrapper): string[][] {
	return items(panel).map((section) => section.map((item) => item.label as string));
}

/** The menu entry with this label, `undefined` when not shown. */
function entry(panel: VueWrapper, label: string): ContextMenuItem | undefined {
	return items(panel)
		.flat()
		.find((item) => item.label === label);
}

function photoArea(panel: VueWrapper) {
	return panel.find(".animate-zoomIn");
}

describe("PhotoPanel right-click menu", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		globalRights.value = undefined;
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.useRealTimers();
	});

	it("offers an editor of the album every action, Zoom first", () => {
		setup();
		zoomControls();
		const panel = mountPanel();

		expect(labels(panel)).toEqual([
			["gallery.menus.zoom"],
			["gallery.menus.download", "gallery.menus.copy_to", "gallery.menus.move"],
			["gallery.photo.actions.rotate_cw", "gallery.photo.actions.rotate_ccw"],
			["gallery.menus.set_header", "gallery.menus.remove_cover", "gallery.menus.highlight"],
			["gallery.menus.delete"],
		]);
		expect(entry(panel, "gallery.menus.delete")?.color).toBe("error");
		expect(menu(panel).props("disabled")).toBe(false);
	});

	it("offers a visitor what the album lets them do", () => {
		setup({ canEdit: false });
		zoomControls();
		// Feature 129: the highlight right comes from the album (grants_highlight).
		useAlbumStore().modelAlbum!.rights.can_highlight = true;
		const panel = mountPanel();

		expect(labels(panel)).toEqual([["gallery.menus.zoom"], ["gallery.menus.download"], ["gallery.menus.highlight"]]);
	});

	it("leaves the album header and cover to the album view", () => {
		setup();
		zoomControls();
		const shown = labels(mountPanel({ inAlbum: false })).flat();

		expect(shown).not.toContain("gallery.menus.set_header");
		expect(shown).not.toContain("gallery.menus.remove_cover");
		expect(shown).toContain("gallery.menus.highlight");
	});

	it("follows the delete right of the view", () => {
		setup();
		zoomControls();

		expect(labels(mountPanel({ canDelete: false })).flat()).not.toContain("gallery.menus.delete");
	});

	it("only zooms where the view wires no photo action", () => {
		setup();
		zoomControls();
		useAlbumStore().modelAlbum!.rights.can_highlight = true;

		expect(labels(mountPanel({ noPhotoActions: true }))).toEqual([["gallery.menus.zoom"]]);
	});

	it("has no Zoom where the photo has no zoom controls", () => {
		setup();
		const panel = mountPanel();

		expect(labels(panel)[0]).toEqual(["gallery.menus.download", "gallery.menus.copy_to", "gallery.menus.move"]);
	});

	it("zooms in on the point that was right-clicked", async () => {
		setup();
		const controls = zoomControls();
		const panel = mountPanel();

		await photoArea(panel).trigger("contextmenu", { clientX: 120, clientY: 80 });
		entry(panel, "gallery.menus.zoom")?.onSelect?.(new Event("select"));

		expect(controls.zoomAt).toHaveBeenCalledWith(120, 80);
	});

	it("opens the download dialog of the photo", () => {
		setup();
		zoomControls();
		const panel = mountPanel();

		entry(panel, "gallery.menus.download")?.onSelect?.(new Event("select"));

		expect(useTogglablesStateStore().is_download_photo_visible).toBe(true);
	});

	it.each([
		["gallery.menus.copy_to", "toggleCopy"],
		["gallery.menus.move", "toggleMove"],
		["gallery.photo.actions.rotate_cw", "rotatePhotoCW"],
		["gallery.photo.actions.rotate_ccw", "rotatePhotoCCW"],
		["gallery.menus.set_header", "setAlbumHeader"],
		["gallery.menus.remove_cover", "setAlbumCover"],
		["gallery.menus.highlight", "toggleHighlight"],
		["gallery.menus.delete", "toggleDelete"],
	])("hands %s to the view as %s", (label, event) => {
		setup();
		zoomControls();
		const panel = mountPanel();

		entry(panel, label)?.onSelect?.(new Event("select"));

		expect(panel.emitted(event)).toHaveLength(1);
	});

	it("leaves the browser's menu once zoomed in", () => {
		setup();
		zoomControls();
		usePhotoStore().is_zoomed = true;

		expect(menu(mountPanel()).props("disabled")).toBe(true);
	});

	it("leaves the browser's menu during a slideshow", () => {
		setup();
		zoomControls();
		useTogglablesStateStore().is_slideshow_active = true;

		expect(menu(mountPanel()).props("disabled")).toBe(true);
	});

	it("leaves the browser's long-press menu to touch, and answers the mouse again", async () => {
		setup();
		zoomControls();
		const panel = mountPanel();

		await photoArea(panel).trigger("pointerdown", { pointerType: "touch" });
		expect(menu(panel).props("disabled")).toBe(true);

		await photoArea(panel).trigger("pointerdown", { pointerType: "mouse", button: 2 });
		expect(menu(panel).props("disabled")).toBe(false);
	});

	it("turns the iOS long-press callout back on, which the menu trigger turns off", () => {
		// Reka merges the trigger's own style first and the wrapped element's last: this one wins.
		setup();
		zoomControls();
		mountPanel();

		expect(triggerProps?.style).toEqual({ WebkitTouchCallout: "default" });
	});

	it("leaves the browser's menu where nothing would be offered", () => {
		// A visitor without download right, on a photo without zoom controls (a video).
		setup({ canEdit: false });
		useAlbumStore().modelAlbum!.rights.can_download = false;
		const panel = mountPanel();

		expect(items(panel)).toEqual([]);
		expect(menu(panel).props("disabled")).toBe(true);
	});

	it("pauses the panel shortcuts while open, until the closing key is dispatched", async () => {
		vi.useFakeTimers();
		setup();
		zoomControls();
		const panel = mountPanel();
		const togglableStore = useTogglablesStateStore();

		menu(panel).vm.$emit("update:open", true);
		expect(togglableStore.is_photo_context_menu_open).toBe(true);
		expect(togglableStore.is_modal_open).toBe(true);

		menu(panel).vm.$emit("update:open", false);
		expect(togglableStore.is_photo_context_menu_open).toBe(true);

		vi.runAllTimers();
		expect(togglableStore.is_photo_context_menu_open).toBe(false);
	});

	it("stays paused when the menu opens again before the pause ends", () => {
		vi.useFakeTimers();
		setup();
		zoomControls();
		const panel = mountPanel();
		const togglableStore = useTogglablesStateStore();

		menu(panel).vm.$emit("update:open", true);
		menu(panel).vm.$emit("update:open", false);
		menu(panel).vm.$emit("update:open", true);
		vi.runAllTimers();

		expect(togglableStore.is_photo_context_menu_open).toBe(true);
	});

	it("releases the shortcuts when the photo closes with the menu open", () => {
		setup();
		zoomControls();
		const panel = mountPanel();
		menu(panel).vm.$emit("update:open", true);

		panel.unmount();
		wrapper = undefined;

		expect(useTogglablesStateStore().is_photo_context_menu_open).toBe(false);
	});
});

describe("PhotoPanel label border (Feature 129, UI-129-09)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		globalRights.value = undefined;
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
	});

	it("frames the content with a soft inner shadow in the label's colour at 50 %, drawn above its children", () => {
		setup();
		usePhotoStore().photo!.colour_label = "green";
		const classes = mountPanel().find('[data-slot="content"]').classes();

		expect(classes).toEqual(
			expect.arrayContaining([
				"after:pointer-events-none",
				"after:absolute",
				"after:inset-0",
				"after:z-50",
				"after:shadow-[inset_0_0_24px_6px]",
				"after:shadow-green-500/50",
			]),
		);
		expect(classes).not.toContain("border-4");
	});

	it("has no frame without a label", () => {
		setup();

		expect(
			mountPanel()
				.find('[data-slot="content"]')
				.classes()
				.filter((c) => c.startsWith("after:")),
		).toEqual([]);
	});
});

describe("PhotoPanel wheel navigation", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		globalRights.value = undefined;
		vi.useFakeTimers();
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.useRealTimers();
	});

	/** Turns the wheel down once, past the debounce of the panel. */
	function turnWheel() {
		window.dispatchEvent(new WheelEvent("wheel", { deltaY: 100 }));
		vi.advanceTimersByTime(50);
	}

	it("moves to the next photo", () => {
		setup();
		const panel = mountPanel();

		turnWheel();

		expect(panel.emitted("next")).toHaveLength(1);
	});

	it("keeps the photo while the shortcuts help is open over it: the wheel scrolls the help", () => {
		setup();
		const panel = mountPanel();
		useTogglablesStateStore().is_keybindings_help_open = true;

		turnWheel();

		expect(panel.emitted("next")).toBeUndefined();
	});

	it("keeps the photo while a dialog of the photo is open", () => {
		setup();
		const panel = mountPanel();
		useTogglablesStateStore().is_download_photo_visible = true;

		turnWheel();

		expect(panel.emitted("next")).toBeUndefined();
	});
});

describe("PhotoPanel dock (Feature 133)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		globalRights.value = undefined;
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
	});

	it("has no dock for a reader who may only read comments: their button is in the header", () => {
		setup({ canEdit: false });
		useAlbumStore().modelAlbum!.rights.can_read_comments = true;

		expect(mountPanel().findComponent({ name: "Dock" }).exists()).toBe(false);
	});

	it("has no dock for a viewer with nothing to do in it", () => {
		setup({ canEdit: false });

		expect(mountPanel().findComponent({ name: "Dock" }).exists()).toBe(false);
	});
});

describe("PhotoPanel comparing versions (Feature 134, FR-134-19, S-134-35)", () => {
	type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

	function version(number: number): PhotoVersion {
		return {
			size_variant_id: 100 + number,
			version: number,
			is_current: number === 0,
			width: 1,
			height: 1,
			filesize: 1,
			has_raw: false,
			thumb_url: null,
			compare_variant: "original",
		};
	}

	/** Version 1 of the open photo compared with the current one. */
	function compare() {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0), version(1)]);
		store.openCompare(1);
		return store;
	}

	beforeEach(() => {
		setActivePinia(createPinia());
		globalRights.value = undefined;
		setup();
		usePhotoStore().photo!.previous_photo_id = "p0";
		usePhotoStore().photo!.next_photo_id = "p2";
		useLycheeStateStore().is_exif_disabled = false;
		// An editor on SE: the panel asks the list, which holds the versions compared.
		useLycheeStateStore().is_se_enabled = true;
		useUserStore().user = { id: 1 } as unknown as App.Http.Resources.Models.UserResource;
		vi.mocked(PhotoVersionsService.list).mockResolvedValue({ data: { versions: [version(0), version(1)] } } as never);
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.useRealTimers();
	});

	it("shows the photo, its arrows, overlays and dock while nothing is compared", () => {
		const panel = mountPanel();

		expect(panel.findComponent({ name: "PhotoVersionCompare" }).exists()).toBe(false);
		expect(panel.findComponent({ name: "PhotoBox" }).exists()).toBe(true);
		expect(panel.findAllComponents({ name: "NextPrevious" })).toHaveLength(2);
	});

	it("shows the comparison in place of the photo, without arrows, overlays, dock or right-click menu", () => {
		compare();
		const panel = mountPanel();

		expect(panel.findComponent({ name: "PhotoVersionCompare" }).exists()).toBe(true);
		for (const name of ["PhotoBox", "NextPrevious", "Overlay", "PhotoCullBadge", "PhotoRatingOverlay", "Dock"]) {
			expect(panel.findComponent({ name }).exists(), name).toBe(false);
		}
		expect(menu(panel).exists()).toBe(false);
	});

	it("ends the comparison when the photo changes", async () => {
		const store = compare();
		mountPanel();

		usePhotoStore().photo = { ...usePhotoStore().photo!, id: "p2" };
		await flushPromises();

		expect(store.compared).toBeUndefined();
	});

	it("ends the comparison when the photo view closes", () => {
		const store = compare();
		mountPanel().unmount();
		wrapper = undefined;

		expect(store.compared).toBeUndefined();
	});

	it("does not change photo with the wheel while comparing", async () => {
		vi.useFakeTimers();
		compare();
		const panel = mountPanel();

		window.dispatchEvent(new WheelEvent("wheel", { deltaY: 100 }));
		await vi.advanceTimersByTimeAsync(50);

		expect(panel.emitted("next")).toBeUndefined();
	});

	it("changes photo with the wheel when nothing is compared", async () => {
		vi.useFakeTimers();
		const panel = mountPanel();

		window.dispatchEvent(new WheelEvent("wheel", { deltaY: 100 }));
		await vi.advanceTimersByTimeAsync(50);

		expect(panel.emitted("next")).toHaveLength(1);
	});
});

describe("PhotoPanel versions drawer (Feature 134, FR-134-18, S-134-36 … 38)", () => {
	type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

	function version(number: number): PhotoVersion {
		return {
			size_variant_id: 100 + number,
			version: number,
			is_current: number === 0,
			width: 1,
			height: 1,
			filesize: 1,
			has_raw: false,
			thumb_url: null,
			compare_variant: "original",
		};
	}

	/** The screen: `narrow` below `lg`, `portrait` taller than wide. */
	function screen(options: { narrow: boolean; portrait: boolean }) {
		window.matchMedia = vi.fn((query: string) => ({
			matches: (query.includes("max-width") && options.narrow) || (query.includes("orientation: portrait") && options.portrait),
			media: query,
			onchange: null,
			addEventListener: vi.fn(),
			removeEventListener: vi.fn(),
			addListener: vi.fn(),
			removeListener: vi.fn(),
			dispatchEvent: vi.fn(),
		})) as unknown as typeof window.matchMedia;
	}

	function asEditorOnSe() {
		useLycheeStateStore().is_se_enabled = true;
		useUserStore().user = { id: 1 } as unknown as App.Http.Resources.Models.UserResource;
	}

	function drawer(panel: VueWrapper) {
		return panel.findComponent({ name: "PhotoVersionsDrawer" });
	}

	/** The drawer of the open photo, open, with version 1 compared. */
	async function openDrawer() {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0), version(1)]);
		vi.mocked(PhotoVersionsService.list).mockResolvedValue({ data: { versions: [version(0), version(1)] } } as never);
		const panel = mountPanel();
		await flushPromises();
		store.openVersions();
		await flushPromises();
		return { panel, store };
	}

	beforeEach(() => {
		setActivePinia(createPinia());
		globalRights.value = undefined;
		setup();
		useLycheeStateStore().is_exif_disabled = false;
		asEditorOnSe();
		vi.mocked(PhotoVersionsService.list).mockReset();
		vi.mocked(PhotoVersionsService.list).mockReturnValue(new Promise(() => {}));
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		delete (window as { matchMedia?: unknown }).matchMedia;
	});

	it("asks the versions of the photo for an editor on SE, and again for the next photo", async () => {
		mountPanel();
		expect(PhotoVersionsService.list).toHaveBeenCalledWith("p1");

		usePhotoStore().photo = { ...usePhotoStore().photo!, id: "p2" };
		await flushPromises();

		expect(PhotoVersionsService.list).toHaveBeenLastCalledWith("p2");
		expect(PhotoVersionsService.list).toHaveBeenCalledTimes(2);
	});

	it("asks nothing for a guest, a user who may not edit the photo, or the free edition", () => {
		useUserStore().user = undefined;
		mountPanel().unmount();

		asEditorOnSe();
		useLycheeStateStore().is_se_enabled = false;
		mountPanel().unmount();

		setup({ canEdit: false });
		asEditorOnSe();
		mountPanel().unmount();
		wrapper = undefined;

		expect(PhotoVersionsService.list).not.toHaveBeenCalled();
	});

	/** A smart album showing another user's photo (`SA_override_visibility`): its rights grant edit, the photo is not the reader's. */
	function inSmartAlbumOfAnotherOwner() {
		const albumStore = useAlbumStore();
		albumStore.modelAlbum = undefined;
		albumStore.smartAlbum = {
			id: "unsorted",
			rights: { can_edit: true, can_highlight: false, can_download: true, can_move_content: true },
		} as unknown as App.Http.Resources.Models.HeadSmartAlbumResource;
		usePhotoStore().photo = { ...usePhotoStore().photo!, owner_id: 2 } as App.Http.Resources.Models.PhotoResource;
	}

	it("asks the versions of another user's photo in a smart album for an administrator only (S-134-64)", () => {
		inSmartAlbumOfAnotherOwner();
		mountPanel().unmount();
		expect(PhotoVersionsService.list).not.toHaveBeenCalled();

		useUserStore().user = { id: 1, may_administrate: true } as unknown as App.Http.Resources.Models.UserResource;
		mountPanel();

		expect(PhotoVersionsService.list).toHaveBeenCalledWith("p1");
	});

	it("shows no drawer while it is closed", async () => {
		vi.mocked(PhotoVersionsService.list).mockResolvedValue({ data: { versions: [version(0), version(1)] } } as never);
		const panel = mountPanel();
		await flushPromises();

		expect(drawer(panel).exists()).toBe(false);
	});

	it("shows the drawer for a single version when the reader may upload one (Q-134-19 A)", async () => {
		vi.mocked(PhotoVersionsService.list).mockResolvedValue({ data: { versions: [version(0)], can_upload: true } } as never);
		const panel = mountPanel();
		await flushPromises();

		usePhotoVersionsStore().openVersions();
		await flushPromises();

		expect(drawer(panel).exists()).toBe(true);
	});

	it("offers to upload a new version from the right-click menu, which opens the drawer and asks for a file (UI-134-08)", async () => {
		vi.mocked(PhotoVersionsService.list).mockResolvedValue({ data: { versions: [version(0)], can_upload: true } } as never);
		const panel = mountPanel();
		await flushPromises();

		const upload = entry(panel, "gallery.photo.versions.upload");
		expect(upload).toBeDefined();
		(upload!.onSelect as () => void)();
		await flushPromises();

		expect(usePhotoVersionsStore().is_open).toBe(true);
		expect(pickVersionFile).toHaveBeenCalledWith("p1", null);
	});

	it("offers no upload of a version to a reader who may not, nor while one is sent", async () => {
		vi.mocked(PhotoVersionsService.list).mockResolvedValue({ data: { versions: [version(0), version(1)], can_upload: false } } as never);
		const panel = mountPanel();
		await flushPromises();
		expect(entry(panel, "gallery.photo.versions.upload")).toBeUndefined();

		const store = usePhotoVersionsStore();
		store.setVersions("p1", [version(0), version(1)], true);
		store.upload = { photo_id: "p1", file_name: "edit.jpg", progress: 10, stage: "uploading" };
		await flushPromises();
		expect(entry(panel, "gallery.photo.versions.upload")).toBeUndefined();
	});

	it("puts the open drawer beside the photo", async () => {
		const { panel } = await openDrawer();

		expect(drawer(panel).props("placement")).toBe("side");
		expect(drawer(panel).props("photoId")).toBe("p1");
	});

	it("brings the drawer from the bottom on a screen taller than wide and narrower than lg, beside the photo when held sideways", async () => {
		screen({ narrow: true, portrait: true });
		const { panel } = await openDrawer();
		expect(drawer(panel).props("placement")).toBe("bottom");
		panel.unmount();
		wrapper = undefined;

		setActivePinia(createPinia());
		setup();
		asEditorOnSe();
		screen({ narrow: true, portrait: false });
		const sideways = await openDrawer();
		expect(drawer(sideways.panel).props("placement")).toBe("side");
	});

	it("keeps one drawer at a time on the end side", async () => {
		const togglables = useTogglablesStateStore();
		const { store } = await openDrawer();
		togglables.are_details_open = true;
		await flushPromises();
		expect(store.is_open).toBe(false);
		expect(store.compared).toBeUndefined();

		store.openVersions();
		await flushPromises();
		expect(togglables.are_details_open).toBe(false);

		togglables.is_lightroom_open = true;
		await flushPromises();
		expect(store.is_open).toBe(false);

		store.openVersions();
		await flushPromises();
		expect(togglables.is_lightroom_open).toBe(false);
	});

	it("forgets the versions when the photo view closes", async () => {
		const { panel, store } = await openDrawer();

		panel.unmount();
		wrapper = undefined;

		expect(store.photo_id).toBeUndefined();
		expect(store.is_open).toBe(false);
	});
});
