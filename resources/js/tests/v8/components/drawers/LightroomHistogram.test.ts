/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import LightroomHistogram from "@/v8/components/drawers/LightroomHistogram.vue";
import { countChannels } from "@/v8/utils/histogram";

/** Feature 131, UI-131-01 (Q-131-13 B): R, G and B overlaid, additively, on a transparent background. */

const histogram = countChannels(new Uint8ClampedArray([10, 128, 250, 255, 40, 128, 200, 255]));

describe("LightroomHistogram", () => {
	it("draws red, green and blue blended additively among themselves, on a transparent background, named for screen readers", () => {
		const wrapper = mount(LightroomHistogram, { props: { histogram }, global: { mocks: { $t: (key: string) => key } } });

		const svg = wrapper.get("svg");
		expect(svg.attributes("role")).toBe("img");
		expect(svg.attributes("aria-label")).toBe("gallery.lightroom.histogram");
		expect(svg.classes().some((c) => c.startsWith("bg-"))).toBe(false);
		expect(wrapper.get("g").classes()).toContain("isolate");
		// The drawer body is a flex column: without this the histogram shrinks to nothing once the panels overflow.
		expect(svg.classes()).toContain("shrink-0");
		const paths = wrapper.findAll("path");
		expect(paths.map((p) => p.attributes("data-channel"))).toEqual(["red", "green", "blue"]);
		expect(paths.every((p) => p.classes().includes("mix-blend-screen"))).toBe(true);
		expect(paths[0].attributes("d")).toMatch(/^M0 100 /);
	});

	it("reports the region under the pointer, and none when it leaves", async () => {
		const wrapper = mount(LightroomHistogram, { props: { histogram }, global: { mocks: { $t: (key: string) => key } } });
		const svg = wrapper.get("svg");
		vi.spyOn(svg.element, "getBoundingClientRect").mockReturnValue({ left: 100, width: 510, top: 0, height: 96 } as DOMRect);

		await svg.trigger("mousemove", { clientX: 100 + 255 });
		await svg.trigger("mousemove", { clientX: 100 + 20 });
		await svg.trigger("mouseleave");

		expect(wrapper.emitted("update:region")).toEqual([["exposure"], ["blacks"], [null]]);
	});

	it("lights the hovered region and shows its caption", () => {
		const wrapper = mount(LightroomHistogram, {
			props: { histogram, region: "shadows", caption: "Shadows +21" },
			global: { mocks: { $t: (key: string) => key } },
		});

		const lit = wrapper.get("[data-part=region]");
		expect(lit.attributes()).toMatchObject({ x: "26", width: "59" });
		expect(wrapper.get("[data-part=caption]").text()).toBe("Shadows +21");
	});

	it("lights nothing and shows no caption when nothing is hovered", () => {
		const wrapper = mount(LightroomHistogram, { props: { histogram }, global: { mocks: { $t: (key: string) => key } } });

		expect(wrapper.find("[data-part=region]").exists()).toBe(false);
		expect(wrapper.find("[data-part=caption]").exists()).toBe(false);
	});
});
