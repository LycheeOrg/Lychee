/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import type { PhotoDetailResource } from "@/services/photo-children-v3-service";
import { mergePhotoDetail, type AdaptedPhotoTile } from "@/v8/utils/adaptPhotoTile";

/** Feature 132, FR-132-18: the details tier tells which photos have a Lightroom edit. */

function photo(): AdaptedPhotoTile {
	return { id: "p1", rating: null, precomputed: {}, preformatted: {}, has_lightroom_edit: false } as unknown as AdaptedPhotoTile;
}

function detail(extra: Partial<PhotoDetailResource> = {}): PhotoDetailResource {
	const one = <T>(value: T) => [value];
	return {
		ids: one("p1"),
		descriptions: one(""),
		preformatted_descriptions: one(""),
		tags: one([]),
		rating_avgs: one(null),
		licenses: one("none"),
		owner_ids: one(1),
		nsfw_statuses: one(null),
		checksums: one("c"),
		original_checksums: one("c"),
		updated_ats: one(""),
		live_photo_checksums: one(null),
		live_photo_content_ids: one(null),
		live_photo_urls: one(null),
		panoramas: one(null),
		face_counts: one(0),
		is_camera_dates: one(false),
		is_taken_at_modifieds: one(false),
		palette: one(null),
		size_variants: one(null),
		statistics: one(null),
		...extra,
	} as unknown as PhotoDetailResource;
}

describe("mergePhotoDetail and Lightroom edits (FR-132-18)", () => {
	it("copies the flag of the photo", () => {
		const p = photo();
		mergePhotoDetail(p, detail({ has_lightroom_edits: [true] }), 0);
		expect(p.has_lightroom_edit).toBe(true);
	});

	it("reads false as no edit", () => {
		const p = photo();
		p.has_lightroom_edit = true;
		mergePhotoDetail(p, detail({ has_lightroom_edits: [false] }), 0);
		expect(p.has_lightroom_edit).toBe(false);
	});
});

describe("mergePhotoDetail and Content Credentials (Feature 138, FR-138-12)", () => {
	it("copies the flag of the photo", () => {
		const p = photo();
		mergePhotoDetail(p, detail({ has_c2pa: [true] }), 0);
		expect(p.has_c2pa).toBe(true);
	});

	it("reads false as no credentials", () => {
		const p = photo();
		p.has_c2pa = true;
		mergePhotoDetail(p, detail({ has_c2pa: [false] }), 0);
		expect(p.has_c2pa).toBe(false);
	});

	it("reads a tier without the flag as no credentials", () => {
		// A cached tier written before the feature.
		const p = photo();
		p.has_c2pa = true;
		mergePhotoDetail(p, detail(), 0);
		expect(p.has_c2pa).toBe(false);
	});
});
