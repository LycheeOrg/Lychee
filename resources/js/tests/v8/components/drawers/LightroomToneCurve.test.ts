/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import LightroomToneCurve from "@/v8/components/drawers/LightroomToneCurve.vue";
import { curveTint, type CurveChannel } from "@/v8/utils/lightroomScales";
import { countChannels, type Histogram } from "@/v8/utils/histogram";

/** Feature 131, UI-131-01 (owner 2026-12-13): every bent curve for All, one channel over its tint. */

const curves = {
	master: [
		{ input: 0, output: 0 },
		{ input: 128, output: 150 },
		{ input: 255, output: 255 },
	],
	green: [
		{ input: 0, output: 10 },
		{ input: 255, output: 245 },
	],
};

function mountCurve(channel: CurveChannel, histogram: Histogram | null = null) {
	return mount(LightroomToneCurve, { props: { curves, channel, histogram }, global: { mocks: { $t: (key: string) => key } } });
}

const histogram = countChannels(new Uint8ClampedArray([10, 128, 250, 255, 40, 128, 200, 255]));

const shown = (wrapper: ReturnType<typeof mountCurve>) => wrapper.findAll("path[data-channel]").map((p) => p.attributes("data-channel"));

describe("LightroomToneCurve", () => {
	it("shows every bent curve for All, on a neutral graph", () => {
		const wrapper = mountCurve("all");

		expect(wrapper.find("[role=radiogroup]").exists()).toBe(false);
		expect(shown(wrapper)).toEqual(["master", "green"]);
		expect(wrapper.get("[data-part=graph]").attributes("style") ?? "").not.toContain("--lr-tint");
	});

	it("shows only the given channel over its tint, a straight line when the edit leaves it", () => {
		const wrapper = mountCurve("red");

		expect(shown(wrapper)).toEqual(["red"]);
		expect(wrapper.get("path[data-channel=red]").attributes("d")).toMatch(/^M0 255/);
		expect(wrapper.get("[data-part=graph]").attributes("style")).toContain(`--lr-tint: ${curveTint("red")}`);
	});

	it("marks the control points of the shown curves, small and only while the graph is hovered", () => {
		const all = mountCurve("all");
		expect(all.findAll("circle[data-channel=master]")).toHaveLength(3);
		expect(all.get("circle[data-channel=master]").attributes("r")).toBe("2.5");
		expect(all.get("[data-part=graph]").classes()).toContain("group");
		expect(all.get("[data-part=points]").classes()).toEqual(expect.arrayContaining(["opacity-0", "group-hover:opacity-100"]));

		const green = mountCurve("green");
		expect(green.findAll("circle[data-channel=green]")).toHaveLength(2);
		expect(green.findAll("circle[data-channel=master]")).toHaveLength(0);
	});

	it("shows the photo's histogram behind the curves: all channels in grey for All, only the red pixels for Red", () => {
		expect(mountCurve("all").find("[data-part=curve-histogram]").exists()).toBe(false);

		const all = mountCurve("all", histogram).get("[data-part=curve-histogram]");
		expect(all.attributes("data-channel")).toBe("all");
		expect(all.attributes("d")).toMatch(/^M0 255 /);

		const red = mountCurve("red", histogram).findAll("[data-part=curve-histogram]");
		expect(red.map((p) => p.attributes("data-channel"))).toEqual(["red"]);
		expect(red[0].classes().some((c) => c.startsWith("fill-red-"))).toBe(true);
	});
});
