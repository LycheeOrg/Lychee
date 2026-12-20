/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import SetLogin from "@/v8/components/forms/profile/SetLogin.vue";
import ProfileService from "@/services/profile-service";
import { useLycheeStateStore } from "@/stores/LycheeState";

const user = { id: 5, username: "alice", email: null, display_name: "Alice", is_ldap: false };
vi.mock("@/services/auth-service", () => ({ default: { user: vi.fn(() => Promise.resolve({ data: user })) } }));
vi.mock("@/services/profile-service", () => ({
	default: { update: vi.fn((data: { display_name: string | null }) => Promise.resolve({ data: { ...user, display_name: data.display_name } })) },
}));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const passThrough = { template: "<div><slot /></div>" };
const input = {
	props: ["modelValue", "invalid"],
	emits: ["update:modelValue"],
	template: '<input :value="modelValue" :data-invalid="invalid === true" @input="$emit(\'update:modelValue\', $event.target.value)" />',
};
const button = { emits: ["click"], template: '<button type="button" @click="$emit(\'click\')"><slot /></button>' };

function mountForm() {
	return mount(SetLogin, {
		global: {
			stubs: {
				Fieldset: passThrough,
				UFormField: passThrough,
				FormField: passThrough,
				UFieldGroup: passThrough,
				FieldGroup: passThrough,
				InputText: input,
				InputPassword: input,
				UButton: button,
				Button: button,
				UIcon: true,
				Icon: true,
				ApiToken: true,
			},
			mocks: { $t: (key: string) => key },
		},
	});
}

describe("v8 SetLogin display name", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_basic_auth_enabled = true;
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("shows the current display name and saves the new one", async () => {
		const wrapper = mountForm();
		await flushPromises();

		const field = wrapper.find("#display_name");
		expect((field.element as HTMLInputElement).value).toBe("Alice");

		await field.setValue("Alice Smith");
		await wrapper.find("#oldPassword").setValue("secret");
		await wrapper
			.findAll("button")
			.find((b) => b.text() === "profile.login.change")!
			.trigger("click");
		await flushPromises();

		expect(ProfileService.update).toHaveBeenCalledWith(expect.objectContaining({ display_name: "Alice Smith", old_password: "secret" }));
		// Saved: nothing is left to save, so the emptied current password is not flagged.
		expect(wrapper.find("#oldPassword").attributes("data-invalid")).toBe("false");
	});
});
