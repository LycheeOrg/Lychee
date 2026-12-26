/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import NumberField from "@/v8/components/forms/settings/NumberField.vue";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

// jsdom has no ResizeObserver; Nuxt UI form components observe their size.
globalThis.ResizeObserver ??= class {
	observe(): void {}
	unobserve(): void {}
	disconnect(): void {}
} as unknown as typeof ResizeObserver;

function mountField(value: string) {
	return mount(NumberField, {
		props: {
			min: 0,
			config: {
				key: "site_copyright_begin",
				value,
				documentation: "Initial year of copyright",
				details: "",
				require_se: false,
			} as unknown as App.Http.Resources.Models.ConfigResource,
		},
		global: {
			stubs: { ResetField: true, SETag: true },
		},
	});
}

/**
 * A number setting shows its value as typed: a year is not drawn with a
 * thousands separator.
 */
describe("NumberField", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	it("shows a year without a thousands separator", () => {
		const wrapper = mountField("2019");

		expect((wrapper.find("input").element as HTMLInputElement).value).toBe("2019");
	});
});
