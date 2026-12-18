/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { beforeEach, describe, expect, it } from "vite-plus/test";
import { createPinia, setActivePinia } from "pinia";
import { defineComponent, h } from "vue";
import { mount } from "@vue/test-utils";
import { useCommentsShortcut } from "@/v8/composables/comments/useCommentsShortcut";
import { definePanelShortcuts } from "@/v8/composables/usePanelShortcuts";
import { useAlbumStore } from "@/stores/AlbumState";
import { useTogglablesStateStore } from "@/stores/ModalsState";

function album(rights: Partial<App.Http.Resources.Rights.AlbumRightsResource>): void {
	useAlbumStore().modelAlbum = { id: "a1", rights } as unknown as App.Http.Resources.Models.HeadAlbumResource;
}

/** As the album view does: `c` joins its one registration of panel keys. */
function mountShortcut(register: boolean = true) {
	return mount(
		defineComponent({
			setup() {
				const shortcut = useCommentsShortcut();
				if (register) {
					definePanelShortcuts({ ...shortcut });
				}
				return () => h("div", [h("textarea", { id: "box" })]);
			},
		}),
		{ attachTo: document.body },
	);
}

function pressC(target: EventTarget = window): void {
	target.dispatchEvent(new KeyboardEvent("keydown", { key: "c", code: "KeyC", bubbles: true }));
}

beforeEach(() => {
	setActivePinia(createPinia());
});

describe("useCommentsShortcut", () => {
	it("opens and closes the comments where the user may read them", () => {
		album({ can_read_comments: true });
		const wrapper = mountShortcut();
		const togglables = useTogglablesStateStore();

		pressC();
		expect(togglables.isCommentsOpen).toBe(true);
		pressC();
		expect(togglables.isCommentsOpen).toBe(false);
		wrapper.unmount();
	});

	it("does nothing without the right to read comments", () => {
		album({ can_read_comments: false });
		const wrapper = mountShortcut();

		pressC();

		expect(useTogglablesStateStore().isCommentsOpen).toBe(false);
		wrapper.unmount();
	});

	// A second registration would add the photo keys twice: `v` would switch the sphere and back.
	it("registers no keys of its own", () => {
		album({ can_read_comments: true });
		const wrapper = mountShortcut(false);

		pressC();

		expect(useTogglablesStateStore().isCommentsOpen).toBe(false);
		wrapper.unmount();
	});

	it("leaves the key to the box being typed in", () => {
		album({ can_read_comments: true });
		const wrapper = mountShortcut();
		const box = wrapper.find("#box").element as HTMLTextAreaElement;

		box.focus();
		pressC(box);

		expect(useTogglablesStateStore().isCommentsOpen).toBe(false);
		wrapper.unmount();
	});
});
