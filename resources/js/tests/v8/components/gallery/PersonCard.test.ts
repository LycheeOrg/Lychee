/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { describe, expect, it, vi } from "vite-plus/test";
import { shallowMount } from "@vue/test-utils";
import PersonCard from "@/v8/components/gallery/PersonCard.vue";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key, trans_choice: (key: string) => key, getActiveLanguage: () => "en" }));

function mountCard(fields: Partial<App.Http.Resources.Models.PersonResource>) {
	const person = { id: "alice", name: "Alice", photo_count: 3, is_searchable: true, birthdate: null, current_age: null, ...fields };
	return shallowMount(PersonCard, {
		props: { person: person as App.Http.Resources.Models.PersonResource },
		global: { mocks: { $t: (key: string) => key, $tChoice: (key: string) => key, $router: { push: vi.fn() } }, renderStubDefaultSlot: true },
	});
}

// Feature 128, FR-128-14, UI-128-07
describe("v8 PersonCard", () => {
	it("shows the birthdate and the current age", () => {
		const wrapper = mountCard({ birthdate: "1990-03-12", current_age: { years: 36, months: null, is_approximate: false } });

		expect(wrapper.find('[data-testid="person-card-birthdate"]').text()).toBe("Mar 12, 1990 · 36");
	});

	it("shows the age alone when the birthdate is hidden", () => {
		const wrapper = mountCard({ current_age: { years: 0, months: 7, is_approximate: false } });

		expect(wrapper.find('[data-testid="person-card-birthdate"]').text()).toBe("people.age.months");
	});

	it("shows nothing without birthdate or age", () => {
		expect(mountCard({}).find('[data-testid="person-card-birthdate"]').exists()).toBe(false);
	});

	// A long name is cut to the card's width: the full name stays readable on hover.
	it("keeps a long name within the card", () => {
		const name = "Alexandrina Victoria of Saxe-Coburg and Gotha";
		const wrapper = mountCard({ name });
		const label = wrapper.find('[data-testid="person-card-name"]');

		expect(label.classes()).toContain("max-w-full");
		expect(label.find("span").classes()).toContain("truncate");
		expect(label.find("span").attributes("title")).toBe(name);
	});
});
