/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { describe, expect, it, vi } from "vite-plus/test";
import { shallowMount } from "@vue/test-utils";
import { CalendarDate, CalendarDateTime, type DateValue } from "@internationalized/date";
import InputDatePicker from "@/v8/components/forms/basic/InputDatePicker.vue";

vi.mock("laravel-vue-i18n", () => ({ getActiveLanguage: () => "fr" }));

// Nuxt UI components resolve as `InputDate`, `Popover` and `Calendar`: render their slots.
const inputDate = { props: ["modelValue"], template: '<div><slot name="trailing" /></div>' };
const popover = { template: '<div><slot /><slot name="content" /></div>' };

function mountPicker(props: { modelValue?: DateValue; granularity?: "day" | "second"; maxValue?: DateValue; disabled?: boolean }) {
	return shallowMount(InputDatePicker, {
		props: { label: "Date", ...props },
		global: { stubs: { InputDate: inputDate, UInputDate: inputDate, Popover: popover, UPopover: popover } },
	});
}

function calendar(wrapper: ReturnType<typeof mountPicker>) {
	return wrapper.findComponent({ name: "Calendar" });
}

describe("v8 InputDatePicker", () => {
	it("gives the calendar the day of a date and time", () => {
		const wrapper = mountPicker({ modelValue: new CalendarDateTime(2024, 3, 12, 10, 20, 30), granularity: "second" });

		expect(calendar(wrapper).props("modelValue")?.toString()).toBe("2024-03-12");
	});

	it("keeps the time when a day is picked in the calendar", async () => {
		const wrapper = mountPicker({ modelValue: new CalendarDateTime(2024, 3, 12, 10, 20, 30), granularity: "second" });

		calendar(wrapper).vm.$emit("update:modelValue", new CalendarDate(2023, 7, 1));

		expect(wrapper.emitted("update:modelValue")?.[0][0]?.toString()).toBe("2023-07-01T10:20:30");
	});

	it("starts at midnight when a day is picked with no time yet", () => {
		const wrapper = mountPicker({ granularity: "second" });

		calendar(wrapper).vm.$emit("update:modelValue", new CalendarDate(2023, 7, 1));

		expect(wrapper.emitted("update:modelValue")?.[0][0]?.toString()).toBe("2023-07-01T00:00:00");
	});

	it("sets the day alone for a date field", () => {
		const wrapper = mountPicker({});

		calendar(wrapper).vm.$emit("update:modelValue", new CalendarDate(1990, 3, 12));

		expect(wrapper.emitted("update:modelValue")?.[0][0]?.toString()).toBe("1990-03-12");
	});

	it("passes the bounds and the page locale to the input and the calendar", () => {
		const wrapper = mountPicker({ maxValue: new CalendarDate(2026, 12, 6) });

		const input = wrapper.findComponent(inputDate);
		expect(input.attributes("max-value")).toBeDefined();
		expect(calendar(wrapper).props("maxValue")?.toString()).toBe("2026-12-06");
		expect(calendar(wrapper).props("locale")).toBe("fr");
		expect(input.attributes("locale")).toBe("fr");
	});

	it("names the date segments' group with the field label", () => {
		const wrapper = mountPicker({});

		expect(wrapper.findComponent(inputDate).attributes("aria-label")).toBe("Date");
	});

	it("disables the calendar button with the field", () => {
		const wrapper = mountPicker({ disabled: true });

		expect(wrapper.findComponent({ name: "Button" }).props("disabled")).toBe(true);
	});
});
