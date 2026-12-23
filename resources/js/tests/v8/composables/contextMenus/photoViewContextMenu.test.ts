/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { photoViewMenu, type PhotoViewMenuState } from "@/v8/composables/contextMenus/photoViewContextMenu";

type Precomputed = App.Http.Resources.Models.Utils.PreComputedPhotoData;

function photo(precomputed: Partial<Precomputed> = {}, is_highlighted: boolean = false): PhotoViewMenuState["photo"] {
	return {
		id: "p1",
		is_highlighted,
		precomputed: { is_video: false, is_raw: false, is_livephoto: false, is_360: false, ...precomputed } as Precomputed,
	};
}

/** An editor of a regular album, with every right: edit implies highlight (Feature 129, FR-129-07). */
function editor(overrides: Partial<PhotoViewMenuState> = {}): PhotoViewMenuState {
	return {
		photo: photo(),
		can_zoom: true,
		can_edit: true,
		can_highlight: true,
		can_rotate: true,
		can_download: true,
		can_move: true,
		can_delete: true,
		header_id: null,
		cover_id: null,
		...overrides,
	};
}

/** A visitor: no right at all. */
function visitor(overrides: Partial<PhotoViewMenuState> = {}): PhotoViewMenuState {
	return {
		photo: photo(),
		can_zoom: true,
		can_edit: false,
		can_highlight: false,
		can_rotate: true,
		can_download: false,
		can_move: false,
		can_delete: false,
		...overrides,
	};
}

function actions(state: PhotoViewMenuState): string[][] {
	return photoViewMenu(state).map((section) => section.map((entry) => entry.action));
}

function labels(state: PhotoViewMenuState): string[] {
	return photoViewMenu(state)
		.flat()
		.map((entry) => entry.label);
}

describe("photo view context menu", () => {
	it("starts with Zoom and groups every action of an editor", () => {
		expect(actions(editor())).toEqual([
			["zoom"],
			["download", "copy", "move"],
			["rotate_cw", "rotate_ccw"],
			["header", "cover", "highlight"],
			["delete"],
		]);
	});

	it("labels the entries with the existing translation keys", () => {
		expect(labels(editor())).toEqual([
			"gallery.menus.zoom",
			"gallery.menus.download",
			"gallery.menus.copy_to",
			"gallery.menus.move",
			"gallery.photo.actions.rotate_cw",
			"gallery.photo.actions.rotate_ccw",
			"gallery.menus.set_header",
			"gallery.menus.set_cover",
			"gallery.menus.highlight",
			"gallery.menus.delete",
		]);
	});

	it("marks only Delete as destructive", () => {
		const destructive = photoViewMenu(editor())
			.flat()
			.filter((entry) => entry.is_destructive === true)
			.map((entry) => entry.action);
		expect(destructive).toEqual(["delete"]);
	});

	it("offers a visitor only Zoom", () => {
		expect(actions(visitor())).toEqual([["zoom"]]);
	});

	it("is empty for a visitor of a photo that cannot be zoomed", () => {
		expect(photoViewMenu(visitor({ can_zoom: false }))).toEqual([]);
	});

	it("drops Zoom where the photo cannot be zoomed", () => {
		expect(actions(editor({ can_zoom: false }))[0]).toEqual(["download", "copy", "move"]);
	});

	it("offers the download to anyone with the download right", () => {
		expect(actions(visitor({ can_download: true }))).toEqual([["zoom"], ["download"]]);
	});

	it("offers the highlight to non-editors with the album's highlight right", () => {
		expect(actions(visitor({ can_highlight: true }))).toEqual([["zoom"], ["highlight"]]);
	});

	it("offers no highlight to an editor outside a regular album", () => {
		expect(actions(editor({ can_highlight: false }))).toEqual([
			["zoom"],
			["download", "copy", "move"],
			["rotate_cw", "rotate_ccw"],
			["header", "cover"],
			["delete"],
		]);
	});

	it("turns Highlight into Unhighlight for a highlighted photo", () => {
		expect(labels(editor({ photo: photo({}, true) }))).toContain("gallery.menus.unhighlight");
		expect(labels(editor({ photo: photo({}, true) }))).not.toContain("gallery.menus.highlight");
	});

	it("needs the edit right on the photo for copy, move, rotate, header, cover and delete", () => {
		const state = editor({ can_edit: false, can_highlight: false });
		expect(actions(state)).toEqual([["zoom"], ["download"]]);
	});

	it("needs the move right for copy and move", () => {
		expect(actions(editor({ can_move: false }))[1]).toEqual(["download"]);
	});

	it("needs the delete right for delete", () => {
		expect(actions(editor({ can_delete: false })).flat()).not.toContain("delete");
	});

	it("hides the rotations when the photo editor is disabled", () => {
		expect(actions(editor({ can_rotate: false })).flat()).not.toContain("rotate_cw");
	});

	it.each([
		["video", { is_video: true }],
		["live photo", { is_livephoto: true }],
		["raw file", { is_raw: true }],
		["360° photo", { is_360: true }],
	])("hides the rotations for a %s", (_kind, precomputed) => {
		const flat = actions(editor({ photo: photo(precomputed) })).flat();
		expect(flat).not.toContain("rotate_cw");
		expect(flat).not.toContain("rotate_ccw");
	});

	it("hides header and cover outside an album", () => {
		const flat = actions(editor({ header_id: undefined, cover_id: undefined })).flat();
		expect(flat).not.toContain("header");
		expect(flat).not.toContain("cover");
	});

	it("offers the cover alone in a tag album", () => {
		const flat = actions(editor({ header_id: undefined, cover_id: "other" })).flat();
		expect(flat).not.toContain("header");
		expect(flat).toContain("cover");
	});

	it("offers to remove the header and cover the photo already is", () => {
		const shown = labels(editor({ header_id: "p1", cover_id: "p1" }));
		expect(shown).toContain("gallery.menus.remove_header");
		expect(shown).toContain("gallery.menus.remove_cover");
	});

	it("offers to set the header and cover held by another photo", () => {
		const shown = labels(editor({ header_id: "other", cover_id: "other" }));
		expect(shown).toContain("gallery.menus.set_header");
		expect(shown).toContain("gallery.menus.set_cover");
	});
});

describe("photoViewMenu upload of a version (Feature 134, FR-134-21, UI-134-08)", () => {
	it("offers to upload a new version after the rotations, to who may upload one", () => {
		const state = editor({ can_upload_version: true });

		expect(actions(state)).toContainEqual(["rotate_cw", "rotate_ccw", "upload_version"]);
		const upload = photoViewMenu(state)
			.flat()
			.find((entry) => entry.action === "upload_version");
		expect(upload).toEqual({ action: "upload_version", label: "gallery.photo.versions.upload", icon: "lucide:upload" });
	});

	it("offers no upload of a version without the right", () => {
		expect(actions(editor()).flat()).not.toContain("upload_version");
		expect(actions(editor({ can_upload_version: false })).flat()).not.toContain("upload_version");
	});

	it("offers the upload of a version where the photo cannot be rotated", () => {
		expect(actions(editor({ photo: photo({ is_video: true }), can_upload_version: true }))).toContainEqual(["upload_version"]);
	});
});
