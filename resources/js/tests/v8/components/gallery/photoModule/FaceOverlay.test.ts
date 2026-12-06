/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import FaceOverlay from "@/v8/components/gallery/photoModule/FaceOverlay.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";

/**
 * The face overlay's visibility toggle: Shift+F flips it, while plain F stays
 * free for full screen and P is left to the photo view.
 */
vi.mock("@/composables/useGlobalRights", () => ({ useGlobalRights: () => ({ rights: { value: undefined } }) }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("@/services/face-detection-service", () => ({ default: {} }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

let wrapper: VueWrapper | undefined;

function press(key: string, shiftKey = false) {
	window.dispatchEvent(new KeyboardEvent("keydown", { key, shiftKey, bubbles: true }));
}

describe("FaceOverlay shortcuts", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_face_overlay_visible = true;
		wrapper = mount(FaceOverlay, {
			props: { faces: [], hiddenFaceCount: 0 },
			global: { mocks: { $t: (key: string) => key } },
		});
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
	});

	it("toggles the overlay with Shift+F", () => {
		const lycheeStore = useLycheeStateStore();

		press("F", true);
		expect(lycheeStore.is_face_overlay_visible).toBe(false);

		press("F", true);
		expect(lycheeStore.is_face_overlay_visible).toBe(true);
	});

	it("leaves the overlay alone on plain F", () => {
		press("f");

		expect(useLycheeStateStore().is_face_overlay_visible).toBe(true);
	});

	it("leaves the overlay alone on P", () => {
		press("p");

		expect(useLycheeStateStore().is_face_overlay_visible).toBe(true);
	});
});
