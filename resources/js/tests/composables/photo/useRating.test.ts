/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";

const { setRating } = vi.hoisted(() => ({
	setRating: vi.fn(() => Promise.resolve({ data: { rating: { rating_user: 3, rating_avg: 3, rating_count: 1 } } })),
}));

vi.mock("@/services/photo-service", () => ({ default: { setRating } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

import { useRating } from "@/composables/photo/useRating";
import { usePhotoStore } from "@/stores/PhotoState";
import { useUserStore } from "@/stores/UserState";

/**
 * Feature 129, FR-129-12, Q-129-45: the rating write tells whether it was
 * saved, so a rating key with Caps Lock on moves on only after a success.
 */
function rating() {
	return useRating(usePhotoStore(), { add: vi.fn() }, useUserStore());
}

beforeEach(() => {
	setActivePinia(createPinia());
	setRating.mockClear();
	useUserStore().user = { id: 1 } as App.Http.Resources.Models.UserResource;
	usePhotoStore().photo = {
		id: "p1",
		rating: { rating_user: 0, rating_avg: 0, rating_count: 0 },
	} as unknown as App.Http.Resources.Models.PhotoResource;
});

describe("useRating().handleRatingClick", () => {
	it("resolves true once the rating is saved", async () => {
		await expect(rating().handleRatingClick("p1", 3)).resolves.toBe(true);
		expect(setRating).toHaveBeenCalledWith("p1", 3);
	});

	it("resolves false when the server refuses", async () => {
		setRating.mockImplementationOnce(() => Promise.reject({ response: { status: 403 } }));

		await expect(rating().handleRatingClick("p1", 3)).resolves.toBe(false);
	});

	it("resolves false when nothing is sent", async () => {
		useUserStore().user = undefined;

		await expect(rating().handleRatingClick("p1", 3)).resolves.toBe(false);
		expect(setRating).not.toHaveBeenCalled();
	});
});
