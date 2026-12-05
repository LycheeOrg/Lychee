/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { effectScope, type EffectScope } from "vue";
import { flushPromises } from "@vue/test-utils";
import { useCamera } from "@/v8/composables/useCamera";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const track = { stop: vi.fn() };
const getUserMedia = vi.fn(() => Promise.resolve({ getTracks: () => [track] }));

let scope: EffectScope;

function setup(facing_mode: "user" | "environment") {
	scope = effectScope();
	const camera = scope.run(() => useCamera(facing_mode))!;
	camera.videoEl.value = document.createElement("video");
	camera.canvasEl.value = document.createElement("canvas");
	return camera;
}

describe("v8 useCamera", () => {
	beforeEach(() => {
		Object.defineProperty(navigator, "mediaDevices", { value: { getUserMedia }, configurable: true });
		HTMLCanvasElement.prototype.getContext = vi.fn(() => ({ drawImage: vi.fn() })) as unknown as typeof HTMLCanvasElement.prototype.getContext;
		HTMLCanvasElement.prototype.toBlob = function (callback: BlobCallback) {
			callback(new Blob(["jpeg"], { type: "image/jpeg" }));
		};
		HTMLCanvasElement.prototype.toDataURL = () => "data:image/jpeg;base64,";
	});

	afterEach(() => {
		scope.stop();
		vi.clearAllMocks();
	});

	it("asks for the camera facing the requested way", async () => {
		const camera = setup("user");

		camera.startCamera();
		await flushPromises();

		expect(getUserMedia).toHaveBeenCalledWith({ video: { facingMode: "user" }, audio: false });
	});

	it("explains that a secure connection is needed when the browser offers no camera", () => {
		Object.defineProperty(navigator, "mediaDevices", { value: undefined, configurable: true });
		const camera = setup("environment");

		camera.startCamera();

		expect(camera.errorMessage.value).toBe("dialogs.camera.secure_connection_required");
		expect(camera.cameraLoading.value).toBe(false);
	});

	it("turns the camera off when stopped", async () => {
		const camera = setup("user");
		camera.startCamera();
		await flushPromises();

		camera.stopCamera();

		expect(track.stop).toHaveBeenCalled();
	});

	it("turns the camera off when its owner goes away", async () => {
		const camera = setup("user");
		camera.startCamera();
		await flushPromises();

		scope.stop();

		expect(track.stop).toHaveBeenCalled();
	});

	it("gives the capture as a named JPEG file and frees the camera", async () => {
		const camera = setup("user");
		camera.startCamera();
		await flushPromises();

		await camera.capture();
		const file = camera.capturedFile("selfie");

		expect(file?.type).toBe("image/jpeg");
		expect(file?.name).toMatch(/^selfie_.+\.jpg$/);
		expect(track.stop).toHaveBeenCalled();
	});

	it("ignores a capture that finishes after the camera was closed and reopened", async () => {
		let finish_capture: BlobCallback = () => {};
		HTMLCanvasElement.prototype.toBlob = function (callback: BlobCallback) {
			finish_capture = callback;
		};
		const reopened_track = { stop: vi.fn() };
		const camera = setup("user");
		camera.startCamera();
		await flushPromises();

		const capturing = camera.capture();
		camera.stopCamera();
		getUserMedia.mockResolvedValueOnce({ getTracks: () => [reopened_track] });
		camera.startCamera();
		await flushPromises();
		finish_capture(new Blob(["stale"], { type: "image/jpeg" }));
		await capturing;

		expect(camera.capturedBlob.value).toBeNull();
		expect(reopened_track.stop).not.toHaveBeenCalled();
	});

	it("gives no file before anything is captured", () => {
		const camera = setup("user");

		expect(camera.capturedFile("selfie")).toBeUndefined();
	});
});
