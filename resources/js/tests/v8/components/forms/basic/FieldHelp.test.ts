/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import FieldHelp from "@/v8/components/forms/basic/FieldHelp.vue";

// Nuxt UI components resolve as `Tooltip` and `Icon`: show what they are given.
const tooltip = { props: ["text"], template: '<span data-part="tooltip" :data-text="text"><slot /></span>' };
const icon = { props: ["name"], template: '<i data-part="icon" :data-name="name" />' };

function mountHelp() {
	return mount(FieldHelp, {
		props: { text: "Who may comment." },
		global: { stubs: { UTooltip: tooltip, Tooltip: tooltip, UIcon: icon, Icon: icon } },
	});
}

describe("v8 FieldHelp", () => {
	it("shows the help in a tooltip on a question mark in a circle", () => {
		const wrapper = mountHelp();

		expect(wrapper.find('[data-part="tooltip"]').attributes("data-text")).toBe("Who may comment.");
		expect(wrapper.find('[data-part="icon"]').attributes("data-name")).toBe("lucide:circle-question-mark");
	});

	it("opens from the keyboard and reads the help to screen readers", () => {
		const button = mountHelp().find("button");

		expect(button.attributes("type")).toBe("button");
		expect(button.text()).toBe("Who may comment.");
	});
});
