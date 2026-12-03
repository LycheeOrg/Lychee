/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import QRCode from "qrcode";
import ShareCard from "@/v8/components/modals/ShareCard.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";

/**
 * One share card for the album and the photo view: title, QR code of the
 * page URL, site owner and license.
 */
vi.mock("qrcode", () => ({ default: { toCanvas: vi.fn() } }));

const modal = { props: ["open"], template: '<div v-if="open"><slot name="body" /><slot name="footer" /></div>' };
const button = { template: "<button><slot /></button>" };

function mountCard(props: { title: string; license?: string }) {
	return mount(ShareCard, {
		props: { open: false, ...props },
		global: {
			mocks: { $t: (key: string, params?: Record<string, string>) => `${key}${params?.name ? `:${params.name}` : ""}` },
			// Nuxt UI components resolve as `Modal` and `Button`, so both names are stubbed.
			stubs: { Modal: modal, UModal: modal, Button: button, UButton: button },
		},
	});
}

describe("ShareCard", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.mocked(QRCode.toCanvas).mockClear();
		window.history.replaceState(null, "", "/gallery/album1");
	});

	it("shows the title, the site owner and the license, and draws the QR code of the page URL", async () => {
		useLycheeStateStore().site_owner = "Jane Doe";
		const wrapper = mountCard({ title: "Summer in Kyoto", license: "CC BY-SA 4.0" });

		await wrapper.setProps({ open: true });
		await flushPromises();

		expect(wrapper.find("h2").text()).toBe("Summer in Kyoto");
		expect(wrapper.text()).toContain("dialogs.photo_share_card.by:Jane Doe");
		expect(wrapper.text()).toContain("CC BY-SA 4.0");
		expect(QRCode.toCanvas).toHaveBeenCalledWith(
			wrapper.find("canvas").element,
			`${window.location.origin}/gallery/album1`,
			{ errorCorrectionLevel: "H" },
			expect.any(Function),
		);
	});

	it("leaves out the owner and the license when there are none", async () => {
		useLycheeStateStore().site_owner = "";
		const wrapper = mountCard({ title: "Summer in Kyoto" });

		await wrapper.setProps({ open: true });
		await flushPromises();

		expect(wrapper.findAll("span")).toHaveLength(0);
	});
});
