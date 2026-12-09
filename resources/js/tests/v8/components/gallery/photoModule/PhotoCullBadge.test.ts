/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import PhotoCullBadge from "@/v8/components/gallery/photoModule/PhotoCullBadge.vue";
import { usePhotoStore } from "@/stores/PhotoState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { CullStatus } from "@/utils/cullStatus";

/**
 * Feature 129, Q-129-44 B, UI-129-12, S-129-39: while the open photo is picked
 * or rejected, a badge says so in the photo view.
 */
const iconStub = { props: ["name"], template: '<i :data-icon="name" />' };

function badge(cull_status: App.Enum.CullStatus | null): string | undefined {
	usePhotoStore().photo = { id: "p1", cull_status } as unknown as App.Http.Resources.Models.PhotoResource;
	const wrapper = mount(PhotoCullBadge, {
		global: { mocks: { $t: (key: string) => key }, stubs: { UIcon: iconStub, Icon: iconStub } },
	});
	const icon = wrapper.find("[data-icon]");
	return icon.exists() ? icon.attributes("data-icon") : undefined;
}

beforeEach(() => {
	setActivePinia(createPinia());
});

describe("PhotoCullBadge", () => {
	it("shows a check on a picked photo and a cross on a rejected one", () => {
		expect(badge(CullStatus.PICKED)).toBe("lucide:check");
		expect(badge(CullStatus.REJECTED)).toBe("lucide:x");
	});

	it("is the icon in a circle at half opacity, top left (owner 2026-12-09)", () => {
		usePhotoStore().photo = { id: "p1", cull_status: CullStatus.PICKED } as unknown as App.Http.Resources.Models.PhotoResource;
		const wrapper = mount(PhotoCullBadge, {
			global: { mocks: { $t: (key: string) => key }, stubs: { UIcon: iconStub, Icon: iconStub } },
		});
		const classes = wrapper.find('[role="img"]').classes();

		expect(classes).toEqual(expect.arrayContaining(["rounded-full", "opacity-50", "top-4", "ltr:left-4", "bg-green-600"]));
		expect(classes).not.toContain("rounded-t-none");
	});

	it("shows nothing on an unflagged photo or for a viewer without the values", () => {
		expect(badge(CullStatus.UNFLAGGED)).toBeUndefined();
		expect(badge(null)).toBeUndefined();
	});

	it("shows nothing during a slideshow", () => {
		useTogglablesStateStore().is_slideshow_active = true;

		expect(badge(CullStatus.PICKED)).toBeUndefined();
	});
});
