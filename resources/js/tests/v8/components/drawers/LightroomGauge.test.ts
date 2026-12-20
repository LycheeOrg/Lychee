/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import LightroomGauge from "@/v8/components/drawers/LightroomGauge.vue";

/** Feature 132, UI-132-01 (owner 2026-12-13): a read-only line marking the value. */

describe("LightroomGauge", () => {
	it("fills a plain line in primary from the origin to the value, a notch at the origin, a triangle under the value", () => {
		const wrapper = mount(LightroomGauge, { props: { gauge: { position: 0.75, origin: 0.5, track: null } } });

		expect(wrapper.attributes("aria-hidden")).toBe("true");
		expect(wrapper.attributes("dir")).toBe("ltr");
		expect(wrapper.find("[data-part=tick]").exists()).toBe(false);
		expect(wrapper.get("[data-part=notch]").attributes("style")).toContain("left: 50%");
		const fill = wrapper.get("[data-part=fill]");
		expect(fill.attributes("style")).toContain("left: 50%");
		expect(fill.attributes("style")).toContain("width: 25%");
		expect(fill.classes()).toContain("bg-primary");
		expect(wrapper.get("[data-part=pointer]").attributes("style")).toContain("left: 75%");
	});

	it("fills from the origin down to a tick below it", () => {
		const wrapper = mount(LightroomGauge, { props: { gauge: { position: 0.465, origin: 0.5, track: null } } });

		const fill = wrapper.get("[data-part=fill]").attributes("style");
		expect(fill).toContain("left: 46.5%");
		expect(fill).toContain("width: 3.5%");
	});

	it("draws a coloured track instead of the fill, and no notch for a slider starting at its origin", () => {
		const wrapper = mount(LightroomGauge, { props: { gauge: { position: 0.3, origin: 0, track: "linear-gradient(to right, blue, yellow)" } } });

		expect(wrapper.get("[data-part=track]").attributes("style")).toContain("--lr-track: linear-gradient(to right, blue, yellow)");
		expect(wrapper.find("[data-part=fill]").exists()).toBe(false);
		expect(wrapper.find("[data-part=notch]").exists()).toBe(false);
	});

	it("marks the value on a coloured track with the same small triangle", () => {
		const wrapper = mount(LightroomGauge, { props: { gauge: { position: 0.3, origin: 0, track: "linear-gradient(to right, blue, yellow)" } } });

		expect(wrapper.get("[data-part=pointer]").attributes("style")).toContain("left: 30%");
	});
});
