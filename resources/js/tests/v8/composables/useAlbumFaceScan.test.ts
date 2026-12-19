/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import FaceDetectionService from "@/services/face-detection-service";
import { useAlbumFaceScan } from "@/v8/composables/useAlbumFaceScan";

const add = vi.fn();
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add }) }));
vi.mock("@/services/face-detection-service", () => ({ default: { scanAlbum: vi.fn() } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

describe("useAlbumFaceScan", () => {
	afterEach(() => {
		vi.clearAllMocks();
	});

	it("scans the album and confirms it", async () => {
		vi.mocked(FaceDetectionService.scanAlbum).mockResolvedValue({} as never);

		await useAlbumFaceScan().scanAlbumFaces("album-1");

		expect(FaceDetectionService.scanAlbum).toHaveBeenCalledWith("album-1");
		expect(add).toHaveBeenCalledWith(expect.objectContaining({ severity: "success", detail: "people.scan_success" }));
	});

	it("shows the server's reason when the scan is refused", async () => {
		vi.mocked(FaceDetectionService.scanAlbum).mockRejectedValue({ response: { data: { message: "Service unavailable" } } });

		await useAlbumFaceScan().scanAlbumFaces("album-1");

		expect(add).toHaveBeenCalledWith(expect.objectContaining({ severity: "error", detail: "Service unavailable" }));
	});
});
