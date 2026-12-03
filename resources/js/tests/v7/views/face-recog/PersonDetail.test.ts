/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import PeopleService from "@/services/people-service";
import PersonDetail from "@/v7/views/face-recog/PersonDetail.vue";

vi.mock("@/services/people-service", () => ({
	default: {
		getPerson: vi.fn((id: string) => Promise.resolve(personResponse(id))),
		getPhotos: vi.fn(() => Promise.resolve({ data: { photos: [], current_page: 1, last_page: 1 } })),
	},
}));
vi.mock("@/services/face-batch-service", () => ({ default: {} }));
vi.mock("primevue/usetoast", () => ({ useToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("vue-router", () => ({ useRouter: () => ({ push: vi.fn() }), useRoute: () => ({ params: {}, query: {} }) }));

function personResponse(id: string) {
	return { data: { id, name: `Person ${id}` } as App.Http.Resources.Models.PersonResource };
}

function mountPerson(person_id: string) {
	return shallowMount(PersonDetail, {
		props: { personId: person_id },
		global: {
			mocks: { $t: (key: string) => key, $router: { push: vi.fn() } },
			// PrimeVue's `v-tooltip` is registered by the app, not by this test.
			directives: { tooltip: {} },
			renderStubDefaultSlot: true,
		},
	});
}

describe("v7 PersonDetail", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		globalThis.ResizeObserver = class {
			observe() {}
			unobserve() {}
			disconnect() {}
		} as unknown as typeof ResizeObserver;
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("reloads when the route switches to another person, as after a merge", async () => {
		const wrapper = mountPerson("merged-away");
		await flushPromises();
		expect(wrapper.text()).toContain("Person merged-away");

		await wrapper.setProps({ personId: "target" });
		await flushPromises();

		expect(PeopleService.getPerson).toHaveBeenLastCalledWith("target");
		expect(PeopleService.getPhotos).toHaveBeenLastCalledWith("target", 1);
		expect(wrapper.text()).toContain("Person target");
		expect(wrapper.text()).not.toContain("Person merged-away");
	});

	it("ignores a late answer for the person it switched away from", async () => {
		let answer_first: (value: unknown) => void = () => {};
		vi.mocked(PeopleService.getPerson).mockImplementationOnce(
			() =>
				new Promise((resolve) => {
					answer_first = resolve as (value: unknown) => void;
				}),
		);
		const wrapper = mountPerson("first");

		await wrapper.setProps({ personId: "second" });
		await flushPromises();
		answer_first(personResponse("first"));
		await flushPromises();

		expect(wrapper.text()).toContain("Person second");
		expect(wrapper.text()).not.toContain("Person first");
	});
});
