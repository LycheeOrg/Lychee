/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { effectScope, toValue, type EffectScope, type MaybeRefOrGetter } from "vue";
import { defineShortcuts, type ShortcutsConfig } from "@nuxt/ui/composables/defineShortcuts";
import { definePanelShortcuts } from "@/v8/composables/usePanelShortcuts";
import { usePhotoStore } from "@/stores/PhotoState";
import { usePhotoVersionsStore } from "@/stores/PhotoVersionsState";

/**
 * Feature 134 (FR-134-19, S-134-35): while two versions are compared, the
 * panel keys pause and Escape ends the comparison, even from the slider.
 */
vi.mock("@nuxt/ui/composables/defineShortcuts", () => ({ defineShortcuts: vi.fn() }));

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

let scope: EffectScope | undefined;

/** The view's own handlers: only which keys are answered matters here. */
function noop() {}

/** The keys the panel answers, as given to Nuxt UI. */
function panelKeys(): ShortcutsConfig {
	scope = effectScope();
	scope.run(() => definePanelShortcuts({ arrowleft: noop, arrowright: noop, " ": noop }));
	const config = vi.mocked(defineShortcuts).mock.calls.at(-1)?.[0] as MaybeRefOrGetter<ShortcutsConfig>;
	return toValue(config);
}

beforeEach(() => {
	setActivePinia(createPinia());
	usePhotoStore().photo = { id: "p1" } as unknown as App.Http.Resources.Models.PhotoResource;
	usePhotoVersionsStore().setVersions("p1", [version(0), version(1)]);
});

afterEach(() => {
	scope?.stop();
	vi.clearAllMocks();
});

describe("definePanelShortcuts while comparing versions", () => {
	it("keeps the view's keys when nothing is compared", () => {
		expect(Object.keys(panelKeys())).toEqual(expect.arrayContaining(["arrowleft", "arrowright", " "]));
	});

	it("answers Escape only, from the slider too, and Escape ends the comparison", () => {
		const store = usePhotoVersionsStore();
		store.openCompare(1);

		const keys = panelKeys();
		expect(Object.keys(keys)).toEqual(["escape"]);

		const escape = keys.escape as { usingInput: boolean; handler: () => void };
		expect(escape.usingInput).toBe(true);
		escape.handler();
		expect(store.compared).toBeUndefined();
	});

	it("ends the comparison and closes the versions drawer with Escape (Q-134-16 A)", () => {
		const store = usePhotoVersionsStore();
		store.openVersions();

		(panelKeys().escape as { handler: () => void }).handler();

		expect(store.compared).toBeUndefined();
		expect(store.is_open).toBe(false);
	});

	it("closes the versions drawer with Escape when nothing is compared, keeping the view's other keys", () => {
		const store = usePhotoVersionsStore();
		store.setVersions("p1", [
			{ ...version(0), compare_variant: null },
			{ ...version(1), compare_variant: null },
		]);
		store.openVersions();

		const keys = panelKeys();
		expect(Object.keys(keys)).toEqual(expect.arrayContaining(["arrowleft", "arrowright", " ", "escape"]));
		(keys.escape as () => void)();

		expect(store.is_open).toBe(false);
	});

	it("leaves Escape to an open version menu of the comparison", () => {
		const store = usePhotoVersionsStore();
		store.openCompare(1);
		store.is_menu_open = true;

		expect(panelKeys()).toEqual({});
	});

	it("keeps the view's keys on another photo than the compared one", () => {
		usePhotoVersionsStore().openCompare(1);
		usePhotoStore().photo = { id: "p2" } as unknown as App.Http.Resources.Models.PhotoResource;

		expect(Object.keys(panelKeys())).toContain("arrowleft");
	});
});
