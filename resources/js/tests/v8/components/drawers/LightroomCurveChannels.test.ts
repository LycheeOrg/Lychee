/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import LightroomCurveChannels from "@/v8/components/drawers/LightroomCurveChannels.vue";

/** Feature 131, UI-131-01 (owner 2026-12-13): All / Red / Green / Blue for the tone curve. */

function mountChannels(modelValue: "all" | "red" | "green" | "blue" = "all") {
	return mount(LightroomCurveChannels, { props: { modelValue }, attachTo: document.body, global: { mocks: { $t: (key: string) => key } } });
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

	it("is one tab stop: only the checked channel is focusable with Tab", () => {
		const wrapper = mountChannels("red");

		expect(wrapper.findAll("[role=radio]").map((r) => r.attributes("tabindex"))).toEqual(["-1", "0", "-1", "-1"]);
		wrapper.unmount();
	});

	it("moves the selection and the focus with the arrow keys, wrapping round", async () => {
		const wrapper = mountChannels("all");

		await wrapper.get("[data-channel=all]").trigger("keydown", { key: "ArrowRight" });
		await wrapper.get("[data-channel=all]").trigger("keydown", { key: "ArrowLeft" });
		await wrapper.get("[data-channel=all]").trigger("keydown", { key: "ArrowDown" });

		expect(wrapper.emitted("update:modelValue")).toEqual([["red"], ["blue"], ["red"]]);
		await wrapper.setProps({ modelValue: "red" });
		expect(document.activeElement?.getAttribute("data-channel")).toBe("red");
		wrapper.unmount();
	});

	it("keeps the arrow keys from the gallery, which would change photo", async () => {
		const wrapper = mountChannels("all");
		const gallery = vi.fn();
		window.addEventListener("keydown", gallery);

		await wrapper.get("[data-channel=all]").trigger("keydown", { key: "ArrowRight" });
		await wrapper.get("[data-channel=all]").trigger("keydown", { key: "d" });

		expect(gallery).toHaveBeenCalledTimes(1);
		expect((gallery.mock.calls[0][0] as KeyboardEvent).key).toBe("d");
		window.removeEventListener("keydown", gallery);
		wrapper.unmount();
	});

	describe("right to left", () => {
		afterEach(() => {
			document.documentElement.dir = "";
		});

		it("mirrors left and right", async () => {
			document.documentElement.dir = "rtl";
			const wrapper = mountChannels("all");

			await wrapper.get("[data-channel=all]").trigger("keydown", { key: "ArrowLeft" });

			expect(wrapper.emitted("update:modelValue")).toEqual([["red"]]);
			wrapper.unmount();
		});
	});
});
