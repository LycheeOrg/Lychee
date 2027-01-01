/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */
import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import ResetField from "@/v8/components/forms/settings/ResetField.vue";

const tooltipStub = { template: "<span><slot /></span>" };

describe("ResetField", () => {
	it("renders a real button named by the reset tooltip that takes keyboard focus and emits click", async () => {
		const wrapper = mount(ResetField, {
			global: { mocks: { $t: (key: string) => key }, stubs: { UTooltip: tooltipStub, Tooltip: tooltipStub } },
			attachTo: document.body,
		});
		const button = wrapper.find("button");

		expect(button.exists()).toBe(true);
		expect(button.attributes("type")).toBe("button");
		expect(button.attributes("aria-label")).toBe("settings.all.reset_tooltip");
		(button.element as HTMLButtonElement).focus();
		expect(document.activeElement).toBe(button.element);
		await button.trigger("click");
		expect(wrapper.emitted("click")).toHaveLength(1);
		wrapper.unmount();
	});
});
