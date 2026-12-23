/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import UploadingLine from "@/v8/components/forms/upload/UploadingLine.vue";
import UploadService from "@/services/upload-service";

/**
 * Feature 134 (FR-134-09, UI-134-01, Q-134-12 A, S-134-32): on a `sync` queue
 * the last chunk's answer tells the upload's outcome; a file that became a
 * new version of a photo reads "New version" instead of "Finished".
 */
vi.mock("@/services/upload-service", () => ({ default: { upload: vi.fn() } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

const FILE = new File(["bytes"], "IMG_1.jpg", { type: "image/jpeg" });

let wrapper: VueWrapper | undefined;

function answersLastChunk(status: App.Enum.UploadStatus | null) {
	vi.mocked(UploadService.upload).mockResolvedValue({
		data: {
			file_name: "IMG_1.jpg",
			extension: ".jpg",
			uuid_name: "u.jpg",
			stage: "done",
			chunk_number: 1,
			total_chunks: 1,
			expected_id: "e1",
			title: null,
			description: null,
			status,
		},
	} as never);
}

function mountLine(status: "uploading" | "done", message: string | undefined = undefined) {
	wrapper = mount(UploadingLine, {
		props: { uid: "u1", albumId: "a1", file: FILE, chunkSize: 1024, status, index: 3, applyWatermark: false, message },
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { UIcon: true, Icon: true, UProgress: true, Progress: true },
		},
	});
	return wrapper;
}

beforeEach(() => {
	vi.mocked(UploadService.upload).mockReset();
});

afterEach(() => {
	wrapper?.unmount();
	wrapper = undefined;
});

describe("UploadingLine outcome (Feature 134)", () => {
	it("reads New version when the file became a version, and tells the panel so it keeps the label", async () => {
		answersLastChunk("versioned");
		const line = mountLine("uploading");
		await flushPromises();

		expect(line.text()).toContain("dialogs.upload.new_version");
		expect(line.text()).not.toContain("dialogs.upload.finished");
		expect(line.emitted("upload:completed")).toEqual([[3, "done", "dialogs.upload.new_version"]]);
	});

	it("reads Finished for any other outcome, or none known yet", async () => {
		answersLastChunk("completed");
		const line = mountLine("uploading");
		await flushPromises();
		expect(line.text()).toContain("dialogs.upload.finished");
		expect(line.emitted("upload:completed")).toEqual([[3, "done", undefined]]);
		line.unmount();

		answersLastChunk(null);
		const queued = mountLine("uploading");
		await flushPromises();
		expect(queued.text()).toContain("dialogs.upload.finished");
	});

	it("keeps the label for a row drawn again after its upload (Feature 087)", () => {
		const line = mountLine("done", "dialogs.upload.new_version");

		expect(line.text()).toContain("dialogs.upload.new_version");
		expect(UploadService.upload).not.toHaveBeenCalled();
	});
});
