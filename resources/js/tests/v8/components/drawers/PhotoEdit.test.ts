/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { CalendarDateTime, resetLocalTimeZone, setLocalTimeZone } from "@internationalized/date";
import PhotoService from "@/services/photo-service";
import { usePhotoStore } from "@/stores/PhotoState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import InputDatePicker from "@/v8/components/forms/basic/InputDatePicker.vue";
import PhotoEdit from "@/v8/components/drawers/PhotoEdit.vue";
import LocationPicker from "@/v8/components/forms/basic/LocationPicker.vue";

vi.mock("@/services/photo-service", () => ({ default: { update: vi.fn(() => new Promise(() => {})) } }));
vi.mock("@/services/tags-service", () => ({ default: { clearCache: vi.fn() } }));
vi.mock("@/services/album-service", () => ({ default: { clearCache: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key, getActiveLanguage: () => "en" }));
vi.mock("vue-router", () => ({ useRouter: () => ({}) }));
vi.mock("@/composables/photo/photoRoute", () => ({ usePhotoRoute: () => ({ getParentId: () => "album1" }) }));

const modal = { props: ["open"], template: '<div v-if="open"><slot name="body" /></div>' };

type PhotoFields = {
	id?: string;
	created_at?: string;
	taken_at?: string | null;
	taken_at_orig_tz?: string | null;
	is_taken_at_modified?: boolean;
	latitude?: number | null;
	longitude?: number | null;
	altitude?: number | null;
	is_gps_modified?: boolean;
	watermark_tone?: App.Enum.WatermarkTone | null;
	// A struct-of-arrays tile whose details are not merged yet (`adaptPhotoTile()`): no size variants.
	pending?: boolean;
};

const VARIANT = { url: "https://example.com/p.jpg" };
const MERGED_SIZE_VARIANTS = { original: VARIANT, thumb: VARIANT };
const PENDING_SIZE_VARIANTS = { original: null, thumb: null };

function photo(fields: PhotoFields = {}) {
	return {
		id: fields.id ?? "p1",
		title: "Kyoto",
		description: null,
		tags: [],
		license: "none",
		created_at: fields.created_at ?? "2024-03-12T10:20:30+01:00",
		taken_at: fields.taken_at === undefined ? "2023-07-01T08:09:10-05:00" : fields.taken_at,
		taken_at_orig_tz: fields.taken_at_orig_tz ?? null,
		preformatted: { latitude: null, longitude: null, altitude: null, location: null },
		size_variants: fields.pending === true ? PENDING_SIZE_VARIANTS : MERGED_SIZE_VARIANTS,
		watermark_tone: fields.watermark_tone ?? null,
		precomputed: {
			is_taken_at_modified: fields.is_taken_at_modified ?? true,
			is_360: false,
			is_video: false,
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
		global: { mocks: { $t: (key: string) => key }, stubs: { Modal: modal, UModal: modal }, renderStubDefaultSlot: true },
	});
}

function pickers(wrapper: ReturnType<typeof mountEdit>) {
	const [upload, taken] = wrapper.findAllComponents(InputDatePicker);
	return { upload, taken };
}

function save(wrapper: ReturnType<typeof mountEdit>) {
	wrapper
		.findAllComponents({ name: "Button" })
		.find((button) => button.text() === "dialogs.button.save")
		?.vm.$emit("click");
}

describe("v8 PhotoEdit dates", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("shows the upload and taken dates, to the second, without their offsets", async () => {
		const wrapper = mountEdit(photo());
		await wrapper.vm.$nextTick();
		const { upload, taken } = pickers(wrapper);

		expect(upload.props("modelValue")?.toString()).toBe("2024-03-12T10:20:30");
		expect(upload.props("granularity")).toBe("second");
		expect(taken.props("modelValue")?.toString()).toBe("2023-07-01T08:09:10");
		expect(taken.props("granularity")).toBe("second");
		expect(taken.props("disabled")).toBe(false);
	});

	it("sends the picked dates with their offsets", () => {
		const wrapper = mountEdit(photo());
		const { upload, taken } = pickers(wrapper);

		upload.vm.$emit("update:modelValue", new CalendarDateTime(2024, 3, 13, 11, 0, 0));
		taken.vm.$emit("update:modelValue", new CalendarDateTime(2023, 7, 2, 8, 9, 10));
		save(wrapper);

		expect(PhotoService.update).toHaveBeenCalledWith(
			"p1",
			"album1",
			expect.objectContaining({ upload_date: "2024-03-13T11:00:00+01:00", taken_at: "2023-07-02T08:09:10-05:00" }),
		);
	});

	it("does not save without an upload date, and marks the field", async () => {
		const wrapper = mountEdit(photo());

		pickers(wrapper).upload.vm.$emit("update:modelValue", undefined);
		await wrapper.vm.$nextTick();
		save(wrapper);

		expect(PhotoService.update).not.toHaveBeenCalled();
		expect(pickers(wrapper).upload.props("color")).toBe("error");
	});

	it("disables the taken date while it is not modified, and sends none", () => {
		const wrapper = mountEdit(photo({ is_taken_at_modified: false }));

		expect(pickers(wrapper).taken.props("disabled")).toBe(true);
		save(wrapper);
		expect(PhotoService.update).toHaveBeenCalledWith("p1", "album1", expect.objectContaining({ taken_at: null }));
	});

	it("leaves the taken date empty for a photo without one", async () => {
		const wrapper = mountEdit(photo({ taken_at: null }));
		await wrapper.vm.$nextTick();
		const { taken } = pickers(wrapper);

		expect(taken.props("modelValue")).toBeUndefined();
	});

	describe("v3 tile dates (raw UTC column values)", () => {
		beforeEach(() => {
			setLocalTimeZone("Europe/Paris");
		});

		afterEach(() => {
			resetLocalTimeZone();
		});

		function v3Photo(fields: { id?: string; created_at?: string; taken_at_orig_tz?: string } = {}) {
			return photo({
				id: fields.id,
				created_at: fields.created_at ?? "2024-03-12 10:20:30.000000",
				taken_at: "2023-07-01 13:09:10",
				taken_at_orig_tz: fields.taken_at_orig_tz ?? "America/Chicago",
			});
		}

		it("shows the upload date in the viewer's zone and the taken date in the photo's zone", async () => {
			const wrapper = mountEdit(v3Photo());
			await wrapper.vm.$nextTick();
			const { upload, taken } = pickers(wrapper);

			expect(upload.props("modelValue")?.toString()).toBe("2024-03-12T11:20:30");
			expect(taken.props("modelValue")?.toString()).toBe("2023-07-01T08:09:10");
		});

		it("sends the same instants back, with the offsets of those zones", () => {
			const wrapper = mountEdit(v3Photo());

			save(wrapper);

			expect(PhotoService.update).toHaveBeenCalledWith(
				"p1",
				"album1",
				expect.objectContaining({ upload_date: "2024-03-12T11:20:30+01:00", taken_at: "2023-07-01T08:09:10-05:00" }),
			);
		});

		it("keeps the taken date in UTC when the browser does not know the photo's zone", async () => {
			const wrapper = mountEdit(v3Photo({ taken_at_orig_tz: "Not/AZone" }));
			await wrapper.vm.$nextTick();

			expect(pickers(wrapper).taken.props("modelValue")?.toString()).toBe("2023-07-01T13:09:10");
			save(wrapper);
			expect(PhotoService.update).toHaveBeenCalledWith("p1", "album1", expect.objectContaining({ taken_at: "2023-07-01T13:09:10+00:00" }));
		});

		it("does not keep the previous photo's upload date when the next one cannot be read", async () => {
			const wrapper = mountEdit(v3Photo());
			await wrapper.vm.$nextTick();

			usePhotoStore().photo = v3Photo({ id: "p2", created_at: "not a date" });
			await wrapper.vm.$nextTick();
			save(wrapper);

			expect(pickers(wrapper).upload.props("modelValue")).toBeUndefined();
			expect(PhotoService.update).not.toHaveBeenCalled();
		});
	});
});

describe("v8 PhotoEdit location (Feature 131)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useLycheeStateStore().is_gps_coordinate_display_enabled = true;
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	function picker(wrapper: ReturnType<typeof mountEdit>) {
		return wrapper.findComponent(LocationPicker);
	}

	function titleInput(wrapper: ReturnType<typeof mountEdit>) {
		return wrapper.findAllComponents({ name: "Input" }).find((input) => input.attributes("id") === "title")!;
	}

	function gpsCheckbox(wrapper: ReturnType<typeof mountEdit>) {
		return wrapper.findAllComponents({ name: "Checkbox" }).find((checkbox) => checkbox.attributes("id") === "isGpsModified")!;
	}

	it("shows the current position, disabled while it is not modified", async () => {
		const wrapper = mountEdit(photo());
		await wrapper.vm.$nextTick();

		expect(picker(wrapper).props("modelValue")).toEqual({ latitude: "51.5", longitude: "-0.125", altitude: "35.2" });
		expect(picker(wrapper).props("disabled")).toBe(true);
		expect(gpsCheckbox(wrapper).props("modelValue")).toBe(false);
	});

	it("shows empty fields for a photo without position", async () => {
		const wrapper = mountEdit(photo({ latitude: null, longitude: null, altitude: null }));
		await wrapper.vm.$nextTick();

		expect(picker(wrapper).props("modelValue")).toEqual({ latitude: "", longitude: "", altitude: "" });
	});

	it("enables the fields of a modified position", async () => {
		const wrapper = mountEdit(photo({ is_gps_modified: true }));
		await wrapper.vm.$nextTick();

		expect(gpsCheckbox(wrapper).props("modelValue")).toBe(true);
		expect(picker(wrapper).props("disabled")).toBe(false);
	});

	it("resets the position while it is not modified", () => {
		const wrapper = mountEdit(photo());

		save(wrapper);

		const payload = vi.mocked(PhotoService.update).mock.calls[0][2];
		expect(payload.is_gps_modified).toBe(false);
		expect(payload).not.toHaveProperty("latitude");
	});

	it("sends the typed position once modified", async () => {
		const wrapper = mountEdit(photo());

		gpsCheckbox(wrapper).vm.$emit("update:modelValue", true);
		picker(wrapper).vm.$emit("update:modelValue", { latitude: "48,8584", longitude: "2.2945", altitude: "" });
		await wrapper.vm.$nextTick();
		save(wrapper);

		expect(picker(wrapper).props("disabled")).toBe(false);
		expect(PhotoService.update).toHaveBeenCalledWith(
			"p1",
			"album1",
			expect.objectContaining({ is_gps_modified: true, latitude: 48.8584, longitude: 2.2945, altitude: null }),
		);
	});

	it("sends a removed position as null coordinates", async () => {
		const wrapper = mountEdit(photo({ is_gps_modified: true }));

		picker(wrapper).vm.$emit("update:modelValue", { latitude: "", longitude: "", altitude: "" });
		await wrapper.vm.$nextTick();
		save(wrapper);

		expect(PhotoService.update).toHaveBeenCalledWith(
			"p1",
			"album1",
			expect.objectContaining({ is_gps_modified: true, latitude: null, longitude: null, altitude: null }),
		);
	});

	it("does not save an invalid position", async () => {
		const wrapper = mountEdit(photo({ is_gps_modified: true }));

		picker(wrapper).vm.$emit("update:modelValue", { latitude: "91", longitude: "2.2945", altitude: "" });
		await wrapper.vm.$nextTick();
		save(wrapper);

		expect(PhotoService.update).not.toHaveBeenCalled();
	});

	it("hides the row and leaves the position untouched when coordinates are not shown", () => {
		useLycheeStateStore().is_gps_coordinate_display_enabled = false;
		const wrapper = mountEdit(photo());

		expect(picker(wrapper).exists()).toBe(false);
		save(wrapper);

		const payload = vi.mocked(PhotoService.update).mock.calls[0][2];
		expect(payload).not.toHaveProperty("is_gps_modified");
		expect(payload).not.toHaveProperty("latitude");
	});

	it("hides the row and leaves the position untouched while the photo's details are not merged (Q-131-11)", () => {
		const wrapper = mountEdit(photo({ pending: true, latitude: null, longitude: null, altitude: null }));

		expect(picker(wrapper).exists()).toBe(false);
		save(wrapper);

		const payload = vi.mocked(PhotoService.update).mock.calls[0][2];
		expect(payload).not.toHaveProperty("is_gps_modified");
		expect(payload).not.toHaveProperty("latitude");
	});

	it("loads the details merged into the open photo, so a title-only save keeps an edited position (Q-131-11)", async () => {
		const wrapper = mountEdit(photo({ pending: true, latitude: null, longitude: null, altitude: null }));
		await wrapper.vm.$nextTick();

		// `mergePhotoDetail()` fills the same object: the open photo does not change.
		const open = usePhotoStore().photo!;
		Object.assign(open.precomputed, { latitude: 48.8584, longitude: 2.2945, altitude: null, is_gps_modified: true });
		open.size_variants = MERGED_SIZE_VARIANTS as unknown as typeof open.size_variants;
		await wrapper.vm.$nextTick();

		expect(gpsCheckbox(wrapper).props("modelValue")).toBe(true);
		expect(picker(wrapper).props("modelValue")).toEqual({ latitude: "48.8584", longitude: "2.2945", altitude: "" });
		save(wrapper);

		expect(PhotoService.update).toHaveBeenCalledWith(
			"p1",
			"album1",
			expect.objectContaining({ is_gps_modified: true, latitude: 48.8584, longitude: 2.2945, altitude: null }),
		);
	});

	it("keeps a title typed before the details arrive, and gives the untouched fields the merged values (Q-131-15)", async () => {
		const wrapper = mountEdit(photo({ pending: true, latitude: null, longitude: null, altitude: null }));
		await wrapper.vm.$nextTick();
		titleInput(wrapper).vm.$emit("update:modelValue", "Kyoto by night");
		await wrapper.vm.$nextTick();

		const open = usePhotoStore().photo!;
		open.license = "CC0";
		Object.assign(open.precomputed, { latitude: 48.8584, longitude: 2.2945, altitude: null, is_gps_modified: true });
		open.size_variants = MERGED_SIZE_VARIANTS as unknown as typeof open.size_variants;
		await wrapper.vm.$nextTick();

		expect(titleInput(wrapper).props("modelValue")).toBe("Kyoto by night");
		save(wrapper);

		expect(PhotoService.update).toHaveBeenCalledWith(
			"p1",
			"album1",
			expect.objectContaining({ title: "Kyoto by night", license: "CC0", is_gps_modified: true, latitude: 48.8584, longitude: 2.2945 }),
		);
	});

	it("shows the saved position in the open photo", async () => {
		const saved = photo({ latitude: 48.8584, longitude: 2.2945, altitude: null, is_gps_modified: true });
		vi.mocked(PhotoService.update).mockResolvedValueOnce({ data: saved } as Awaited<ReturnType<typeof PhotoService.update>>);
		const wrapper = mountEdit(photo());

		save(wrapper);
		await new Promise((resolve) => setTimeout(resolve));

		const open = usePhotoStore().photo!;
		expect(open.precomputed).toMatchObject({ latitude: 48.8584, longitude: 2.2945, altitude: null, is_gps_modified: true });
		expect(picker(wrapper).props("modelValue")).toEqual({ latitude: "48.8584", longitude: "2.2945", altitude: "" });
	});
});

describe("v8 PhotoEdit watermark tone (Feature 140, FR-140-13)", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	function toneButtons(wrapper: ReturnType<typeof mountEdit>) {
		return wrapper
			.findAllComponents({ name: "Button" })
			.filter((button) => button.text().startsWith("gallery.photo.edit.watermark_tone_options."));
	}

	function toneButton(wrapper: ReturnType<typeof mountEdit>, tone: App.Enum.WatermarkTone) {
		return toneButtons(wrapper).find((button) => button.text() === `gallery.photo.edit.watermark_tone_options.${tone}`)!;
	}

	it("hides the row and sends no tone while the photo carries none (S-140-20)", () => {
		const wrapper = mountEdit(photo());

		expect(wrapper.text()).not.toContain("gallery.photo.edit.set_watermark");
		expect(toneButtons(wrapper)).toHaveLength(0);
		save(wrapper);

		expect(vi.mocked(PhotoService.update).mock.calls[0][2]).not.toHaveProperty("watermark_tone");
	});

	it("hides the row and sends no tone while the photo's details are not merged", () => {
		const wrapper = mountEdit(photo({ pending: true, watermark_tone: "dark" }));

		expect(toneButtons(wrapper)).toHaveLength(0);
		save(wrapper);

		expect(vi.mocked(PhotoService.update).mock.calls[0][2]).not.toHaveProperty("watermark_tone");
	});

	it("shows the loaded tone pressed and sends none while it is unchanged", async () => {
		const wrapper = mountEdit(photo({ watermark_tone: "dark" }));
		await wrapper.vm.$nextTick();

		expect(wrapper.text()).toContain("gallery.photo.edit.set_watermark");
		expect(toneButtons(wrapper)).toHaveLength(3);
		expect(toneButton(wrapper, "dark").attributes("aria-pressed")).toBe("true");
		expect(toneButton(wrapper, "auto").attributes("aria-pressed")).toBe("false");
		save(wrapper);

		expect(vi.mocked(PhotoService.update).mock.calls[0][2]).not.toHaveProperty("watermark_tone");
	});

	it("sends the tone once changed", async () => {
		const wrapper = mountEdit(photo({ watermark_tone: "auto" }));

		toneButton(wrapper, "light").vm.$emit("click");
		await wrapper.vm.$nextTick();
		save(wrapper);

		expect(toneButton(wrapper, "light").attributes("aria-pressed")).toBe("true");
		expect(PhotoService.update).toHaveBeenCalledWith("p1", "album1", expect.objectContaining({ watermark_tone: "light" }));
	});

	it("takes the re-stamped copies of the response into the open photo (S-140-42)", async () => {
		const restamped = { original: VARIANT, thumb: { url: "https://example.com/p_new_wmk.jpg" } };
		const saved = { ...photo({ watermark_tone: "light" }), size_variants: restamped };
		vi.mocked(PhotoService.update).mockResolvedValueOnce({ data: saved } as Awaited<ReturnType<typeof PhotoService.update>>);
		const wrapper = mountEdit(photo({ watermark_tone: "auto" }));

		toneButton(wrapper, "light").vm.$emit("click");
		await wrapper.vm.$nextTick();
		save(wrapper);
		await new Promise((resolve) => setTimeout(resolve));

		expect(usePhotoStore().photo!.size_variants).toEqual(restamped);
	});

	it("sends none once changed back to the loaded tone", async () => {
		const wrapper = mountEdit(photo({ watermark_tone: "auto" }));

		toneButton(wrapper, "dark").vm.$emit("click");
		toneButton(wrapper, "auto").vm.$emit("click");
		await wrapper.vm.$nextTick();
		save(wrapper);

		expect(vi.mocked(PhotoService.update).mock.calls[0][2]).not.toHaveProperty("watermark_tone");
	});
});
