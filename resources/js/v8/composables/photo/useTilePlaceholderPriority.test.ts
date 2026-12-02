/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { type EffectScope, effectScope, nextTick, reactive, ref } from "vue";

const route = reactive<{ name: string | undefined; params: Record<string, string> }>({ name: "album", params: { albumId: "album1" } });

vi.mock("vue-router", () => ({ useRoute: () => route }));
vi.mock("@/services/photo-children-v3-service", () => ({ default: { getPlaceholders: () => new Promise(() => undefined) } }));

import { useTilePlaceholderPriority } from "@/v8/composables/photo/useTilePlaceholderPriority";
import { useTilePlaceholdersStore } from "@/stores/TilePlaceholdersState";
import { useUserStore } from "@/stores/UserState";

const scopes: EffectScope[] = [];

function run(fn: () => void): void {
	const scope = effectScope();
	scopes.push(scope);
	scope.run(fn);
}

beforeEach(() => {
	setActivePinia(createPinia());
	route.name = "album";
	route.params = { albumId: "album1" };
});

afterEach(() => {
	scopes.splice(0).forEach((scope) => scope.stop());
});

describe("useTilePlaceholderPriority (FR-124-06, S-124-15)", () => {
	it("reports the rendered range of the route's source right away", () => {
		const store = useTilePlaceholdersStore();
		const prioritize = vi.spyOn(store, "prioritize");

		run(() => useTilePlaceholderPriority(() => [10, 40]));

		expect(prioritize).toHaveBeenCalledExactlyOnceWith("album1", 10, 40);
	});

	it("reports again when the rendered range moves", async () => {
		const store = useTilePlaceholdersStore();
		const prioritize = vi.spyOn(store, "prioritize");
		const range = ref<[number, number]>([0, 30]);

		run(() => useTilePlaceholderPriority(() => range.value));
		range.value = [500, 530];
		await nextTick();

		expect(prioritize).toHaveBeenLastCalledWith("album1", 500, 530);
	});

	it("reports the timeline as its source", () => {
		route.name = "timeline";
		route.params = {};
		const store = useTilePlaceholdersStore();
		const prioritize = vi.spyOn(store, "prioritize");

		run(() => useTilePlaceholderPriority(() => [0, 5]));

		expect(prioritize).toHaveBeenCalledExactlyOnceWith("timeline", 0, 5);
	});

	it("reports nothing on a page without a source, nor without a rendered range", () => {
		const store = useTilePlaceholdersStore();
		const prioritize = vi.spyOn(store, "prioritize");

		route.name = "search";
		run(() => useTilePlaceholderPriority(() => [0, 5]));
		route.name = "album";
		run(() => useTilePlaceholderPriority(() => null));

		expect(prioritize).not.toHaveBeenCalled();
	});

	it("passes the logged-in user to the store as the viewer", async () => {
		const store = useTilePlaceholdersStore();
		const setViewer = vi.spyOn(store, "setViewer");
		run(() => useTilePlaceholderPriority(() => null));
		expect(setViewer).toHaveBeenLastCalledWith(null);

		useUserStore().user = { id: 7 } as App.Http.Resources.Models.UserResource;
		await nextTick();
		expect(setViewer).toHaveBeenLastCalledWith(7);
	});
});
