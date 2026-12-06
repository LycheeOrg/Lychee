/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import { ref } from "vue";
import LoginForm from "@/v8/components/forms/auth/LoginForm.vue";

// Feature 130, FR-130-03, S-130-21: the mail button of the v8 login form.
const mocks = vi.hoisted(() => ({
	requestMagicLink: vi.fn(),
	enabled: { value: true },
	route: { name: "album" as string, params: { albumId: "abcdefghijklmnopqrstuvwx" } as Record<string, unknown> },
}));
vi.mock("@/services/auth-service", () => ({ default: { login: vi.fn(), requestMagicLink: mocks.requestMagicLink } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("vue-router", () => ({ useRoute: () => mocks.route }));
vi.mock("@/composables/useClearViewerState", () => ({ useClearViewerState: () => ({ clearViewerState: vi.fn() }) }));
vi.mock("@/stores/UserState", () => ({ useUserStore: () => ({ getOauthData: async () => [] }) }));
vi.mock("@/stores/LycheeState", () => ({
	useLycheeStateStore: () => ({
		is_basic_auth_enabled: ref(true),
		is_webauthn_enabled: ref(false),
		is_email_login_enabled: ref(true),
		is_magic_link_enabled: ref(mocks.enabled.value),
		magic_link_lifetime: ref(5),
		is_init: true,
		refresh: vi.fn(),
	}),
}));
vi.mock("@/stores/ModalsState", () => ({ useTogglablesStateStore: () => ({ is_login_open: ref(true), is_webauthn_open: ref(false) }) }));

const wrappers: ReturnType<typeof mount>[] = [];
beforeEach(() => {
	vi.clearAllMocks();
	mocks.enabled.value = true;
	mocks.route = { name: "album", params: { albumId: "abcdefghijklmnopqrstuvwx" } };
});
afterEach(() => {
	wrappers.splice(0).forEach((wrapper) => wrapper.unmount());
});

const button = { template: '<button type="button"><slot /></button>' };
const passThrough = { template: "<div><slot /></div>" };
const alert = { props: ["description"], template: '<div role="alert">{{ description }}<slot /></div>' };
const input = {
	props: ["modelValue"],
	emits: ["update:modelValue"],
	template: '<div><input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" /><slot name="trailing" /></div>',
};

async function setup() {
	const wrapper = mount(LoginForm, {
		global: {
			mocks: { $t: (key: string, params?: Record<string, string>) => (params ? `${key}:${JSON.stringify(params)}` : key) },
			// Nuxt UI components resolve without their `U` prefix, so both names are stubbed.
			stubs: {
				Button: button,
				UButton: button,
				Alert: alert,
				UAlert: alert,
				Input: input,
				UInput: input,
				InputPassword: true,
				Checkbox: true,
				UCheckbox: true,
				FormField: passThrough,
				UFormField: passThrough,
				Tooltip: passThrough,
				UTooltip: passThrough,
				Icon: true,
				UIcon: true,
			},
		},
	});
	wrappers.push(wrapper);
	await flushPromises();
	return wrapper;
}

async function typeIdentifier(wrapper: Awaited<ReturnType<typeof setup>>, value: string) {
	await wrapper.get("input").setValue(value);
}

describe("v8 login form magic link button", () => {
	it("is hidden without an @ in the field", async () => {
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice");
		expect(wrapper.find('[data-testid="magic-link-button"]').exists()).toBe(false);
	});

	it("is hidden while the feature is inactive", async () => {
		mocks.enabled.value = false;
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice@example.com");
		expect(wrapper.find('[data-testid="magic-link-button"]').exists()).toBe(false);
	});

	it("sends the address and the album, then confirms with the lifetime", async () => {
		mocks.requestMagicLink.mockResolvedValue(undefined);
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice@example.com");
		await wrapper.get('[data-testid="magic-link-button"]').trigger("click");
		await flushPromises();

		expect(mocks.requestMagicLink).toHaveBeenCalledWith("alice@example.com", "abcdefghijklmnopqrstuvwx");
		expect(wrapper.text()).toContain('dialogs.login.magic_link_sent:{"minutes":"5"}');
	});

	it("sends no album outside an album page", async () => {
		mocks.requestMagicLink.mockResolvedValue(undefined);
		mocks.route = { name: "gallery", params: {} };
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice@example.com");
		await wrapper.get('[data-testid="magic-link-button"]').trigger("click");
		await flushPromises();

		expect(mocks.requestMagicLink).toHaveBeenCalledWith("alice@example.com", null);
	});

	it("reports a bad address (422)", async () => {
		mocks.requestMagicLink.mockRejectedValue({ response: { status: 422 } });
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice@");
		await wrapper.get('[data-testid="magic-link-button"]').trigger("click");
		await flushPromises();

		expect(wrapper.text()).toContain("dialogs.login.magic_link_invalid_email");
		expect(wrapper.text()).not.toContain("dialogs.login.magic_link_sent");
	});

	it("reports throttling (429)", async () => {
		mocks.requestMagicLink.mockRejectedValue({ response: { status: 429 } });
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice@example.com");
		await wrapper.get('[data-testid="magic-link-button"]').trigger("click");
		await flushPromises();

		expect(wrapper.text()).toContain("dialogs.gallery_unlock.too_many_attempts");
	});

	it("ignores a reply for an address the field no longer holds", async () => {
		let finish!: () => void;
		mocks.requestMagicLink.mockReturnValue(
			new Promise<void>((resolve) => {
				finish = resolve;
			}),
		);
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice@example.com");
		await wrapper.get('[data-testid="magic-link-button"]').trigger("click");
		await typeIdentifier(wrapper, "bob@example.com");
		finish();
		await flushPromises();

		expect(wrapper.text()).not.toContain("dialogs.login.magic_link_sent");
	});

	it("ignores an error for an address the field no longer holds", async () => {
		let fail!: (reason: unknown) => void;
		mocks.requestMagicLink.mockReturnValue(
			new Promise<void>((_resolve, reject) => {
				fail = reject;
			}),
		);
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice@");
		await wrapper.get('[data-testid="magic-link-button"]').trigger("click");
		await typeIdentifier(wrapper, "alice@example.com");
		fail({ response: { status: 422 } });
		await flushPromises();

		expect(wrapper.text()).not.toContain("dialogs.login.magic_link_invalid_email");
	});

	it("reports a request that got no response", async () => {
		mocks.requestMagicLink.mockRejectedValue(new Error("Network Error"));
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice@example.com");
		await wrapper.get('[data-testid="magic-link-button"]').trigger("click");
		await flushPromises();

		expect(wrapper.text()).toContain("dialogs.login.magic_link_failed");
	});

	it("clears the confirmation when the address changes", async () => {
		mocks.requestMagicLink.mockResolvedValue(undefined);
		const wrapper = await setup();
		await typeIdentifier(wrapper, "alice@example.com");
		await wrapper.get('[data-testid="magic-link-button"]').trigger("click");
		await flushPromises();
		await typeIdentifier(wrapper, "bob@example.com");

		expect(wrapper.text()).not.toContain("dialogs.login.magic_link_sent");
	});
});
