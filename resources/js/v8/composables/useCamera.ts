/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { onScopeDispose, ref } from "vue";
import { trans } from "laravel-vue-i18n";

/**
 * Live camera preview and still capture. Bind `videoEl` and `canvasEl` as
 * template refs. The camera is turned off when the owning component goes away.
 *
 * @param facing_mode "user" for the front camera (selfies), "environment" for the rear one.
 */
export function useCamera(facing_mode: "user" | "environment") {
	const videoEl = ref<HTMLVideoElement | null>(null);
	const canvasEl = ref<HTMLCanvasElement | null>(null);
	const cameraReady = ref(false);
	const cameraLoading = ref(false);
	const capturedBlob = ref<Blob | null>(null);
	const capturedDataUrl = ref<string>("");
	const errorMessage = ref<string>("");

	let stream: MediaStream | null = null;
	let cameraToken = 0;

	function startCamera() {
		errorMessage.value = "";
		cameraReady.value = false;
		cameraLoading.value = true;
		capturedBlob.value = null;
		capturedDataUrl.value = "";

		if (!navigator.mediaDevices?.getUserMedia) {
			cameraLoading.value = false;
			errorMessage.value = trans("dialogs.camera.secure_connection_required");
			return;
		}

		const token = ++cameraToken;

		navigator.mediaDevices
			.getUserMedia({ video: { facingMode: facing_mode }, audio: false })
			.then(function (s) {
				if (token !== cameraToken) {
					s.getTracks().forEach(function (t) {
						t.stop();
					});
					return;
				}
				stream = s;
				if (videoEl.value) {
					videoEl.value.srcObject = s;
					videoEl.value.onloadedmetadata = function () {
						cameraLoading.value = false;
						cameraReady.value = true;
					};
				}
			})
			.catch(function (e: Error) {
				if (token !== cameraToken) return;
				cameraLoading.value = false;
				errorMessage.value = e.message ?? trans("dialogs.camera.secure_connection_required");
			});
	}

	function stopStream() {
		// A request still pending must not turn the camera back on.
		cameraToken++;
		if (stream) {
			stream.getTracks().forEach(function (t) {
				t.stop();
			});
			stream = null;
		}
		cameraReady.value = false;
		cameraLoading.value = false;
	}

	function stopCamera() {
		stopStream();
		capturedBlob.value = null;
		capturedDataUrl.value = "";
		errorMessage.value = "";
	}

	/** Takes a still of the preview and turns the camera off. */
	function capture(): Promise<void> {
		return new Promise(function (resolve) {
			if (!videoEl.value || !canvasEl.value) {
				resolve();
				return;
			}

			const video = videoEl.value;
			const canvas = canvasEl.value;
			// A capture that ends after the camera was closed or restarted belongs to the old session.
			const token = cameraToken;
			canvas.width = video.videoWidth;
			canvas.height = video.videoHeight;
			canvas.getContext("2d")?.drawImage(video, 0, 0);

			canvas.toBlob(
				function (blob) {
					if (blob && token === cameraToken) {
						capturedBlob.value = blob;
						capturedDataUrl.value = canvas.toDataURL("image/jpeg");
						stopStream();
					}
					resolve();
				},
				"image/jpeg",
				0.92,
			);
		});
	}

	function retake() {
		capturedBlob.value = null;
		capturedDataUrl.value = "";
		startCamera();
	}

	/** The capture as a JPEG file named `<prefix>_<timestamp>.jpg`, if there is one. */
	function capturedFile(prefix: string): File | undefined {
		if (!capturedBlob.value) {
			return undefined;
		}
		const filename = `${prefix}_${new Date().toISOString().replace(/[:.]/g, "-")}.jpg`;
		return new File([capturedBlob.value], filename, { type: "image/jpeg" });
	}

	onScopeDispose(stopCamera);

	return {
		videoEl,
		canvasEl,
		cameraReady,
		cameraLoading,
		capturedBlob,
		capturedDataUrl,
		errorMessage,
		startCamera,
		stopCamera,
		capture,
		retake,
		capturedFile,
	};
}
