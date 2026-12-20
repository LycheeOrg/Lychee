/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { toValue } from "vue";
import PeopleService from "@/services/people-service";
import PersonDetail from "@/v8/views/face-recog/PersonDetail.vue";
import PersonBirthdateDialog from "@/v8/components/forms/people/PersonBirthdateDialog.vue";
import PaginationInfiniteScroll from "@/v8/components/pagination/PaginationInfiniteScroll.vue";
import { definePanelShortcuts } from "@/v8/composables/usePanelShortcuts";
import { usePhotoFacesStore } from "@/stores/PhotoFacesState";

vi.mock("@/services/people-service", () => ({
	default: {
		getPerson: vi.fn((id: string) => Promise.resolve(personResponse(id))),
		getPhotos: vi.fn(() => Promise.resolve({ data: { photos: [], current_page: 1, last_page: 1 } })),
	},
}));
vi.mock("@/services/face-batch-service", () => ({ default: {} }));
vi.mock("@/v8/layouts/wasmLayouts", () => ({ initLayouts: vi.fn(() => Promise.resolve()), justified: vi.fn(() => ({ boxes: [], height: 0 })) }));
vi.mock("@/v8/composables/usePanelShortcuts", () => ({ definePanelShortcuts: vi.fn() }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key, getActiveLanguage: () => "en" }));
vi.mock("vue-router", () => ({ useRouter: () => ({ push: vi.fn() }), useRoute: () => ({ params: {}, query: {} }) }));

function personResponse(id: string) {
	return { data: { id, name: `Person ${id}` } as App.Http.Resources.Models.PersonResource };
}

function personWith(fields: Partial<App.Http.Resources.Models.PersonResource>) {
	return { data: { id: "alice", name: "Alice", birthdate: null, current_age: null, can_edit_birthdate: false, ...fields } };
}

function photo(id: string) {
	return { id, title: id, size_variants: { original: null, small: null, thumb: null } };
}

function photosPage(ids: string[], years: number, current_page: number, last_page: number) {
	const person_ages = Object.fromEntries(ids.map((id) => [id, { years, months: null, is_approximate: false }]));
	return { data: { photos: ids.map(photo), person_ages, current_page, last_page } };
}

function face(person_id: string) {
	return { id: `face-${person_id}`, person_id } as App.Http.Resources.Models.FaceResource;
}

function mountPerson(person_id: string) {
	return shallowMount(PersonDetail, {
		props: { personId: person_id },
		global: { mocks: { $t: (key: string) => key, $tChoice: (key: string) => key, $router: { push: vi.fn() } }, renderStubDefaultSlot: true },
	});
}

describe("v8 PersonDetail", () => {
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

	// Feature 128, FR-128-13, S-128-23
	it("shows the birthdate with the current age", async () => {
		vi.mocked(PeopleService.getPerson).mockResolvedValueOnce(
			personWith({ birthdate: "1990-03-12", current_age: { years: 36, months: null, is_approximate: false } }) as never,
		);
		const wrapper = mountPerson("alice");
		await flushPromises();

		expect(wrapper.find('[data-testid="person-birthdate"]').text()).toContain("March 12, 1990 (36)");
		expect(wrapper.find('[data-testid="birthdate-edit"]').exists()).toBe(false);
	});

	it("shows a year-only birthdate with an approximate age", async () => {
		vi.mocked(PeopleService.getPerson).mockResolvedValueOnce(
			personWith({ birthdate: "1962", current_age: { years: 64, months: null, is_approximate: true } }) as never,
		);
		const wrapper = mountPerson("alice");
		await flushPromises();

		expect(wrapper.find('[data-testid="person-birthdate"]').text()).toContain("1962 (people.age.approximate)");
	});

	it("shows the age alone when the birthdate is hidden", async () => {
		vi.mocked(PeopleService.getPerson).mockResolvedValueOnce(
			personWith({ current_age: { years: 8, months: null, is_approximate: false } }) as never,
		);
		const wrapper = mountPerson("alice");
		await flushPromises();

		expect(wrapper.find('[data-testid="person-birthdate"]').text()).toBe("(8)");
		expect(wrapper.find('[data-testid="birthdate-icon"]').exists()).toBe(false);
	});

	it("shows no birthdate line without birthdate or age", async () => {
		vi.mocked(PeopleService.getPerson).mockResolvedValueOnce(personWith({}) as never);
		const wrapper = mountPerson("alice");
		await flushPromises();

		expect(wrapper.find('[data-testid="person-birthdate"]').exists()).toBe(false);
		expect(wrapper.find('[data-testid="birthdate-edit"]').exists()).toBe(false);
	});

	it("offers to add a birthdate when the viewer may edit it", async () => {
		vi.mocked(PeopleService.getPerson).mockResolvedValueOnce(personWith({ can_edit_birthdate: true }) as never);
		const wrapper = mountPerson("alice");
		await flushPromises();

		expect(wrapper.find('[data-testid="birthdate-edit"]').exists()).toBe(true);
	});

	it("shows the age badge on the photos that have one", async () => {
		vi.mocked(PeopleService.getPerson).mockResolvedValueOnce(personWith({}) as never);
		vi.mocked(PeopleService.getPhotos).mockResolvedValueOnce({
			data: {
				photos: [photo("p1"), photo("p2")],
				person_ages: { p1: { years: 34, months: null, is_approximate: false } },
				current_page: 1,
				last_page: 1,
			},
		} as never);
		const wrapper = mountPerson("alice");
		await flushPromises();

		const badges = wrapper.findAll('[data-testid="photo-age"]');
		expect(badges).toHaveLength(1);
		expect(badges[0].text()).toBe("34");
	});

	// The page-2 answer was computed from the previous birthdate: it must not join the new list.
	it("drops a photo page asked before the birthdate was saved", async () => {
		vi.mocked(PeopleService.getPerson).mockResolvedValueOnce(personWith({ can_edit_birthdate: true }) as never);
		vi.mocked(PeopleService.getPhotos).mockResolvedValueOnce(photosPage(["p1"], 30, 1, 2) as never);
		const wrapper = mountPerson("alice");
		await flushPromises();

		let answer_old_page: (value: unknown) => void = () => {};
		vi.mocked(PeopleService.getPhotos).mockImplementationOnce(
			() =>
				new Promise((resolve) => {
					answer_old_page = resolve as (value: unknown) => void;
				}),
		);
		wrapper.findComponent(PaginationInfiniteScroll).vm.$emit("load-more");
		vi.mocked(PeopleService.getPhotos).mockResolvedValueOnce(photosPage(["p1"], 31, 1, 2) as never);
		wrapper.findComponent(PersonBirthdateDialog).vm.$emit("saved", personWith({ can_edit_birthdate: true }).data);
		await flushPromises();
		answer_old_page(photosPage(["p2"], 29, 2, 2));
		await flushPromises();

		expect(wrapper.findAll('[data-testid="photo-age"]').map((badge) => badge.text())).toEqual(["31"]);
	});

	it("forgets the cached faces showing the person when its birthdate is saved", async () => {
		vi.mocked(PeopleService.getPerson).mockResolvedValueOnce(personWith({ can_edit_birthdate: true }) as never);
		const wrapper = mountPerson("alice");
		await flushPromises();
		const faces_store = usePhotoFacesStore();
		faces_store.cache.set("with-alice", { faces: [face("bob"), face("alice")], hiddenFaceCount: 0 });
		faces_store.cache.set("with-bob", { faces: [face("bob")], hiddenFaceCount: 0 });

		wrapper.findComponent(PersonBirthdateDialog).vm.$emit("saved", personWith({ can_edit_birthdate: true }).data);
		await flushPromises();

		expect([...faces_store.cache.keys()]).toEqual(["with-bob"]);
	});

	// Escape closes the dialog, not the person page.
	it("pauses the page shortcuts while the birthdate dialog is open", async () => {
		vi.mocked(PeopleService.getPerson).mockResolvedValueOnce(personWith({ can_edit_birthdate: true }) as never);
		const wrapper = mountPerson("alice");
		await flushPromises();
		const options = vi.mocked(definePanelShortcuts).mock.calls[0][1];
		expect(toValue(options?.extraModalOpen)).toBe(false);

		wrapper.findComponent(PersonBirthdateDialog).vm.$emit("update:open", true);
		await flushPromises();

		expect(toValue(options?.extraModalOpen)).toBe(true);
	});
});
