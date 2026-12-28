/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// Shared by the tests of the v8 Settings page and its components: a config factory and Nuxt UI stubs
// (under both names, `UX` and `X`) that render native controls, so a disabled fieldset disables them
// as it does the controls Nuxt UI renders.

type Config = App.Http.Resources.Models.ConfigResource;

export function config(key: string, type: string, value: string, extra: Partial<Config> = {}): Config {
	return {
		key,
		type,
		value,
		is_set: false,
		documentation: `Label of ${key}`,
		details: "",
		is_expert: false,
		require_se: false,
		order: null,
		required_keys: [],
		is_site_image: false,
		preview_url: null,
		...extra,
	};
}

export function category(cat: string, configs: Config[], priority = 1): App.Http.Resources.Models.ConfigCategoryResource {
	return { cat, name: `Category ${cat}`, description: "", configs, priority };
}

const switchStub = {
	props: ["modelValue"],
	emits: ["update:modelValue"],
	template: '<button type="button" role="switch" :aria-checked="String(modelValue)" @click="$emit(\'update:modelValue\', !modelValue)" />',
};
const inputStub = {
	inheritAttrs: false,
	props: ["modelValue"],
	emits: ["update:modelValue"],
	template:
		'<span><slot name="leading" /><input v-bind="$attrs" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" /><slot name="trailing" /></span>',
};
const inputNumberStub = { props: ["modelValue"], template: '<input type="number" :value="modelValue" />' };
// Shows the selected value: a string, or the `value` of a selected option object.
const selectMenuStub = {
	props: ["modelValue", "items"],
	template: '<button type="button" role="combobox" :data-value="modelValue?.value ?? modelValue" />',
};
const buttonStub = {
	props: ["color", "variant", "disabled", "loading", "icon"],
	emits: ["click"],
	template:
		'<button type="button" :data-color="color" :data-loading="loading ? \'true\' : undefined" :disabled="disabled" @click="$emit(\'click\', $event)"><i v-if="icon" aria-hidden="true" :data-icon="icon" /><slot /></button>',
};
const inputPasswordStub = {
	inheritAttrs: false,
	props: ["modelValue"],
	emits: ["update:modelValue"],
	template: '<input type="password" v-bind="$attrs" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
};
const slotStub = { template: "<span><slot /></span>" };
// Iconify hides its icons from assistive technology.
const iconStub = { props: ["name"], template: '<i aria-hidden="true" :data-icon="name" />' };
// Renders the trigger in its default slot; a test picks a file by emitting `update:modelValue` (Feature 146).
const fileUploadStub = {
	name: "FileUpload",
	props: ["modelValue", "accept"],
	template: '<div :data-accept="accept"><slot :open="() => {}" /></div>',
};
const emptyStub = { props: ["icon", "title"], template: '<div data-empty :data-icon="icon">{{ title }}</div>' };

export const stubs = {
	USwitch: switchStub,
	Switch: switchStub,
	UInput: inputStub,
	Input: inputStub,
	UIcon: iconStub,
	Icon: iconStub,
	UTooltip: slotStub,
	Tooltip: slotStub,
	UAlert: true,
	Alert: true,
	UInputNumber: inputNumberStub,
	InputNumber: inputNumberStub,
	USelectMenu: selectMenuStub,
	SelectMenu: selectMenuStub,
	UButton: buttonStub,
	Button: buttonStub,
	UFieldGroup: slotStub,
	FieldGroup: slotStub,
	UBadge: slotStub,
	Badge: slotStub,
	UChip: true,
	Chip: true,
	UEmpty: emptyStub,
	Empty: emptyStub,
	InputPassword: inputPasswordStub,
	UFileUpload: fileUploadStub,
	FileUpload: fileUploadStub,
	SETag: true,
};
