/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import AlbumHero from "@/v8/components/gallery/albumModule/AlbumHero.vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { useLycheeStateStore } from "@/stores/LycheeState";

/**
 * The album hero row opens the album share card from a QR button, under
 * the share gate.
 */
vi.mock("@/composables/useGlobalRights", async () => {
	const { ref } = await import("vue");
	return { useGlobalRights: () => ({ rights: ref(undefined) }) };
});

const passthrough = { template: "<div><slot /></div>" };
const tooltip = { props: ["text"], template: '<div :data-tooltip="text"><slot /></div>' };
const icon = { props: ["name"], template: '<i :data-icon="name" />' };
const shareCard = {
	props: ["open", "title", "license"],
	template: '<div data-share-card :data-open="String(open)" :data-title="title" :data-license="license" />',
};

function setup(canShare: boolean) {
	useLycheeStateStore().is_face_recognition_enabled = false;
	useAlbumStore().modelAlbum = {
		id: "a1",
		title: "Summer in Kyoto",
		rights: { can_share: canShare, can_download: false, can_edit: false },
		policy: { is_public: false, is_password_required: false, is_link_required: false },
		statistics: null,
		preFormattedData: { url: null, license: "CC BY-SA 4.0", description: null, is_map_header: false },
	} as unknown as App.Http.Resources.Models.HeadAlbumResource;
}

function mountHero() {
	return mount(AlbumHero, {
		global: {
			mocks: { $t: (key: string) => key },
			// Nuxt UI components resolve without their `U` prefix, so both names are stubbed.
			stubs: {
				Card: passthrough,
				UCard: passthrough,
				Tooltip: tooltip,
				UTooltip: tooltip,
				Icon: icon,
				UIcon: icon,
				Button: true,
				UButton: true,
				RouterLink: true,
				AlbumStatistics: true,
				AlbumPeopleFilter: true,
				AlbumHeaderPanel: true,
				ShareCard: shareCard,
			},
		},
	});
}

function action(wrapper: ReturnType<typeof mountHero>, iconName: string) {
	return wrapper.findAll("a").find((a) => a.find(`[data-icon="${iconName}"]`).exists());
}

describe("AlbumHero QR button", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("opens the album share card from the QR button next to the share button", async () => {
		setup(true);
		const wrapper = mountHero();

		const links = wrapper.findAll("a");
		const share = action(wrapper, "lucide:share-2");
		const qr = action(wrapper, "lucide:qr-code");
		expect(share).toBeDefined();
		expect(qr).toBeDefined();
		expect(links.findIndex((a) => a.element === qr!.element)).toBe(links.findIndex((a) => a.element === share!.element) + 1);
		expect(wrapper.find('[data-tooltip="gallery.album.hero.share_card"]').exists()).toBe(true);

		const card = wrapper.find("[data-share-card]");
		expect(card.attributes("data-open")).toBe("false");
		expect(card.attributes("data-title")).toBe("Summer in Kyoto");
		expect(card.attributes("data-license")).toBe("CC BY-SA 4.0");

		await qr!.trigger("click");

		expect(wrapper.find("[data-share-card]").attributes("data-open")).toBe("true");
	});

	it("hides the QR button with the share button when the album cannot be shared", () => {
		setup(false);
		const wrapper = mountHero();

		expect(action(wrapper, "lucide:share-2")).toBeUndefined();
		expect(action(wrapper, "lucide:qr-code")).toBeUndefined();
	});
});
