/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { shallowMount } from "@vue/test-utils";
import PersonBirthdateDialog from "@/v8/components/forms/people/PersonBirthdateDialog.vue";

vi.mock("@/services/people-service", () => ({ default: { update: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const modal = { props: ["open"], template: '<div v-if="open"><slot name="body" /><slot name="footer" /></div>' };

function mountDialog() {
	const person = { id: "alice", name: "Alice", birthdate: null, is_birthdate_hidden: false, is_age_hidden: false };
	return shallowMount(PersonBirthdateDialog, {
		props: { open: false, person: person as unknown as App.Http.Resources.Models.PersonResource },
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { Modal: modal, UModal: modal },
			renderStubDefaultSlot: true,
		},
	});
}

// Feature 128, FR-128-13: no birthdate after today.
describe("v8 PersonBirthdateDialog", () => {
	beforeEach(() => {
		vi.useFakeTimers({ toFake: ["Date"] });
	});

	afterEach(() => {
		vi.useRealTimers();
	});

	it("takes today's date when it opens, not when it was mounted", async () => {
		vi.setSystemTime(new Date(2026, 11, 6, 22, 0));
		const wrapper = mountDialog();

		vi.setSystemTime(new Date(2026, 11, 7, 9, 0));
		await wrapper.setProps({ open: true });

		expect(wrapper.find('input[type="date"]').attributes("max")).toBe("2026-12-07");
	});
});
