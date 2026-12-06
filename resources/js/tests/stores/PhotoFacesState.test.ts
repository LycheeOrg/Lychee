/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import PhotoFacesService from "@/services/photo-faces-service";
import { usePhotoFacesStore } from "@/stores/PhotoFacesState";

vi.mock("@/services/photo-faces-service", () => ({ default: { getPhotoFaces: vi.fn() } }));

type Answer = { data: { faces: App.Http.Resources.Models.FaceResource[]; hidden_face_count: number } };

// Each call to the service returns a request the test answers itself.
const answers: Array<(value: Answer) => void> = [];

function face(person_id: string, years: number) {
	return {
		id: `face-${person_id}`,
		person_id,
		person_age: { years, months: null, is_approximate: false },
	} as App.Http.Resources.Models.FaceResource;
}

function answer(index: number, faces: App.Http.Resources.Models.FaceResource[]) {
	answers[index]({ data: { faces, hidden_face_count: 0 } });
}

function ageOf(photo_id: string, person_id: string): number | undefined {
	return usePhotoFacesStore()
		.get(photo_id)
		.faces.find((f) => f.person_id === person_id)?.person_age?.years;
}

// Feature 128: saving a birthdate must not leave ages computed from the previous one.
describe("PhotoFacesState.forgetPerson", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		answers.length = 0;
		vi.mocked(PhotoFacesService.getPhotoFaces).mockReset();
		vi.mocked(PhotoFacesService.getPhotoFaces).mockImplementation(
			() =>
				new Promise((resolve) => {
					answers.push(resolve as (value: Answer) => void);
				}) as never,
		);
	});

	it("drops the cached faces showing the person, and keeps the others", async () => {
		const store = usePhotoFacesStore();
		store.fetch("with-alice");
		store.fetch("with-bob");
		answer(0, [face("alice", 30)]);
		answer(1, [face("bob", 40)]);
		await flushPromises();

		store.forgetPerson("alice");

		expect([...store.cache.keys()]).toEqual(["with-bob"]);
	});

	it("does not cache an answer asked before, which shows the person, and asks again", async () => {
		const store = usePhotoFacesStore();
		store.fetch("p1");

		store.forgetPerson("alice");
		store.fetch("p1");
		expect(PhotoFacesService.getPhotoFaces).toHaveBeenCalledTimes(2);

		answer(1, [face("alice", 31)]);
		await flushPromises();
		answer(0, [face("alice", 30)]);
		await flushPromises();

		expect(ageOf("p1", "alice")).toBe(31);
	});

	it("leaves the cache empty when the answer asked before comes alone", async () => {
		const store = usePhotoFacesStore();
		store.fetch("p1");

		store.forgetPerson("alice");
		answer(0, [face("alice", 30)]);
		await flushPromises();

		expect(store.cache.has("p1")).toBe(false);
	});

	it("caches an answer asked before that does not show the person", async () => {
		const store = usePhotoFacesStore();
		store.fetch("p2");

		store.forgetPerson("alice");
		answer(0, [face("bob", 40)]);
		await flushPromises();

		expect(ageOf("p2", "bob")).toBe(40);
	});

	it("keeps sharing the new request once the old one is answered", async () => {
		const store = usePhotoFacesStore();
		store.fetch("p1");
		store.forgetPerson("alice");
		store.fetch("p1");

		answer(0, [face("alice", 30)]);
		await flushPromises();
		store.fetch("p1");

		expect(PhotoFacesService.getPhotoFaces).toHaveBeenCalledTimes(2);
	});
});
