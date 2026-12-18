/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import FieldHelp from "@/v8/components/forms/basic/FieldHelp.vue";

// Nuxt UI components resolve as `Popover` and `Icon`: show what they are given, with the popover's own prop types.
const popover = {
	props: { mode: String, enableTouch: Boolean },
	template:
		'<span data-part="popover" :data-mode="mode" :data-touch="String(enableTouch)"><slot /><span data-part="card"><slot name="content" /></span></span>',
};
const icon = { props: ["name"], template: '<i data-part="icon" :data-name="name" />' };

function mountHelp() {
	return mount(FieldHelp, {
		props: { text: "Who may comment." },
		global: { stubs: { UPopover: popover, Popover: popover, UIcon: icon, Icon: icon } },
	});
}

describe("v8 FieldHelp", () => {
	it("shows the help in a card on a question mark in a circle", () => {
		const wrapper = mountHelp();

		expect(wrapper.find('[data-part="card"]').text()).toBe("Who may comment.");
		expect(wrapper.find('[data-part="icon"]').attributes("data-name")).toBe("lucide:circle-question-mark");
	});

	// Q-133-16 A: Reka UI's hover card opens on mouse hover and keyboard focus, and with touch on a tap.
	it("opens on hover, keyboard focus and a tap", () => {
		const card = mountHelp().find('[data-part="popover"]');

		expect(card.attributes("data-mode")).toBe("hover");
		expect(card.attributes("data-touch")).toBe("true");
	});

	it("is a button that reads the help to screen readers", () => {
		const button = mountHelp().find("button");

		expect(button.attributes("type")).toBe("button");
		expect(button.text()).toBe("Who may comment.");
	});
});
