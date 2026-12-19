/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import PeopleService from "@/services/people-service";
import SelfieClaimModal from "@/v8/components/modals/faceRecog/SelfieClaimModal.vue";

vi.mock("@/services/people-service", () => ({
	default: { claimBySelfie: vi.fn(() => Promise.resolve({ data: { id: "person", name: "Me", photo_count: 3 } })) },
}));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const track = { stop: vi.fn() };
const getUserMedia = vi.fn(() => Promise.resolve({ getTracks: () => [track] }));

const modal = { props: ["open"], template: '<div><slot name="body" /><slot name="footer" /></div>' };
const button = {
	props: ["label", "disabled"],
	emits: ["click"],
	template: '<button :disabled="disabled" @click="$emit(\'click\', $event)">{{ label }}</button>',
};

function mountModal() {
	return mount(SelfieClaimModal, {
		props: { visible: true },
		global: {
			mocks: { $t: (key: string) => key, $tChoice: (key: string) => key },
			stubs: { UModal: modal, Modal: modal, UButton: button, Button: button, UIcon: true, Icon: true },
		},
	});
}

function findButton(wrapper: VueWrapper, label: string) {
	const found = wrapper.findAll("button").find((b) => b.text() === label);
	if (found === undefined) {
		throw new Error(`No button labelled ${label}`);
	}
	return found;
}

async function openCamera(wrapper: VueWrapper) {
	await findButton(wrapper, "dialogs.camera.title").trigger("click");
	await flushPromises();
	wrapper.find("video").element.dispatchEvent(new Event("loadedmetadata"));
	await flushPromises();
}

describe("v8 SelfieClaimModal", () => {
	beforeEach(() => {
		Object.defineProperty(navigator, "mediaDevices", { value: { getUserMedia }, configurable: true });
		HTMLCanvasElement.prototype.getContext = vi.fn(() => ({ drawImage: vi.fn() })) as unknown as typeof HTMLCanvasElement.prototype.getContext;
		HTMLCanvasElement.prototype.toBlob = function (callback: BlobCallback) {
			callback(new Blob(["jpeg"], { type: "image/jpeg" }));
		};
		HTMLCanvasElement.prototype.toDataURL = () => "data:image/jpeg;base64,";
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("takes the picture with the front camera", async () => {
		const wrapper = mountModal();

		await openCamera(wrapper);

		expect(getUserMedia).toHaveBeenCalledWith({ video: { facingMode: "user" }, audio: false });
		expect(wrapper.find("video").exists()).toBe(true);
	});

	it("claims with the picture just taken", async () => {
		const wrapper = mountModal();
		await openCamera(wrapper);

		await findButton(wrapper, "dialogs.camera.capture").trigger("click");
		await flushPromises();
		await findButton(wrapper, "people.claim_by_selfie").trigger("click");
		await flushPromises();

		const sent = vi.mocked(PeopleService.claimBySelfie).mock.calls[0][0];
		expect(sent.type).toBe("image/jpeg");
		expect(sent.name).toMatch(/^selfie_/);
	});

	it("drops the picture on retake", async () => {
		const wrapper = mountModal();
		await openCamera(wrapper);
		await findButton(wrapper, "dialogs.camera.capture").trigger("click");
		await flushPromises();

		await findButton(wrapper, "dialogs.camera.retake").trigger("click");
		await flushPromises();

		expect(wrapper.findAll("button").some((b) => b.text() === "people.claim_by_selfie")).toBe(false);
		expect(getUserMedia).toHaveBeenCalledTimes(2);
	});

	it("turns the camera off once the claim succeeds, even if it was restarted meanwhile", async () => {
		let answer_claim: (value: unknown) => void = () => {};
		vi.mocked(PeopleService.claimBySelfie).mockImplementationOnce(
			() =>
				new Promise((resolve) => {
					answer_claim = resolve as (value: unknown) => void;
				}),
		);
		const wrapper = mountModal();
		await openCamera(wrapper);
		await findButton(wrapper, "dialogs.camera.capture").trigger("click");
		await flushPromises();
		await findButton(wrapper, "people.claim_by_selfie").trigger("click");
		await findButton(wrapper, "dialogs.camera.retake").trigger("click");
		await flushPromises();
		track.stop.mockClear();

		answer_claim({ data: { id: "person", name: "Me", photo_count: 3 } });
		await flushPromises();

		expect(track.stop).toHaveBeenCalled();
		expect(wrapper.find("video").exists()).toBe(false);
	});

	it("turns the camera off when the modal closes", async () => {
		const wrapper = mountModal();
		await openCamera(wrapper);

		await wrapper.setProps({ visible: false });

		expect(track.stop).toHaveBeenCalled();
	});
});
