/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import type { GpsFields, Position } from "@/utils/gpsInput";
import LocationPicker from "@/v7/components/forms/basic/LocationPicker.vue";

const map = vi.hoisted(() => ({
	setMarker: vi.fn(),
	showWorld: vi.fn(),
	setEnabled: vi.fn(),
	destroy: vi.fn(),
	on_pick: undefined as ((position: Position) => void) | undefined,
	element: undefined as HTMLElement | undefined,
}));

vi.mock("@/services/location-picker-map", () => ({
	createLocationPickerMap: (element: HTMLElement, on_pick: (position: Position) => void) => {
		map.element = element;
		map.on_pick = on_pick;
		return Promise.resolve(map);
	},
}));

const PARIS: GpsFields = { latitude: "48.8584", longitude: "2.2945", altitude: "35" };

function mountPicker(fields: GpsFields = PARIS, disabled = false) {
	const wrapper = shallowMount(LocationPicker, {
		props: {
			modelValue: fields,
			disabled,
			"onUpdate:modelValue": (value: GpsFields) => wrapper.setProps({ modelValue: value }),
		},
		global: { mocks: { $t: (key: string) => key }, renderStubDefaultSlot: true },
	});
	return wrapper;
}

type Wrapper = ReturnType<typeof mountPicker>;

function input(wrapper: Wrapper, id: string) {
	return wrapper.findAllComponents({ name: "InputText" }).find((field) => field.attributes("id") === id)!;
}

function removeButton(wrapper: Wrapper) {
	return wrapper.findAllComponents({ name: "Button" }).find((button) => button.props("label") === "gallery.photo.edit.remove_location")!;
}

describe("v7 LocationPicker (Feature 131, FR-131-10 … 12)", () => {
	afterEach(() => {
		vi.clearAllMocks();
	});

	it("shows the fields and builds the map at the current position", async () => {
		const wrapper = mountPicker();
		await flushPromises();

		expect(input(wrapper, "gpsLatitude").props("modelValue")).toBe("48.8584");
		expect(input(wrapper, "gpsLongitude").props("modelValue")).toBe("2.2945");
		expect(input(wrapper, "gpsAltitude").props("modelValue")).toBe("35");
		expect(map.setEnabled).toHaveBeenCalledWith(true);
		expect(map.setMarker).toHaveBeenCalledWith({ latitude: 48.8584, longitude: 2.2945 }, true);
	});

	it("moves the marker to typed coordinates and marks invalid ones", async () => {
		const wrapper = mountPicker();
		await flushPromises();

		input(wrapper, "gpsLatitude").vm.$emit("update:modelValue", "35.6586");
		await flushPromises();
		expect(map.setMarker).toHaveBeenLastCalledWith({ latitude: 35.6586, longitude: 2.2945 }, true);

		input(wrapper, "gpsLongitude").vm.$emit("update:modelValue", "181");
		await flushPromises();
		expect(input(wrapper, "gpsLongitude").props("invalid")).toBe(true);
		expect(input(wrapper, "gpsLatitude").props("invalid")).toBe(false);
	});

	it("fills the coordinates from a pick on the map", async () => {
		const wrapper = mountPicker();
		await flushPromises();

		map.on_pick!({ latitude: 40.689247, longitude: -74.044502 });
		await flushPromises();

		expect(wrapper.props("modelValue")).toEqual({ latitude: "40.689247", longitude: "-74.044502", altitude: "35" });
	});

	it("empties the fields and removes the marker", async () => {
		const wrapper = mountPicker();
		await flushPromises();

		removeButton(wrapper).vm.$emit("click");
		await flushPromises();

		expect(wrapper.props("modelValue")).toEqual({ latitude: "", longitude: "", altitude: "" });
		expect(map.setMarker).toHaveBeenLastCalledWith(null, false);
	});

	it("disables the fields, the button and the map with the row", async () => {
		const wrapper = mountPicker(PARIS, true);
		await flushPromises();

		expect(map.setEnabled).toHaveBeenCalledWith(false);
		// `disabled` falls through to PrimeVue's input element.
		expect(input(wrapper, "gpsAltitude").attributes("disabled")).toBe("true");
		expect(removeButton(wrapper).attributes("disabled")).toBe("true");
	});

	it("keeps the classes Leaflet put on the map element when the row is ticked and unticked", async () => {
		const wrapper = mountPicker(PARIS, true);
		await flushPromises();
		map.element!.classList.add("leaflet-container");

		await wrapper.setProps({ disabled: false });
		await wrapper.setProps({ disabled: true });

		expect(map.element!.classList.contains("leaflet-container")).toBe(true);
	});

	it("labels the Remove button, so PrimeVue does not size it as an icon-only button", () => {
		const wrapper = mountPicker();

		expect(removeButton(wrapper).props("icon")).toBe("pi pi-times");
		expect(removeButton(wrapper).text()).toBe("");
	});

	it("removes the map with the row", async () => {
		const wrapper = mountPicker();
		await flushPromises();

		wrapper.unmount();

		expect(map.destroy).toHaveBeenCalledTimes(1);
	});
});
