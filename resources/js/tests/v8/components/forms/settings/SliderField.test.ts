/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import SliderField from "@/v8/components/forms/settings/SliderField.vue";
import ZipSliderField from "@/v8/components/forms/settings/ZipSliderField.vue";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const buttonStub = {
	props: ["color", "variant", "icon"],
	emits: ["click"],
	template:
		'<button type="button" :data-color="color" @click="$emit(\'click\', $event)"><i v-if="icon" aria-hidden="true" :data-icon="icon" /><slot /></button>',
};
const fieldGroupStub = { template: '<div data-part="buttons"><slot /></div>' };
const selectMenuStub = {
	props: ["modelValue", "items"],
	emits: ["update:modelValue"],
	template:
		'<select @change="$emit(\'update:modelValue\', $event.target.value)"><option v-for="item in items" :key="item" :value="item" :selected="item === modelValue">{{ item }}</option></select>',
};
const tooltipStub = { template: "<span><slot /></span>" };
const iconStub = { props: ["name"], template: '<i aria-hidden="true" :data-icon="name" />' };

const stubs = {
	UButton: buttonStub,
	Button: buttonStub,
	UFieldGroup: fieldGroupStub,
	FieldGroup: fieldGroupStub,
	USelectMenu: selectMenuStub,
	SelectMenu: selectMenuStub,
	UTooltip: tooltipStub,
	Tooltip: tooltipStub,
	UIcon: iconStub,
	Icon: iconStub,
};

function sliderConfig(key: string, type: string, value: string): App.Http.Resources.Models.ConfigResource {
	return {
		key,
		type,
		value,
		is_set: false,
		documentation: `Label of ${key}`,
		details: `Help of ${key}`,
		is_expert: false,
		require_se: false,
		order: null,
		required_keys: [],
		is_site_image: false,
		preview_url: null,
	};
}

const fields = [
	{ name: "SliderField", component: SliderField, config: sliderConfig("photo_layout_gap", "small|medium|large", "small"), other: "large" },
	{ name: "ZipSliderField", component: ZipSliderField, config: sliderConfig("zip_deflate_level", "-1|0|1|2|3|4|5|6|7|8|9", "6"), other: "9" },
];

let wrapper: VueWrapper | undefined;

beforeEach(() => {
	setActivePinia(createPinia());
});

afterEach(() => {
	wrapper?.unmount();
	wrapper = undefined;
});

/** Feature 139, FR-139-11, S-139-18. */
describe.each(fields)("$name below sm", ({ component, config, other }) => {
	function mountField() {
		wrapper = mount(component, { props: { config }, global: { mocks: { $t: (key: string) => key }, stubs } });
		return wrapper;
	}

	const select = () => wrapper!.find("select").element as HTMLSelectElement;
	const pressed = () => wrapper!.find("button[data-color='primary']").text();

	it("shows the label at every width", () => {
		mountField();
		const label = wrapper!.find("label");

		expect(label.text()).toBe(`Label of ${config.key}`);
		expect(label.element.closest(".hidden")).toBeNull();
	});

	it("shows the button group from sm up only", () => {
		mountField();
		const buttons = wrapper!.find("[data-part='buttons']");

		expect(buttons.classes()).toEqual(expect.arrayContaining(["hidden", "sm:flex"]));
		expect(buttons.findAll("button").map((b) => b.text())).toEqual(config.type.split("|"));
	});

	it("shows a select with the same options and value below sm, labelled by the setting's label", () => {
		mountField();

		expect(wrapper!.find("select").classes()).toContain("sm:hidden");
		expect([...select().options].map((o) => o.value)).toEqual(config.type.split("|"));
		expect(select().value).toBe(config.value);
		expect(select().id).toBe(config.key);
		expect(wrapper!.find("label").attributes("for")).toBe(config.key);
	});

	it("emits the choice of the select like a button click", async () => {
		mountField();
		await wrapper!.find("select").setValue(other);
		await wrapper!.find("button[data-color='neutral']").trigger("click");

		expect(wrapper!.emitted("filled")![0]).toEqual([config.key, other]);
		expect(wrapper!.emitted("filled")).toHaveLength(2);
	});

	it("follows the select in the buttons, and reset sets both back", async () => {
		mountField();
		await wrapper!.find("select").setValue(other);

		expect(pressed()).toBe(other);
		await wrapper!.find("[data-icon='lucide:circle-alert']").trigger("click");

		expect(select().value).toBe(config.value);
		expect(pressed()).toBe(config.value);
		expect(wrapper!.emitted("reset")).toEqual([[config.key]]);
	});
});

describe("SliderField help text", () => {
	it("stays hidden below sm, as in NumberField and ColorField", () => {
		wrapper = mount(SliderField, { props: { config: fields[0].config }, global: { mocks: { $t: (key: string) => key }, stubs } });

		expect(wrapper.find(".text-muted").classes()).toEqual(expect.arrayContaining(["hidden", "sm:block"]));
	});
});
