/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import ClaimBySelfie from "@/v8/components/forms/profile/ClaimBySelfie.vue";

const modal = { name: "SelfieClaimModal", props: ["visible"], template: "<div />" };

function mountClaim() {
	return mount(ClaimBySelfie, {
		global: {
			mocks: { $t: (key: string) => key },
			stubs: {
				UButton: { props: ["label"], emits: ["click"], template: "<button @click=\"$emit('click')\">{{ label }}</button>" },
				SelfieClaimModal: modal,
			},
		},
	});
}

describe("v8 ClaimBySelfie", () => {
	it("shows the claim button with the modal closed", () => {
		const wrapper = mountClaim();

		expect(wrapper.find("button").text()).toBe("people.claim_by_selfie");
		expect(wrapper.findComponent(modal).props("visible")).toBe(false);
	});

	it("opens the selfie modal when the button is clicked", async () => {
		const wrapper = mountClaim();

		await wrapper.find("button").trigger("click");

		expect(wrapper.findComponent(modal).props("visible")).toBe(true);
	});
});
