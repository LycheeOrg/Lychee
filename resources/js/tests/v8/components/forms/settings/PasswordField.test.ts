/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import PasswordField from "@/v8/components/forms/settings/PasswordField.vue";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const inputPasswordStub = {
	inheritAttrs: false,
	props: ["modelValue"],
	emits: ["update:modelValue"],
	template: '<input type="password" v-bind="$attrs" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
};
const buttonStub = {
	props: ["disabled", "icon"],
	emits: ["click"],
	template:
		'<button type="button" :disabled="disabled" @click="$emit(\'click\', $event)"><i v-if="icon" aria-hidden="true" :data-icon="icon" /><slot /></button>',
};
const badgeStub = { template: '<span data-part="badge"><slot /></span>' };
const tooltipStub = { template: "<span><slot /></span>" };
const iconStub = { props: ["name"], template: '<i aria-hidden="true" :data-icon="name" />' };

const stubs = {
	InputPassword: inputPasswordStub,
	UButton: buttonStub,
	Button: buttonStub,
	UBadge: badgeStub,
	Badge: badgeStub,
	UTooltip: tooltipStub,
	Tooltip: tooltipStub,
	UIcon: iconStub,
	Icon: iconStub,
};

function passwordConfig(extra: Partial<App.Http.Resources.Models.ConfigResource> = {}): App.Http.Resources.Models.ConfigResource {
	return {
		key: "gallery_password",
		type: "password",
		value: "",
		is_set: true,
		documentation: "Password required to open the gallery",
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

let wrapper: VueWrapper | undefined;

function mountField(config = passwordConfig()) {
	wrapper = mount(PasswordField, { props: { config }, global: { mocks: { $t: (key: string) => key }, stubs }, attachTo: document.body });
	return wrapper;
}

function input(): HTMLInputElement {
	return wrapper!.find("input").element as HTMLInputElement;
}

async function type(text: string) {
	await wrapper!.find("input").setValue(text);
}

/** The reset action: a button named by the reset tooltip text. */
function resetButton(): HTMLButtonElement | undefined {
	return [...wrapper!.element.querySelectorAll("button")].find(
		(b) => (b.getAttribute("aria-label") ?? b.textContent?.trim()) === "settings.all.reset_tooltip",
	);
}

const badge = () => wrapper!.find("[data-part='badge']").text();
const clear = () => wrapper!.findAll("button").find((b) => b.text() === "settings.password_field.clear")!;

/** Feature 139, FR-139-12, S-139-20, S-139-22. */
describe("PasswordField", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		// A stopped clock: the reset click comes in the same millisecond as the reset action appears, as it can in CI.
		vi.spyOn(Date, "now").mockReturnValue(1_000_000);
	});

	afterEach(() => {
		wrapper?.unmount();
		wrapper = undefined;
		vi.restoreAllMocks();
	});

	it("shows no reset action without a change", () => {
		mountField();

		expect(resetButton()).toBeUndefined();
		expect(badge()).toBe("settings.password_field.set");
	});

	it("shows the reset action after a new password is typed", async () => {
		mountField();
		await type("secret");

		expect(resetButton()).toBeDefined();
		expect(wrapper!.emitted("filled")).toEqual([["gallery_password", "secret"]]);
	});

	it("shows the reset action after Clear", async () => {
		mountField();
		await clear().trigger("click");

		expect(resetButton()).toBeDefined();
		expect(badge()).toBe("settings.password_field.not_set");
		expect(clear().attributes("disabled")).toBeDefined();
	});

	it("reset after Clear restores the badge from is_set, enables Clear again and emits reset", async () => {
		mountField();
		await clear().trigger("click");
		resetButton()!.click();
		await wrapper!.vm.$nextTick();

		expect(badge()).toBe("settings.password_field.set");
		expect(clear().attributes("disabled")).toBeUndefined();
		expect(resetButton()).toBeUndefined();
		expect(wrapper!.emitted("reset")).toEqual([["gallery_password"]]);
	});

	it("reset after typing empties the input and emits reset", async () => {
		mountField(passwordConfig({ is_set: false }));
		await type("secret");
		resetButton()!.click();
		await wrapper!.vm.$nextTick();

		expect(input().value).toBe("");
		expect(badge()).toBe("settings.password_field.not_set");
		expect(resetButton()).toBeUndefined();
		expect(wrapper!.emitted("reset")).toEqual([["gallery_password"]]);
	});

	it("never puts a value of the config into the field", async () => {
		mountField(passwordConfig({ value: "stored" }));
		expect(input().value).toBe("");

		await type("secret");
		resetButton()!.click();
		await wrapper!.vm.$nextTick();

		expect(input().value).toBe("");
		expect(wrapper!.html()).not.toContain("stored");
	});

	it("cancels a typed password when it is erased: reset, never an empty filled", async () => {
		mountField();
		await type("secret");
		await type("");

		expect(wrapper!.emitted("filled")).toEqual([["gallery_password", "secret"]]);
		expect(wrapper!.emitted("reset")).toEqual([["gallery_password"]]);
		expect(resetButton()).toBeUndefined();
	});

	it("renders the reset action as a button that takes keyboard focus", async () => {
		mountField();
		await type("secret");
		const button = resetButton()!;

		expect(button.getAttribute("type")).toBe("button");
		button.focus();
		expect(document.activeElement).toBe(button);
	});

	it("puts label and controls on their own full-width lines below sm, side by side from sm up", () => {
		mountField();
		const label = wrapper!.find("label");
		const controls = wrapper!.find("[data-part='badge']").element.parentElement!;

		expect(label.classes()).toEqual(expect.arrayContaining(["w-full", "sm:w-1/2"]));
		expect(label.classes()).not.toContain("w-1/2");
		expect(controls.classList).toContain("w-full");
		expect(controls.classList).toContain("sm:w-1/2");
		expect(controls.classList).not.toContain("w-1/2");
	});
});
