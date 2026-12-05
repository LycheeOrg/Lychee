/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { type EffectScope, effectScope, nextTick, ref } from "vue";

vi.mock("@/services/photo-children-v3-service", () => ({ default: { getPlaceholders: () => new Promise(() => undefined) } }));

import { useTilePlaceholder } from "@/v8/composables/photo/useTilePlaceholder";
import { useTilePlaceholdersStore } from "@/stores/TilePlaceholdersState";

const scopes: EffectScope[] = [];

function run<T>(fn: () => T): T {
	const scope = effectScope();
	scopes.push(scope);
	return scope.run(fn) as T;
}

beforeEach(() => {
	setActivePinia(createPinia());
});

afterEach(() => {
	scopes.splice(0).forEach((scope) => scope.stop());
});

describe("useTilePlaceholder (FR-124-09)", () => {
	it("has nothing to show while the photo's placeholder is unknown (UI-124-02)", () => {
		const tile = run(() => useTilePlaceholder(() => "p1"));

		expect(tile.placeholderSrc.value).toBeUndefined();
		expect(tile.hasPlaceholder.value).toBe(false);
		expect(tile.isPlaceholderVisible.value).toBe(false);
	});

	it("shows the placeholder as soon as the store knows it (S-124-08)", () => {
		const tile = run(() => useTilePlaceholder(() => "p1"));
		useTilePlaceholdersStore().placeholders.set("p1", "AAAA");

		expect(tile.placeholderSrc.value).toBe("data:image/webp;base64,AAAA");
		expect(tile.isPlaceholderVisible.value).toBe(true);
	});

	it("hides it once the image has settled (S-124-09)", () => {
		useTilePlaceholdersStore().placeholders.set("p1", "AAAA");
		const tile = run(() => useTilePlaceholder(() => "p1"));

		tile.settle();
		expect(tile.isPlaceholderVisible.value).toBe(false);
	});

	it("shows it again for the next photo of a reused tile", async () => {
		const store = useTilePlaceholdersStore();
		store.placeholders.set("p1", "AAAA");
		store.placeholders.set("p2", "BBBB");
		const id = ref("p1");
		const tile = run(() => useTilePlaceholder(() => id.value));

		tile.settle();
		id.value = "p2";
		await nextTick();
		expect(tile.isPlaceholderVisible.value).toBe(true);
		expect(tile.placeholderSrc.value).toBe("data:image/webp;base64,BBBB");
	});
});
