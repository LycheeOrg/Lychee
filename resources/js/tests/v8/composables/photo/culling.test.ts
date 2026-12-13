/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { defineComponent, h, ref } from "vue";
import { mount } from "@vue/test-utils";

const { cull, colourLabel } = vi.hoisted(() => ({
	cull: vi.fn(() => Promise.resolve({})),
	colourLabel: vi.fn(() => Promise.resolve({})),
}));

vi.mock("@/services/photo-service", () => ({ default: { cull, colourLabel } }));
vi.mock("@/services/album-service", () => ({ default: { clearCache: vi.fn() } }));
vi.mock("vue-router", () => ({ useRouter: () => ({ currentRoute: { value: { name: "gallery", params: {} } }, resolve: vi.fn() }) }));
vi.mock("@/composables/useGlobalRights", () => ({ useGlobalRights: () => ({ rights: { value: undefined } }) }));

import {
	COLOUR_LABEL_BG,
	COLOUR_LABEL_FRAME,
	COLOUR_LABEL_SHADOW,
	COLOUR_LABEL_TEXT,
	COLOUR_LABELS,
	useCapsLockAdvance,
	useCulling,
	useColourLabelKeys,
} from "@/v8/composables/photo/culling";
import { useContextMenu, type AlbumCallbacks, type PhotoCallbacks } from "@/v8/composables/contextMenus/contextMenu";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { usePhotosStore } from "@/stores/PhotosState";
import { usePhotoStore } from "@/stores/PhotoState";
import { useAlbumActions } from "@/composables/album/albumActions";
import { CullStatus } from "@/utils/cullStatus";

type Photo = App.Http.Resources.Models.PhotoResource;

function photo(id: string, colour: App.Enum.ColourLabel | null = null): Photo {
	return { id, is_highlighted: false, cull_status: CullStatus.UNFLAGGED, colour_label: colour, is_validated: true } as unknown as Photo;
}

function regularAlbum(rights: Partial<App.Http.Resources.Rights.AlbumRightsResource>) {
	useAlbumStore().modelAlbum = { id: "a1", rights } as unknown as App.Http.Resources.Models.HeadAlbumResource;
}

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

beforeEach(() => {
	setActivePinia(createPinia());
	cull.mockClear();
	colourLabel.mockClear();
	useLycheeStateStore().is_pro_enabled = true;
});

describe("useCulling (Feature 129, FR-129-12)", () => {
	it("picks in the open regular album and updates the stores", async () => {
		regularAlbum({ can_cull: true });
		const p = photo("p1");
		usePhotosStore().photos = [p];

		useCulling().setCullStatus(["p1"], CullStatus.PICKED);
		await flush();

		expect(cull).toHaveBeenCalledWith("a1", ["p1"], CullStatus.PICKED);
		expect(usePhotosStore().photos[0].cull_status).toBe(CullStatus.PICKED);
	});

	it("does nothing without the cull right or without Pro", () => {
		regularAlbum({ can_cull: false });
		useCulling().setCullStatus(["p1"], CullStatus.PICKED);

		regularAlbum({ can_cull: true });
		useLycheeStateStore().is_pro_enabled = false;
		useCulling().setColourLabel(["p1"], "red");

		expect(cull).not.toHaveBeenCalled();
		expect(colourLabel).not.toHaveBeenCalled();
	});

	it("colour key: sets on all when one lacks it, clears when all have it (S-129-15)", () => {
		regularAlbum({ can_cull: true });
		const { toggleColourLabel } = useCulling();

		toggleColourLabel([photo("p1", "green"), photo("p2"), photo("p3")], "green");
		expect(colourLabel).toHaveBeenLastCalledWith("a1", ["p1", "p2", "p3"], "green");

		toggleColourLabel([photo("p1", "green"), photo("p2", "green")], "green");
		expect(colourLabel).toHaveBeenLastCalledWith("a1", ["p1", "p2"], null);
	});
});

describe("writes resolve whether they were written (FR-129-12, Q-129-45)", () => {
	it("resolves true once the server accepts", async () => {
		regularAlbum({ can_cull: true });
		const { setCullStatus, setColourLabel } = useCulling();

		await expect(setCullStatus(["p1"], CullStatus.PICKED)).resolves.toBe(true);
		await expect(setColourLabel(["p1"], "red")).resolves.toBe(true);
	});

	it("resolves false without the right or when the server refuses", async () => {
		regularAlbum({ can_cull: false });
		await expect(useCulling().setCullStatus(["p1"], CullStatus.PICKED)).resolves.toBe(false);

		regularAlbum({ can_cull: true });
		cull.mockImplementationOnce(() => Promise.reject(new Error("refused")));
		await expect(useCulling().setCullStatus(["p1"], CullStatus.PICKED)).resolves.toBe(false);
		colourLabel.mockImplementationOnce(() => Promise.reject(new Error("refused")));
		await expect(useCulling().setColourLabel(["p1"], "red")).resolves.toBe(false);
	});
});

describe("Caps Lock advance in the photo view (FR-129-12, Q-129-45, S-129-38)", () => {
	function key(capsLock: boolean): KeyboardEvent {
		return { getModifierState: (name: string) => name === "CapsLock" && capsLock } as KeyboardEvent;
	}

	function openPhoto(id: string, next: string | null) {
		usePhotoStore().photo = { ...photo(id), next_photo_id: next } as unknown as Photo;
	}

	it("opens the next photo once the write succeeds", async () => {
		openPhoto("p1", "p2");
		const next = vi.fn();

		useCapsLockAdvance(next).advanceAfter(key(true), Promise.resolve(true));
		await flush();

		expect(next).toHaveBeenCalledOnce();
	});

	it("stays without Caps Lock, after a failed write and at the last photo", async () => {
		const next = vi.fn();
		const { advanceAfter } = useCapsLockAdvance(next);

		openPhoto("p1", "p2");
		advanceAfter(key(false), Promise.resolve(true));
		advanceAfter(key(true), Promise.resolve(false));
		advanceAfter(undefined, Promise.resolve(true));
		openPhoto("p9", null);
		advanceAfter(key(true), Promise.resolve(true));
		await flush();

		expect(next).not.toHaveBeenCalled();
	});

	it("stays in the grid", async () => {
		const next = vi.fn();

		useCapsLockAdvance(next).advanceAfter(key(true), Promise.resolve(true));
		await flush();

		expect(next).not.toHaveBeenCalled();
	});

	it("stays when another photo is open by the time the server answers", async () => {
		openPhoto("p1", "p2");
		const next = vi.fn();
		let answer: (written: boolean) => void = () => {};
		const write = new Promise<boolean>((resolve) => (answer = resolve));

		useCapsLockAdvance(next).advanceAfter(key(true), write);
		openPhoto("p3", "p4");
		answer(true);
		await flush();

		expect(next).not.toHaveBeenCalled();
	});
});

describe("colour keys by physical key (FR-129-12)", () => {
	function mountKeys(targets: Photo[], after?: (event: KeyboardEvent, write: Promise<boolean>) => void) {
		return mount(
			defineComponent({
				setup() {
					useColourLabelKeys(() => targets, after);
					return () => h("div", [h("input", { id: "field" })]);
				},
			}),
			{ attachTo: document.body },
		);
	}

	it("labels on Digit8 whatever the layout produces as key", () => {
		regularAlbum({ can_cull: true });
		const wrapper = mountKeys([photo("p1")]);

		window.dispatchEvent(new KeyboardEvent("keydown", { code: "Digit8", key: "_" }));

		expect(colourLabel).toHaveBeenCalledWith("a1", ["p1"], "green");
		wrapper.unmount();
	});

	it("hands the key and the write to the caller, for the Caps Lock advance", async () => {
		regularAlbum({ can_cull: true });
		const after = vi.fn();
		const wrapper = mountKeys([photo("p1")], after);

		const event = new KeyboardEvent("keydown", { code: "Digit6", key: "6" });
		window.dispatchEvent(event);

		expect(after).toHaveBeenCalledOnce();
		expect(after.mock.calls[0][0]).toBe(event);
		await expect(after.mock.calls[0][1]).resolves.toBe(true);
		wrapper.unmount();
	});

	it("ignores keys typed in an input and with modifiers", () => {
		regularAlbum({ can_cull: true });
		const wrapper = mountKeys([photo("p1")]);

		wrapper.find("#field").element.dispatchEvent(new KeyboardEvent("keydown", { code: "Digit6", key: "6", bubbles: true }));
		window.dispatchEvent(new KeyboardEvent("keydown", { code: "Digit6", key: "6", ctrlKey: true }));

		expect(colourLabel).not.toHaveBeenCalled();
		wrapper.unmount();
	});
});

describe("culling entries of the context menu (FR-129-12, UI-129-11)", () => {
	function menu(callbacks: Partial<PhotoCallbacks>, canCull: boolean) {
		const p = photo("p1");
		const { Menu } = useContextMenu(
			{
				album: ref({ id: "a1", rights: { can_cull: canCull, can_highlight: false } }) as never,
				selectedPhoto: ref(p),
				selectedPhotos: ref([p]),
				selectedPhotosIds: ref([p.id]),
			},
			callbacks as PhotoCallbacks,
			{} as AlbumCallbacks,
		);
		return Menu.value;
	}

	function labels(callbacks: Partial<PhotoCallbacks>, canCull: boolean): string[] {
		return menu(callbacks, canCull).map((item) => item.label ?? "divider");
	}

	function submenu(label: string) {
		return menu(callbacks, true).find((item) => item.label === label)?.children ?? [];
	}

	const callbacks = { setCullStatus: vi.fn(), setColourLabel: vi.fn() };

	it("groups pick, reject and clear in one submenu, the colours and clear in another", () => {
		expect(labels(callbacks, true)).toEqual(expect.arrayContaining(["gallery.menus.cull", "gallery.menus.colour_label"]));
		expect(labels(callbacks, true)).not.toContain("gallery.menus.pick");
		expect(submenu("gallery.menus.cull").map((item) => item.label)).toEqual([
			"gallery.menus.pick",
			"gallery.menus.reject",
			"gallery.menus.clear_cull",
		]);
		expect(submenu("gallery.menus.colour_label").map((item) => item.label)).toEqual([
			"gallery.filter.colour_red",
			"gallery.filter.colour_yellow",
			"gallery.filter.colour_green",
			"gallery.filter.colour_blue",
			"gallery.filter.colour_purple",
			"gallery.menus.clear_label",
		]);
	});

	it("puts a filled dot of its colour in front of each colour", () => {
		expect(
			submenu("gallery.menus.colour_label")
				.slice(0, 5)
				.map((item) => [item.icon, item.iconClass]),
		).toEqual([
			["lucide:circle", "text-red-500 [&>circle]:fill-current"],
			["lucide:circle", "text-yellow-400 [&>circle]:fill-current"],
			["lucide:circle", "text-green-500 [&>circle]:fill-current"],
			["lucide:circle", "text-blue-500 [&>circle]:fill-current"],
			["lucide:circle", "text-purple-500 [&>circle]:fill-current"],
		]);
	});

	it("calls the callbacks from the submenus", () => {
		callbacks.setCullStatus.mockClear();
		callbacks.setColourLabel.mockClear();

		submenu("gallery.menus.cull")[1].callback?.();
		submenu("gallery.menus.cull")[2].callback?.();
		submenu("gallery.menus.colour_label")[2].callback?.();
		submenu("gallery.menus.colour_label")[5].callback?.();

		expect(callbacks.setCullStatus.mock.calls).toEqual([[CullStatus.REJECTED], [CullStatus.UNFLAGGED]]);
		expect(callbacks.setColourLabel.mock.calls).toEqual([["green"], [null]]);
	});

	it("offers none without the right, without Pro or where the view wires none", () => {
		expect(labels(callbacks, false)).not.toContain("gallery.menus.cull");
		expect(labels({}, true)).not.toContain("gallery.menus.colour_label");
		useLycheeStateStore().is_pro_enabled = false;
		expect(labels(callbacks, true)).not.toContain("gallery.menus.cull");
	});
});

describe("photo selection for highlight and cull holders (FR-129-12, S-129-29)", () => {
	it("lets a cull-only user select photos", () => {
		regularAlbum({ can_cull: true, can_download: false, can_edit: false });
		expect(useAlbumActions().canInteractPhoto()).toBe(true);
	});
});

describe("purple colour label (Feature 131, FR-131-17)", () => {
	it("comes last in the colour list", () => {
		expect(COLOUR_LABELS).toEqual(["red", "yellow", "green", "blue", "purple"]);
	});

	it("has a class in every colour record", () => {
		expect(COLOUR_LABEL_BG.purple).toBe("bg-purple-500");
		expect(COLOUR_LABEL_TEXT.purple).toBe("text-purple-500");
		expect(COLOUR_LABEL_FRAME.purple).toBe("after:shadow-purple-500/50");
		expect(COLOUR_LABEL_SHADOW.purple).toBe("shadow-purple-500/70");
	});

	it("has no key, as in Lightroom", () => {
		regularAlbum({ can_cull: true });
		const wrapper = mount(
			defineComponent({
				setup() {
					useColourLabelKeys(() => [photo("p1")]);
					return () => h("div");
				},
			}),
			{ attachTo: document.body },
		);
		colourLabel.mockClear();

		for (const code of ["Digit5", "Digit0", "Numpad5", "Numpad0"]) {
			window.dispatchEvent(new KeyboardEvent("keydown", { code, key: code.slice(-1) }));
		}

		expect(colourLabel).not.toHaveBeenCalled();
		wrapper.unmount();
	});
});
