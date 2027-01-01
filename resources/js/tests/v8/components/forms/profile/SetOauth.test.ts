/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */
import { describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount } from "@vue/test-utils";
import SetOauth from "@/v8/components/forms/profile/SetOauth.vue";

vi.mock("@/services/oauth-service", async (importOriginal) => {
	const original = await importOriginal<typeof import("@/services/oauth-service")>();
	return {
		default: {
			...original.default,
			list: vi.fn(() =>
				Promise.resolve({
					data: [
						{ provider_type: "google", is_enabled: true, registration_route: "/auth/google/register" },
						{ provider_type: "pocketid", is_enabled: false, registration_route: "/auth/pocketid/register" },
					],
				}),
			),
		},
	};
});
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const passThrough = { template: "<div><slot /></div>" };
const icon = { props: ["name"], template: '<span data-testid="icon" :data-name="name" />' };

describe("v8 SetOauth", () => {
	it("draws each provider with a v8 icon", async () => {
		const wrapper = mount(SetOauth, {
			global: {
				stubs: { Fieldset: passThrough, UIcon: icon, Icon: icon },
				mocks: { $t: (key: string) => key },
			},
		});
		await flushPromises();

		const names = wrapper.findAll('[data-testid="icon"]').map((node) => node.attributes("data-name"));
		expect(names).toEqual(["social:google", "lucide:fingerprint"]);
	});
});
