import { defineStore } from "pinia";
import { ref } from "vue";
import PhotoFacesService from "@/services/photo-faces-service";

export interface FaceData {
	faces: App.Http.Resources.Models.FaceResource[];
	hiddenFaceCount: number;
}

const EMPTY: FaceData = Object.freeze({ faces: [], hiddenFaceCount: 0 });

// A request in flight, and the persons forgotten (forgetPerson) since it was sent: its answer may hold their previous ages.
type PendingRequest = { promise: Promise<FaceData>; forgotten: Set<string> };

function shows(data: FaceData, personId: string): boolean {
	return data.faces.some((f: App.Http.Resources.Models.FaceResource) => f.person_id === personId);
}

export const usePhotoFacesStore = defineStore("photo-faces-store", () => {
	const cache = ref(new Map<string, FaceData>());
	const pending = new Map<string, PendingRequest>();

	function fetch(photoId: string): Promise<FaceData> {
		const cached = cache.value.get(photoId);
		if (cached) return Promise.resolve(cached);

		const inflight = pending.get(photoId);
		if (inflight) return inflight.promise;

		const forgotten = new Set<string>();
		const promise: Promise<FaceData> = PhotoFacesService.getPhotoFaces(photoId)
			.then((response) => {
				const data: FaceData = {
					faces: response.data.faces,
					hiddenFaceCount: response.data.hidden_face_count,
				};
				if (![...forgotten].some((personId) => shows(data, personId))) {
					cache.value.set(photoId, data);
				}
				return data;
			})
			.catch(() => {
				return EMPTY;
			})
			.finally(() => {
				// A newer request for the same photo may have taken this one's place.
				if (pending.get(photoId)?.promise === promise) {
					pending.delete(photoId);
				}
			});

		pending.set(photoId, { promise, forgotten });
		return promise;
	}

	function prefetch(photoId: string): void {
		fetch(photoId);
	}

	function invalidate(photoId: string): Promise<FaceData> {
		cache.value.delete(photoId);
		pending.delete(photoId);
		return fetch(photoId);
	}

	// The ages of this person changed with its birthdate (Feature 128): drop the cached faces of every photo
	// showing them. A request already in flight may answer with the previous ages: it no longer caches faces
	// of this person, and the next read of its photo sends a new request.
	function forgetPerson(personId: string): void {
		for (const [photoId, data] of cache.value) {
			if (shows(data, personId)) {
				cache.value.delete(photoId);
			}
		}
		for (const [photoId, request] of pending) {
			request.forgotten.add(personId);
			pending.delete(photoId);
		}
	}

	function get(photoId: string): FaceData {
		return cache.value.get(photoId) ?? EMPTY;
	}

	function removeFace(photoId: string, faceId: string): void {
		const data = cache.value.get(photoId);
		if (!data) return;
		const idx = data.faces.findIndex((f: App.Http.Resources.Models.FaceResource) => f.id === faceId);
		if (idx !== -1) {
			data.faces.splice(idx, 1);
		}
	}

	return { cache, fetch, prefetch, invalidate, forgetPerson, get, removeFace };
});
