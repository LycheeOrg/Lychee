/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import LightroomService from "@/services/lightroom-service";
import { LIGHTROOM_EDITS_KEPT, useLightroomEditsStore } from "@/stores/LightroomEditsState";
import { useUserStore } from "@/stores/UserState";

vi.mock("@/services/lightroom-service", () => ({ default: { get: vi.fn(), presetUrl: vi.fn() } }));

type Response = App.Http.Resources.Lightroom.LightroomEditResponse;

// Each call to the service returns a request the test settles itself.
const requests: Array<{ resolve: (value: { data: Response }) => void; reject: (reason: unknown) => void }> = [];

function reply(index: number, can_export_preset = false) {
	requests[index].resolve({ data: { edit: null, can_export_preset } });
}

/** Feature 132, FR-132-13, S-132-38: the edits kept per user, album and photo. */
describe("LightroomEditsState", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		requests.length = 0;
		vi.mocked(LightroomService.get).mockReset();
		vi.mocked(LightroomService.get).mockImplementation(() => new Promise((resolve, reject) => requests.push({ resolve, reject })) as never);
	});

	it("knows nothing of a photo it was never asked for", () => {
		expect(useLightroomEditsStore().get("album", "photo")).toBeUndefined();
	});

	it("is loading until the server replies, then keeps the reply", async () => {
		const store = useLightroomEditsStore();

		store.load("album", "photo");
		expect(store.get("album", "photo")).toEqual({ status: "loading" });

		reply(0, true);
		await flushPromises();
		expect(store.get("album", "photo")).toEqual({ status: "loaded", response: { edit: null, can_export_preset: true } });
		expect(LightroomService.get).toHaveBeenCalledWith("album", "photo", false);
	});

	it("asks for the photo shown with its errors reported, and for the photos ahead silently", () => {
		const store = useLightroomEditsStore();

		store.load("album", "photo");
		store.prefetch("album", ["next"]);

		expect(vi.mocked(LightroomService.get).mock.calls).toEqual([
			["album", "photo", false],
			["album", "next", true],
		]);
	});

	it("asks the server once for a photo loading or loaded", async () => {
		const store = useLightroomEditsStore();

		store.load("album", "photo");
		store.load("album", "photo");
		reply(0);
		await flushPromises();
		store.load("album", "photo");

		expect(LightroomService.get).toHaveBeenCalledTimes(1);
	});

	it("marks a failed request, and asks again on the next load", async () => {
		const store = useLightroomEditsStore();

		store.load("album", "photo");
		requests[0].reject(new Error("down"));
		await flushPromises();
		expect(store.get("album", "photo")).toEqual({ status: "failed" });

		store.load("album", "photo");
		expect(store.get("album", "photo")).toEqual({ status: "loading" });
		expect(LightroomService.get).toHaveBeenCalledTimes(2);
	});

	it("loads ahead only the photos it knows nothing of, a failed one included", async () => {
		const store = useLightroomEditsStore();
		store.load("album", "loaded");
		reply(0);
		store.load("album", "failed");
		requests[1].reject(new Error("down"));
		await flushPromises();
		store.load("album", "loading");

		store.prefetch("album", ["loaded", "failed", "loading", "new"]);

		expect(vi.mocked(LightroomService.get).mock.calls.slice(3)).toEqual([["album", "new", true]]);
	});

	it("keeps the edit per album: the same photo in another album is asked again", () => {
		const store = useLightroomEditsStore();

		store.load("album", "photo");
		store.load("other", "photo");

		expect(LightroomService.get).toHaveBeenCalledTimes(2);
		expect(store.get("other", "photo")).toEqual({ status: "loading" });
	});

	it("keeps the edit per user: after a login the photo is asked again", async () => {
		const store = useLightroomEditsStore();
		store.load("album", "photo");
		reply(0);
		await flushPromises();

		useUserStore().user = { id: 7 } as App.Http.Resources.Models.UserResource;

		expect(store.get("album", "photo")).toBeUndefined();
		store.load("album", "photo");
		expect(LightroomService.get).toHaveBeenCalledTimes(2);
	});

	it(`keeps the ${LIGHTROOM_EDITS_KEPT} most recent photos and forgets the oldest`, () => {
		const store = useLightroomEditsStore();

		for (let i = 0; i <= LIGHTROOM_EDITS_KEPT; i++) {
			store.load("album", `p${i}`);
		}

		expect(store.get("album", "p0")).toBeUndefined();
		expect(store.get("album", "p1")).toEqual({ status: "loading" });
		expect(store.get("album", `p${LIGHTROOM_EDITS_KEPT}`)).toEqual({ status: "loading" });
	});

	it("keeps the reply of a photo forgotten while it was loading, and still keeps no more than the limit", async () => {
		const store = useLightroomEditsStore();
		for (let i = 0; i <= LIGHTROOM_EDITS_KEPT; i++) {
			store.load("album", `p${i}`);
		}

		reply(0);
		await flushPromises();

		expect(store.get("album", "p0")).toEqual({ status: "loaded", response: { edit: null, can_export_preset: false } });
		expect(store.get("album", "p1")).toBeUndefined();
	});
});
