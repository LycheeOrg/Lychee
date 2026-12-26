/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { type Component } from "vue";
import AlbumService from "@/services/album-service";
import SharingService from "@/services/sharing-service";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import AlbumCreateDialog from "@/v8/components/forms/album/AlbumCreateDialog.vue";
import AlbumCreateTagDialog from "@/v8/components/forms/album/AlbumCreateTagDialog.vue";
import AlbumCreatePersonDialog from "@/v8/components/forms/album/AlbumCreatePersonDialog.vue";
import AlbumCreateShareDialog from "@/v8/components/forms/album/AlbumCreateShareDialog.vue";

/**
 * The album creation and share dialogs send one request per submission:
 * while it runs, more clicks on the submit button (or Enter) do nothing,
 * and the button shows it is busy. A failed request lets the user retry.
 */
vi.mock("@/services/album-service", () => ({
	default: {
		createAlbum: vi.fn(),
		createTag: vi.fn(),
		createPerson: vi.fn(),
		clearCache: vi.fn(),
		clearAlbums: vi.fn(),
	},
}));
vi.mock("@/services/sharing-service", () => ({ default: { add: vi.fn() } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("@/composables/useGlobalRights", async () => {
	const { ref } = await import("vue");
	return { useGlobalRights: () => ({ rights: ref(undefined) }) };
});
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("vue-router", () => ({ useRouter: () => ({ push: vi.fn(), currentRoute: { value: { params: {} } } }) }));

type Deferred<T> = { promise: Promise<T>; resolve: (value: T) => void; reject: (reason: unknown) => void };

// The Enter listener of a dialog lives on `window`: unmount every dialog after its test.
enableAutoUnmount(afterEach);

function deferred<T>(): Deferred<T> {
	let resolve!: (value: T) => void;
	let reject!: (reason: unknown) => void;
	const promise = new Promise<T>((res, rej) => {
		resolve = res;
		reject = rej;
	});
	return { promise, resolve, reject };
}

const passthrough = { template: "<div><slot /></div>" };
const modal = { template: '<div><slot name="body" /><slot name="footer" /></div>' };
const input = {
	props: ["modelValue"],
	emits: ["update:modelValue"],
	template: '<input data-title :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
};
// Clicks always reach the dialog, so the guard of its submit handler is what is tested.
const button = {
	props: ["loading", "disabled"],
	emits: ["click"],
	template: '<button :data-loading="String(!!loading)" :data-disabled="String(!!disabled)" @click="$emit(\'click\')"><slot /></button>',
};
const tagsInput = { emits: ["update:modelValue"], template: "<a data-tags @click=\"$emit('update:modelValue', ['sea'])\" />" };
const personsInput = { emits: ["update:modelValue"], template: "<a data-persons @click=\"$emit('update:modelValue', [{ id: 'p1' }])\" />" };
const searchTargetUser = {
	emits: ["selected"],
	template: "<a data-user @click=\"$emit('selected', { id: 2, name: 'bob', type: 'user' })\" />",
};

// Nuxt UI components resolve without their `U` prefix, so both names are stubbed.
const nuxtStubs = Object.fromEntries(
	Object.entries({
		Modal: modal,
		FormField: passthrough,
		Input: input,
		Button: button,
		Switch: true,
		Checkbox: true,
		Tooltip: passthrough,
		Icon: true,
	}).flatMap(([name, stub]) => [
		[name, stub],
		[`U${name}`, stub],
	]),
);

function mountDialog(component: Component, props: Record<string, unknown> = {}) {
	return mount(component, {
		props,
		attachTo: document.body,
		global: {
			mocks: { $t: (key: string) => key },
			stubs: { ...nuxtStubs, TagsInput: tagsInput, PersonsInput: personsInput, SearchTargetUser: searchTargetUser },
		},
	});
}

function submitButton(wrapper: VueWrapper) {
	return wrapper.findAll("button").at(-1)!;
}

async function clickSubmitTwice(wrapper: VueWrapper) {
	await submitButton(wrapper).trigger("click");
	await submitButton(wrapper).trigger("click");
}

describe("v8 album creation dialogs", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		vi.clearAllMocks();
	});

	describe("AlbumCreateDialog", () => {
		async function openFilled() {
			useTogglablesStateStore().is_create_album_visible = true;
			const wrapper = mountDialog(AlbumCreateDialog);
			await wrapper.find("[data-title]").setValue("Trip");
			return wrapper;
		}

		it("sends one request when Create is clicked twice", async () => {
			const request = deferred<{ data: string }>();
			vi.mocked(AlbumService.createAlbum).mockReturnValue(request.promise as never);
			const wrapper = await openFilled();

			await clickSubmitTwice(wrapper);

			expect(AlbumService.createAlbum).toHaveBeenCalledTimes(1);
			expect(submitButton(wrapper).attributes("data-loading")).toBe("true");
			expect(submitButton(wrapper).attributes("data-disabled")).toBe("true");

			request.resolve({ data: "new-album" });
			await flushPromises();
		});

		it("ignores Enter while the request runs", async () => {
			const request = deferred<{ data: string }>();
			vi.mocked(AlbumService.createAlbum).mockReturnValue(request.promise as never);
			const wrapper = await openFilled();

			await submitButton(wrapper).trigger("click");
			window.dispatchEvent(new KeyboardEvent("keypress", { key: "Enter" }));
			window.dispatchEvent(new KeyboardEvent("keypress", { key: "Enter" }));

			expect(AlbumService.createAlbum).toHaveBeenCalledTimes(1);

			request.resolve({ data: "new-album" });
			await flushPromises();
		});

		it("lets the user retry after a failed request", async () => {
			const request = deferred<{ data: string }>();
			vi.mocked(AlbumService.createAlbum).mockReturnValue(request.promise as never);
			const wrapper = await openFilled();

			await submitButton(wrapper).trigger("click");
			request.reject(new Error("timeout"));
			await flushPromises();

			expect(submitButton(wrapper).attributes("data-loading")).toBe("false");
			await submitButton(wrapper).trigger("click");
			expect(AlbumService.createAlbum).toHaveBeenCalledTimes(2);
			await flushPromises();
		});
	});

	it("AlbumCreateTagDialog sends one request when Create is clicked twice", async () => {
		const request = deferred<{ data: string }>();
		vi.mocked(AlbumService.createTag).mockReturnValue(request.promise as never);
		const wrapper = mountDialog(AlbumCreateTagDialog);
		await wrapper.find("[data-title]").setValue("Sea");
		await wrapper.find("[data-tags]").trigger("click");

		await clickSubmitTwice(wrapper);

		expect(AlbumService.createTag).toHaveBeenCalledTimes(1);
		expect(submitButton(wrapper).attributes("data-loading")).toBe("true");

		request.resolve({ data: "new-tag-album" });
		await flushPromises();
		expect(submitButton(wrapper).attributes("data-loading")).toBe("false");
	});

	it("AlbumCreatePersonDialog sends one request when Create is clicked twice", async () => {
		const request = deferred<{ data: string }>();
		vi.mocked(AlbumService.createPerson).mockReturnValue(request.promise as never);
		const wrapper = mountDialog(AlbumCreatePersonDialog);
		await wrapper.find("[data-title]").setValue("Alice");
		await wrapper.find("[data-persons]").trigger("click");

		await clickSubmitTwice(wrapper);

		expect(AlbumService.createPerson).toHaveBeenCalledTimes(1);
		expect(submitButton(wrapper).attributes("data-loading")).toBe("true");

		request.resolve({ data: "new-person-album" });
		await flushPromises();
		expect(submitButton(wrapper).attributes("data-loading")).toBe("false");
	});

	it("AlbumCreateShareDialog sends one request when Share is clicked twice", async () => {
		const request = deferred<void>();
		vi.mocked(SharingService.add).mockReturnValue(request.promise as never);
		const wrapper = mountDialog(AlbumCreateShareDialog, { album: { id: "a1" }, open: true });
		await wrapper.find("[data-user]").trigger("click");

		await clickSubmitTwice(wrapper);

		expect(SharingService.add).toHaveBeenCalledTimes(1);
		expect(submitButton(wrapper).attributes("data-loading")).toBe("true");

		request.resolve();
		await flushPromises();
		expect(submitButton(wrapper).attributes("data-loading")).toBe("false");
	});
});
