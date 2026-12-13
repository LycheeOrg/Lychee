/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import LightroomCurveChannels from "@/v8/components/drawers/LightroomCurveChannels.vue";

/** Feature 131, UI-131-01 (owner 2026-12-13): All / Red / Green / Blue for the tone curve. */

function mountChannels(modelValue: "all" | "red" | "green" | "blue" = "all") {
	return mount(LightroomCurveChannels, { props: { modelValue }, global: { mocks: { $t: (key: string) => key } } });
}

describe("LightroomCurveChannels", () => {
	it("offers All, Red, Green and Blue, the current one checked", () => {
		const wrapper = mountChannels("green");

		const radios = wrapper.findAll("[role=radio]");
		expect(wrapper.get("[role=radiogroup]").attributes("aria-label")).toBe("gallery.lightroom.groups.tone_curve");
		expect(radios.map((r) => r.attributes("data-channel"))).toEqual(["all", "red", "green", "blue"]);
		expect(radios.map((r) => r.attributes("aria-checked"))).toEqual(["false", "false", "true", "false"]);
	});

	it("selects a channel on click", async () => {
		const wrapper = mountChannels();

		await wrapper.get("[role=radio][data-channel=red]").trigger("click");

		expect(wrapper.emitted("update:modelValue")).toEqual([["red"]]);
	});
});
