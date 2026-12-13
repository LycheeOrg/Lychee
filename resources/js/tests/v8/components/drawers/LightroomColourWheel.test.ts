/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import LightroomColourWheel from "@/v8/components/drawers/LightroomColourWheel.vue";

/** Feature 131, UI-131-01 (owner 2026-12-13): a colour grading wheel, the dot at hue and saturation. */

const wheel = {
	key: "shadow" as const,
	label: "Shadows",
	dot: { x: 51.12, y: 53.41 },
	direction: { x: 61.25, y: 98.72 },
	value: "283° · 7",
	luminance: { value: "+3", gauge: { position: 0.515, origin: 0.5, track: null } },
	aria: "Shadows: Hue 283°, Saturation 7, Luminance +3",
};

describe("LightroomColourWheel", () => {
	it("places the dot on the hue disk and names the wheel for screen readers", () => {
		const wrapper = mount(LightroomColourWheel, { props: { wheel } });

		const disk = wrapper.get("[role=img]");
		expect(disk.attributes("aria-label")).toBe(wheel.aria);
		const dot = wrapper.get("[data-part=dot]").attributes("style");
		expect(dot).toContain("left: 51.12%");
		expect(dot).toContain("top: 53.41%");
	});

	it("draws a dashed line from the centre toward the hue", () => {
		const line = mount(LightroomColourWheel, { props: { wheel } }).get("[data-part=direction]");

		expect(line.attributes()).toMatchObject({ x1: "50", y1: "50", x2: "61.25", y2: "98.72" });
		expect(line.attributes("stroke-dasharray")).toBeDefined();
	});

	it("draws no line on a wheel left at 0° and 0", () => {
		const wrapper = mount(LightroomColourWheel, { props: { wheel: { ...wheel, direction: null } } });

		expect(wrapper.find("[data-part=direction]").exists()).toBe(false);
	});

	it("shows the label, hue and saturation, and the luminance", () => {
		const wrapper = mount(LightroomColourWheel, { props: { wheel } });

		expect(wrapper.text()).toContain("Shadows");
		expect(wrapper.text()).toContain("283° · 7");
		expect(wrapper.text()).toContain("+3");
		expect(wrapper.findComponent({ name: "LightroomGauge" }).props("gauge")).toEqual(wheel.luminance.gauge);
	});
});
