/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import axios from "axios";
import PhotoChildrenV3Service from "@/services/photo-children-v3-service";

// Spy on the real axios so `axios.getUri()` runs its real params serializer:
// the assertions below check the query the backend actually receives.
const get = vi.spyOn(axios, "get");

type SentConfig = { params?: unknown; id?: string; cache?: unknown };

/** Path, decoded query, cache id and cache flag of the `call`-th GET. */
function sent(call: number = 0) {
	const [url, config] = get.mock.calls[call] as [string, SentConfig];
	const uri = new URL(axios.getUri({ url, params: config.params }), "http://localhost");
	return { path: uri.pathname, query: uri.searchParams, id: config.id, cache: config.cache };
}

beforeEach(() => {
	get.mockReset();
	get.mockResolvedValue({ data: {} } as never);
});

describe("PhotoChildrenV3Service.getRatios()", () => {
	it("asks the whole scope without a query, under the plain cache id", async () => {
		await PhotoChildrenV3Service.getRatios("album1");

		const { path, query, id } = sent();
		expect(path).toBe("/api/v3/Albums/album1/Photos");
		expect([...query.keys()]).toEqual([]);
		expect(id).toBe("photo_v3_ratios_album1");
	});

	it("sends sorted bucket ids as a Laravel array, encoded, and folds them into the cache id", async () => {
		await PhotoChildrenV3Service.getRatios("album1", { bucketIds: ["b", "a b", "é/&"] });

		const { query, id } = sent();
		expect(query.getAll("bucket_ids[]")).toEqual(["a b", "b", "é/&"]);
		expect(id).toBe("photo_v3_ratios_album1_buckets_a b,b,é/&");
	});

	it("gives set-equal bucket scopes the same cache id whatever their order", async () => {
		await PhotoChildrenV3Service.getRatios("album1", { bucketIds: ["2024", "2023"] });
		await PhotoChildrenV3Service.getRatios("album1", { bucketIds: ["2023", "2024"] });

		expect(sent(0).id).toBe(sent(1).id);
	});

	it("sends sorted photo ids and folds them into the cache id", async () => {
		await PhotoChildrenV3Service.getRatios("album1", { photoIds: ["p2", "p1"] });

		const { query, id } = sent();
		expect(query.getAll("photo_ids[]")).toEqual(["p1", "p2"]);
		expect(id).toBe("photo_v3_ratios_album1_ids_p1,p2");
	});

	it("sends a limit and folds it into the cache id", async () => {
		await PhotoChildrenV3Service.getRatios("album1", { limit: 5 });

		const { query, id } = sent();
		expect(query.get("limit")).toBe("5");
		expect(id).toBe("photo_v3_ratios_album1_limit_5");
	});
});

describe("PhotoChildrenV3Service.getDetails()", () => {
	it("sends one encoded bucket id and folds it into the cache id", async () => {
		await PhotoChildrenV3Service.getDetails("album1", { bucketId: "a b" });

		const { path, query, id } = sent();
		expect(path).toBe("/api/v3/Albums/album1/Photos/details");
		expect(query.get("bucket_id")).toBe("a b");
		expect(id).toBe("photo_v3_details_album1_bucket_a b");
	});

	it("sends sorted photo ids and folds them into the cache id", async () => {
		await PhotoChildrenV3Service.getDetails("album1", { photoIds: ["p2", "p1"] });

		const { query, id } = sent();
		expect(query.getAll("photo_ids[]")).toEqual(["p1", "p2"]);
		expect(id).toBe("photo_v3_details_album1_ids_p1,p2");
	});
});

describe("PhotoChildrenV3Service.getUrls()", () => {
	it("sends the photo ids in order and the density, uncached", async () => {
		await PhotoChildrenV3Service.getUrls("album1", ["p2", "p1"], 2);

		const { path, query, cache } = sent();
		expect(path).toBe("/api/v3/Albums/album1/Photos/urls");
		expect(query.getAll("photo_ids[]")).toEqual(["p2", "p1"]);
		expect(query.get("density")).toBe("2");
		expect(cache).toBe(false);
	});
});

describe("PhotoChildrenV3Service.getPlaceholders()", () => {
	it("asks the whole album without a query, uncached", async () => {
		await PhotoChildrenV3Service.getPlaceholders("album1");

		const { path, query, cache } = sent();
		expect(path).toBe("/api/v3/Albums/album1/Photos/placeholders");
		expect([...query.keys()]).toEqual([]);
		expect(cache).toBe(false);
	});

	it("sends an offset/limit slice", async () => {
		await PhotoChildrenV3Service.getPlaceholders("album1", { offset: 1000, limit: 1000 });

		const { query } = sent();
		expect(query.get("offset")).toBe("1000");
		expect(query.get("limit")).toBe("1000");
		expect(query.getAll("bucket_ids[]")).toEqual([]);
	});

	it("asks the first slice at offset 0 (the server's default when absent)", async () => {
		await PhotoChildrenV3Service.getPlaceholders("album1", { offset: 0, limit: 1000 });

		const { query } = sent();
		expect(query.get("offset") ?? "0").toBe("0");
		expect(query.get("limit")).toBe("1000");
	});

	it("sends bucket ids as a Laravel array", async () => {
		await PhotoChildrenV3Service.getPlaceholders("album1", { bucketIds: ["2024", "a b"] });

		expect(sent().query.getAll("bucket_ids[]")).toEqual(["2024", "a b"]);
	});
});
