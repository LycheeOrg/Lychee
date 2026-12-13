/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { type Ref, shallowRef, watch } from "vue";
import { usePhotoStore } from "@/stores/PhotoState";
import { countChannels, type Histogram } from "@/v8/utils/histogram";
import { readPixels } from "@/v8/utils/imagePixels";

/** The longest side the histogram is computed on (Q-132-14 A). */
export const HISTOGRAM_SIZE = 512;

type Photo = App.Http.Resources.Models.PhotoResource;

/** The image the histogram is read from: medium, else small; none for a video. */
function source(photo: Photo): string | null {
	if (photo.precomputed.is_video) {
		return null;
	}
	return photo.size_variants.medium?.url ?? photo.size_variants.small?.url ?? null;
}

/**
 * Feature 132, UI-132-01 (Q-132-12 A): the histogram of the open photo while
 * `enabled`, read in the browser from the image shown; `null` while reading,
 * for videos and when the image cannot be read. Each photo is read once per
 * instance; a result arriving after the user moved on is dropped. A photo
 * whose image URL is not known yet (its v3 details still on their way) is
 * read as soon as the URL arrives.
 */
export function usePhotoHistogram(enabled: Ref<boolean>): Ref<Histogram | null> {
	const photoStore = usePhotoStore();
	const histogram = shallowRef<Histogram | null>(null);
	const cache = new Map<string, Histogram | null>();

	watch(
		[enabled, () => photoStore.photo?.id, () => (photoStore.photo === undefined ? null : source(photoStore.photo))],
		() => {
			const photo = photoStore.photo;
			if (!enabled.value || photo === undefined) {
				return;
			}
			const id = photo.id;
			if (cache.has(id)) {
				histogram.value = cache.get(id) ?? null;
				return;
			}
			const url = source(photo);
			histogram.value = null;
			if (url === null) {
				return;
			}
			readPixels(url, HISTOGRAM_SIZE).then((pixels) => {
				if (photoStore.photo?.id !== id) {
					return;
				}
				const result = pixels === null ? null : countChannels(pixels);
				cache.set(id, result);
				histogram.value = result;
			});
		},
		{ immediate: true },
	);

	return histogram;
}
