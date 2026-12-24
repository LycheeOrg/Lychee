/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import AlbumCommentColumn from "@/v8/components/comments/AlbumCommentColumn.vue";
import { useAlbumStore } from "@/stores/AlbumState";
import { useTogglablesStateStore } from "@/stores/ModalsState";

vi.mock("vue-router", () => ({
	useRouter: () => ({ push: vi.fn(), currentRoute: { value: { name: "album", params: {} } } }),
	useRoute: () => ({ fullPath: "/gallery/a1" }),
}));

const slideover = { name: "SlideoverStub", props: ["open", "side"], template: "<div><slot name='content' /></div>" };

function mountNarrow() {
	return mount(AlbumCommentColumn, {
		global: { stubs: { USlideover: slideover, Slideover: slideover, CommentPanel: true } },
	});
}

/** Feature 133, FR-133-08: on narrow screens the album's comments slide over from the start side, as the column sits there. */
describe("AlbumCommentColumn", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		useAlbumStore().modelAlbum = { id: "a1", rights: { can_read_comments: true } } as unknown as App.Http.Resources.Models.HeadAlbumResource;
		useTogglablesStateStore().openComments();
		// A narrow screen: no breakpoint query matches (jsdom answers for a 1024px wide one).
		vi.stubGlobal("matchMedia", (media: string) => ({ matches: false, media, addEventListener: () => {}, removeEventListener: () => {} }));
	});

	afterEach(() => {
		vi.unstubAllGlobals();
		document.documentElement.dir = "";
	});

	it("slides over from the left in a left-to-right page", () => {
		expect(mountNarrow().findComponent(slideover).props("side")).toBe("left");
	});

	it("slides over from the right in a right-to-left page", () => {
		document.documentElement.dir = "rtl";

		expect(mountNarrow().findComponent(slideover).props("side")).toBe("right");
	});
});
