/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */
import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import { ref } from "vue";
import LoginForm from "@/v8/components/forms/auth/LoginForm.vue";

vi.mock("@/services/auth-service", () => ({ default: { login: vi.fn(), requestMagicLink: vi.fn() } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("vue-router", () => ({ useRoute: () => ({ name: "gallery", params: {} }) }));
vi.mock("@/composables/useClearViewerState", () => ({ useClearViewerState: () => ({ clearViewerState: vi.fn() }) }));
// The shared store still hands out the v7 Font Awesome classes.
vi.mock("@/stores/UserState", () => ({
	useUserStore: () => ({
		getOauthData: async () => [
			{ provider: "github", url: "/auth/github/authenticate", icon: "fa-brands fa-github" },
			{ provider: "kanidm", url: "/auth/kanidm/authenticate", icon: "fa-solid fa-key" },
		],
	}),
}));
vi.mock("@/stores/LycheeState", () => ({
	useLycheeStateStore: () => ({
		is_basic_auth_enabled: ref(true),
		is_webauthn_enabled: ref(false),
		is_email_login_enabled: ref(false),
		is_magic_link_enabled: ref(false),
		magic_link_lifetime: ref(5),
		is_init: true,
		refresh: vi.fn(),
	}),
}));
vi.mock("@/stores/ModalsState", () => ({ useTogglablesStateStore: () => ({ is_login_open: ref(true), is_webauthn_open: ref(false) }) }));

const wrappers: ReturnType<typeof mount>[] = [];
afterEach(() => {
	wrappers.splice(0).forEach((wrapper) => wrapper.unmount());
});

const passThrough = { template: "<div><slot /></div>" };
const icon = { props: ["name"], template: '<span data-testid="icon" :data-name="name" />' };

async function setup() {
	const wrapper = mount(LoginForm, {
		global: {
			mocks: { $t: (key: string) => key },
			// Nuxt UI components resolve without their `U` prefix, so both names are stubbed.
			stubs: {
				Button: true,
				UButton: true,
				Alert: true,
				UAlert: true,
				Input: true,
				UInput: true,
				InputPassword: true,
				Checkbox: true,
				UCheckbox: true,
				FormField: passThrough,
				UFormField: passThrough,
				Tooltip: passThrough,
				UTooltip: passThrough,
				Icon: icon,
				UIcon: icon,
			},
		},
	});
	wrappers.push(wrapper);
	await flushPromises();
	return wrapper;
}

describe("v8 login form OAuth buttons", () => {
	it("draws each provider with a v8 icon", async () => {
		const wrapper = await setup();

		const github = wrapper.get('a[href="/auth/github/authenticate"]');
		const kanidm = wrapper.get('a[href="/auth/kanidm/authenticate"]');

		expect(github.get('[data-testid="icon"]').attributes("data-name")).toBe("social:github");
		expect(kanidm.get('[data-testid="icon"]').attributes("data-name")).toBe("lucide:key");
		expect(wrapper.find(".fa-brands, .fa-solid").exists()).toBe(false);
	});
});
