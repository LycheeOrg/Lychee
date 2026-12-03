/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import ShareDialog from "@/v8/components/modals/ShareDialog.vue";
import MiniIcon from "@/v8/components/icons/MiniIcon.vue";

/**
 * One share modal for the album and the photo view, without the QR code,
 * sharing the page URL and the title of the moment it is opened.
 */
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const modal = { props: ["open"], template: '<div v-if="open"><slot name="body" /><slot name="footer" /></div>' };
const button = { template: "<button><slot /></button>" };

function mountDialog(title: string) {
	return mount(ShareDialog, {
		props: { open: false, title },
		global: {
			// Nuxt UI components resolve as `Modal` and `Button`, so both names are stubbed.
			stubs: { Modal: modal, UModal: modal, Button: button, UButton: button },
		},
	});
}

function icon(wrapper: ReturnType<typeof mountDialog>, name: string) {
	const found = wrapper.findAllComponents(MiniIcon).find((c) => c.props("icon") === name);
	if (found === undefined) {
		throw new Error(`No ${name} icon`);
	}
	return found;
}

describe("ShareDialog", () => {
	let windowOpen: ReturnType<typeof vi.spyOn>;

	beforeEach(() => {
		window.history.replaceState(null, "", "/gallery/album1");
		windowOpen = vi.spyOn(window, "open").mockImplementation(() => null);
	});

	afterEach(() => {
		windowOpen.mockRestore();
	});

	it("offers social, mail and copy link, but no QR code", async () => {
		const wrapper = mountDialog("Kyoto");
		await wrapper.setProps({ open: true });

		const icons = wrapper.findAllComponents(MiniIcon).map((c) => c.props("icon"));
		expect(icons).toEqual(["twitter", "facebook", "envelope-closed", "link-intact"]);
		expect(wrapper.find("canvas").exists()).toBe(false);
	});

	it("shares the URL and title of the moment it is opened", async () => {
		const wrapper = mountDialog("Photo 1");
		window.history.replaceState(null, "", "/gallery/album1/photo2");
		await wrapper.setProps({ open: true, title: "Photo 2" });

		await icon(wrapper, "envelope-closed").trigger("click");

		const url = encodeURIComponent(`${window.location.origin}/gallery/album1/photo2`);
		expect(windowOpen).toHaveBeenCalledWith(`mailto:?subject=Photo%202&body=${url}`);
	});

	it("passes the title to Facebook as its own parameter", async () => {
		const wrapper = mountDialog("Kyoto");
		await wrapper.setProps({ open: true });

		await icon(wrapper, "facebook").trigger("click");

		const url = encodeURIComponent(`${window.location.origin}/gallery/album1`);
		expect(windowOpen).toHaveBeenCalledWith(`https://www.facebook.com/sharer.php?u=${url}&t=Kyoto`);
	});
});
