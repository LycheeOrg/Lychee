/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import type { GpsFields, Position } from "@/utils/gpsInput";
import LocationPicker from "@/v8/components/forms/basic/LocationPicker.vue";

const map = vi.hoisted(() => ({
	setMarker: vi.fn(),
	showWorld: vi.fn(),
	setEnabled: vi.fn(),
	destroy: vi.fn(),
	on_pick: undefined as ((position: Position) => void) | undefined,
	element: undefined as HTMLElement | undefined,
	resolve: undefined as (() => void) | undefined,
	is_deferred: false,
	is_failing: false,
}));

vi.mock("@/services/location-picker-map", () => ({
	createLocationPickerMap: (element: HTMLElement, on_pick: (position: Position) => void) => {
		map.element = element;
		map.on_pick = on_pick;
		if (map.is_failing) {
			return Promise.reject(new Error("No tile provider"));
		}
		if (!map.is_deferred) {
			return Promise.resolve(map);
		}
		return new Promise((resolve) => {
			map.resolve = () => resolve(map);
		});
	},
}));

const PARIS: GpsFields = { latitude: "48.8584", longitude: "2.2945", altitude: "35" };
const EMPTY: GpsFields = { latitude: "", longitude: "", altitude: "" };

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
	return wrapper.findAllComponents({ name: "Input" }).find((field) => field.attributes("id") === id)!;
}

async function type(wrapper: Wrapper, id: string, value: string) {
	input(wrapper, id).vm.$emit("update:modelValue", value);
	await flushPromises();
}

function removeButton(wrapper: Wrapper) {
	return wrapper.findAllComponents({ name: "Button" }).find((button) => button.text() === "gallery.photo.edit.remove_location")!;
}

describe("v8 LocationPicker (Feature 131, FR-131-10 … 12)", () => {
	beforeEach(() => {
		map.is_deferred = false;
		map.is_failing = false;
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("builds the map at the current position", async () => {
		mountPicker();
		await flushPromises();

		expect(map.setEnabled).toHaveBeenCalledWith(true);
		expect(map.setMarker).toHaveBeenCalledWith({ latitude: 48.8584, longitude: 2.2945 }, true);
		expect(map.showWorld).not.toHaveBeenCalled();
	});

	it("shows the world for a photo without position, and stays disabled", async () => {
		mountPicker(EMPTY, true);
		await flushPromises();

		expect(map.setEnabled).toHaveBeenCalledWith(false);
		expect(map.showWorld).toHaveBeenCalled();
		expect(map.setMarker).not.toHaveBeenCalled();
	});

	it("moves the marker to typed coordinates, a comma for the decimal point included", async () => {
		const wrapper = mountPicker();
		await flushPromises();
		map.setMarker.mockClear();

		await type(wrapper, "gpsLatitude", "35,6586");
		await type(wrapper, "gpsLongitude", "139.7454");

		expect(map.setMarker).toHaveBeenLastCalledWith({ latitude: 35.6586, longitude: 139.7454 }, true);
		expect(wrapper.props("modelValue")).toEqual({ latitude: "35,6586", longitude: "139.7454", altitude: "35" });
	});

	it("keeps the marker and marks the field while a coordinate is invalid", async () => {
		const wrapper = mountPicker();
		await flushPromises();
		map.setMarker.mockClear();

		await type(wrapper, "gpsLatitude", "91");
		await type(wrapper, "gpsLongitude", "");

		expect(map.setMarker).not.toHaveBeenCalled();
		expect(input(wrapper, "gpsLatitude").props("color")).toBe("error");
		expect(input(wrapper, "gpsLongitude").props("color")).toBe("error");
		expect(input(wrapper, "gpsAltitude").props("color")).toBeUndefined();
	});

	it("fills the coordinates from a pick on the map, and keeps the altitude", async () => {
		const wrapper = mountPicker();
		await flushPromises();
		map.setMarker.mockClear();

		map.on_pick!({ latitude: 40.689247, longitude: -74.044502 });
		await flushPromises();

		expect(wrapper.props("modelValue")).toEqual({ latitude: "40.689247", longitude: "-74.044502", altitude: "35" });
		// The map already put the marker under the cursor: it must not pan away from it.
		expect(map.setMarker).not.toHaveBeenCalledWith(expect.anything(), true);
	});

	it("pans to typed coordinates equal to the last pick, once the pick itself is shown (PR #5116 review)", async () => {
		const wrapper = mountPicker();
		await flushPromises();
		map.on_pick!({ latitude: 40.689247, longitude: -74.044502 });
		await flushPromises();
		map.setMarker.mockClear();

		await type(wrapper, "gpsLatitude", "48.8584");
		await type(wrapper, "gpsLatitude", "40.689247");

		expect(map.setMarker).toHaveBeenLastCalledWith({ latitude: 40.689247, longitude: -74.044502 }, true);
	});

	it("empties the fields and removes the marker", async () => {
		const wrapper = mountPicker();
		await flushPromises();

		removeButton(wrapper).vm.$emit("click");
		await flushPromises();

		expect(wrapper.props("modelValue")).toEqual(EMPTY);
		expect(map.setMarker).toHaveBeenLastCalledWith(null, false);
	});

	it("disables the fields, the button and the map with the row", async () => {
		const wrapper = mountPicker(PARIS, true);
		await flushPromises();

		expect(input(wrapper, "gpsLatitude").props("disabled")).toBe(true);
		expect(removeButton(wrapper).props("disabled")).toBe(true);

		await wrapper.setProps({ disabled: false });

		expect(map.setEnabled).toHaveBeenLastCalledWith(true);
		expect(input(wrapper, "gpsLatitude").props("disabled")).toBe(false);
	});

	it("keeps the classes Leaflet put on the map element when the row is ticked and unticked", async () => {
		const wrapper = mountPicker(PARIS, true);
		await flushPromises();
		map.element!.classList.add("leaflet-container");

		await wrapper.setProps({ disabled: false });
		await wrapper.setProps({ disabled: true });

		expect(map.element!.classList.contains("leaflet-container")).toBe(true);
	});

	it("keeps the fields working when the map cannot be built", async () => {
		map.is_failing = true;
		const wrapper = mountPicker();
		await flushPromises();

		await type(wrapper, "gpsLatitude", "35.6586");

		expect(map.setEnabled).not.toHaveBeenCalled();
		expect(map.setMarker).not.toHaveBeenCalled();
		expect(wrapper.props("modelValue")).toEqual({ latitude: "35.6586", longitude: "2.2945", altitude: "35" });
	});

	it("removes the map with the row", async () => {
		const wrapper = mountPicker();
		await flushPromises();

		wrapper.unmount();

		expect(map.destroy).toHaveBeenCalledTimes(1);
	});

	it("removes a map that is built after the row is gone", async () => {
		map.is_deferred = true;
		const wrapper = mountPicker();

		wrapper.unmount();
		map.resolve!();
		await flushPromises();

		expect(map.destroy).toHaveBeenCalledTimes(1);
		expect(map.setMarker).not.toHaveBeenCalled();
	});
});
