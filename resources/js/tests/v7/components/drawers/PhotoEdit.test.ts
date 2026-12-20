/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import PhotoService from "@/services/photo-service";
import { usePhotoStore } from "@/stores/PhotoState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import PhotoEdit from "@/v7/components/drawers/PhotoEdit.vue";
import LocationPicker from "@/v7/components/forms/basic/LocationPicker.vue";

vi.mock("@/services/photo-service", () => ({ default: { update: vi.fn(() => new Promise(() => {})) } }));
vi.mock("@/services/tags-service", () => ({ default: { clearCache: vi.fn() } }));
vi.mock("@/services/album-service", () => ({ default: { clearCache: vi.fn() } }));
vi.mock("primevue/usetoast", () => ({ useToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("vue-router", () => ({ useRouter: () => ({}) }));
vi.mock("@/composables/photo/photoRoute", () => ({ usePhotoRoute: () => ({ getParentId: () => "album1" }) }));

const drawer = { props: ["visible"], template: '<div v-if="visible"><slot /></div>' };
const card = { template: '<div><slot name="content" /></div>' };

type PhotoFields = { latitude?: number | null; longitude?: number | null; altitude?: number | null; is_gps_modified?: boolean };

function photo(fields: PhotoFields = {}) {
	return {
		id: "p1",
		title: "Kyoto",
		description: null,
		tags: [],
		license: "none",
		created_at: "2024-03-12T10:20:30+01:00",
		taken_at: null,
		taken_at_orig_tz: null,
		preformatted: { latitude: null, longitude: null, altitude: null, location: null },
		precomputed: {
			is_taken_at_modified: false,
			is_360: false,
			is_video: false,
			has_location: true,
			latitude: fields.latitude === undefined ? 51.5 : fields.latitude,
			longitude: fields.longitude === undefined ? -0.125 : fields.longitude,
			altitude: fields.altitude === undefined ? 35.2 : fields.altitude,
			is_gps_modified: fields.is_gps_modified ?? false,
		},
	} as unknown as App.Http.Resources.Models.PhotoResource;
}

function mountEdit(loaded: App.Http.Resources.Models.PhotoResource) {
	usePhotoStore().photo = loaded;
	return shallowMount(PhotoEdit, {
		props: { isEditOpen: true },
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { Drawer: drawer, Card: card },
			directives: { tooltip: {} },
			renderStubDefaultSlot: true,
		},
	});
}

type Wrapper = ReturnType<typeof mountEdit>;

function picker(wrapper: Wrapper) {
	return wrapper.findComponent(LocationPicker);
}

function gpsCheckbox(wrapper: Wrapper) {
	return wrapper.findAllComponents({ name: "Checkbox" }).find((checkbox) => checkbox.props("inputId") === "isGpsModified")!;
}

function save(wrapper: Wrapper) {
	wrapper
		.findAllComponents({ name: "Button" })
		.find((button) => button.text() === "dialogs.button.save")
		?.vm.$emit("click");
}

describe("v7 PhotoEdit location (Feature 131)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_gps_coordinate_display_enabled = true;
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("shows the current position, disabled while it is not modified", async () => {
		const wrapper = mountEdit(photo());
		await flushPromises();

		expect(picker(wrapper).props("modelValue")).toEqual({ latitude: "51.5", longitude: "-0.125", altitude: "35.2" });
		expect(picker(wrapper).props("disabled")).toBe(true);
		expect(gpsCheckbox(wrapper).props("modelValue")).toBe(false);
	});

	it("resets the position while it is not modified", async () => {
		const wrapper = mountEdit(photo());
		await flushPromises();

		save(wrapper);

		const payload = vi.mocked(PhotoService.update).mock.calls[0][2];
		expect(payload.is_gps_modified).toBe(false);
		expect(payload).not.toHaveProperty("latitude");
	});

	it("sends the typed position once modified", async () => {
		const wrapper = mountEdit(photo());
		await flushPromises();

		gpsCheckbox(wrapper).vm.$emit("update:modelValue", true);
		picker(wrapper).vm.$emit("update:modelValue", { latitude: "48.8584", longitude: "2.2945", altitude: "" });
		await flushPromises();
		save(wrapper);

		expect(picker(wrapper).props("disabled")).toBe(false);
		expect(PhotoService.update).toHaveBeenCalledWith(
			"p1",
			"album1",
			expect.objectContaining({ is_gps_modified: true, latitude: 48.8584, longitude: 2.2945, altitude: null }),
		);
	});

	it("does not save an invalid position", async () => {
		const wrapper = mountEdit(photo({ is_gps_modified: true }));
		await flushPromises();

		picker(wrapper).vm.$emit("update:modelValue", { latitude: "48.8584", longitude: "", altitude: "" });
		await flushPromises();
		save(wrapper);

		expect(PhotoService.update).not.toHaveBeenCalled();
	});

	it("hides the row and leaves the position untouched when coordinates are not shown", async () => {
		useLycheeStateStore().is_gps_coordinate_display_enabled = false;
		const wrapper = mountEdit(photo());
		await flushPromises();

		expect(picker(wrapper).exists()).toBe(false);
		save(wrapper);

		const payload = vi.mocked(PhotoService.update).mock.calls[0][2];
		expect(payload).not.toHaveProperty("is_gps_modified");
	});

	it("shows the saved position in the open photo", async () => {
		const saved = photo({ latitude: 48.8584, longitude: 2.2945, altitude: null, is_gps_modified: true });
		vi.mocked(PhotoService.update).mockResolvedValueOnce({ data: saved } as Awaited<ReturnType<typeof PhotoService.update>>);
		const wrapper = mountEdit(photo());
		await flushPromises();

		save(wrapper);
		await flushPromises();

		expect(usePhotoStore().photo!.precomputed).toMatchObject({ latitude: 48.8584, longitude: 2.2945, altitude: null, is_gps_modified: true });
		expect(picker(wrapper).props("modelValue")).toEqual({ latitude: "48.8584", longitude: "2.2945", altitude: "" });
	});
});
