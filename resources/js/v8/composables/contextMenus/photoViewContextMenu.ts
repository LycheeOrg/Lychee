/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Right-click menu of the open photo (v8 lightbox).
 *
 * Every entry is gated by the right that already gates the matching dock or
 * header button, so the menu never offers what the server would refuse.
 */

export type PhotoViewAction =
	| "zoom"
	| "download"
	| "copy"
	| "move"
	| "rotate_cw"
	| "rotate_ccw"
	| "upload_version"
	| "header"
	| "cover"
	| "highlight"
	| "delete";

export type PhotoViewMenuEntry = {
	action: PhotoViewAction;
	/** Translation key. */
	label: string;
	icon: string;
	is_destructive?: boolean;
};

export type PhotoViewMenuState = {
	photo: Pick<App.Http.Resources.Models.PhotoResource, "id" | "is_highlighted" | "precomputed">;
	/** The view has zoom controls for this photo (image or sphere, not in a slideshow). */
	can_zoom: boolean;
	/** Edit right on this very photo (album edit right, plus ownership in a smart album). */
	can_edit: boolean;
	/** The album's highlight right: regular albums only, edit included (Feature 129, FR-129-07). */
	can_highlight: boolean;
	/** Photo editor enabled on this installation. */
	can_rotate: boolean;
	can_download: boolean;
	/** Album content can be moved (also gates the copy). */
	can_move: boolean;
	can_delete: boolean;
	/** Feature 134 (FR-134-21): the reader may upload a file as the photo's new version, and none is being sent. */
	can_upload_version?: boolean;
	/** Header of the album the photo is opened in; `undefined` where no album header can be set. */
	header_id?: string | null;
	/** Cover of the album the photo is opened in; `undefined` where no album cover can be set. */
	cover_id?: string | null;
};

type Candidate = [boolean, PhotoViewMenuEntry];

function keep(candidates: Candidate[]): PhotoViewMenuEntry[] {
	return candidates.filter(([isShown]) => isShown).map(([, entry]) => entry);
}

/** The server rotates still images only: not videos, live photos or raw files (PDFs included); 360° photos stay as shot. */
function isRotatable(photo: PhotoViewMenuState["photo"]): boolean {
	const { is_video, is_livephoto, is_raw, is_360 } = photo.precomputed;
	return !is_video && !is_livephoto && !is_raw && !is_360;
}

function zoomSection(state: PhotoViewMenuState): PhotoViewMenuEntry[] {
	return keep([[state.can_zoom, { action: "zoom", label: "gallery.menus.zoom", icon: "lucide:zoom-in" }]]);
}

function transferSection(state: PhotoViewMenuState): PhotoViewMenuEntry[] {
	const canMove = state.can_edit && state.can_move;
	return keep([
		[state.can_download, { action: "download", label: "gallery.menus.download", icon: "lucide:cloud-download" }],
		[canMove, { action: "copy", label: "gallery.menus.copy_to", icon: "lucide:copy" }],
		[canMove, { action: "move", label: "gallery.menus.move", icon: "lucide:folder" }],
	]);
}

/** What changes the image itself: the rotations, and a new version uploaded on purpose (Feature 134, UI-134-08). */
function imageSection(state: PhotoViewMenuState): PhotoViewMenuEntry[] {
	const canRotate = state.can_edit && state.can_rotate && isRotatable(state.photo);
	return keep([
		[canRotate, { action: "rotate_cw", label: "gallery.photo.actions.rotate_cw", icon: "lucide:rotate-cw" }],
		[canRotate, { action: "rotate_ccw", label: "gallery.photo.actions.rotate_ccw", icon: "lucide:rotate-ccw" }],
		[state.can_upload_version === true, { action: "upload_version", label: "gallery.photo.versions.upload", icon: "lucide:upload" }],
	]);
}

function albumSection(state: PhotoViewMenuState): PhotoViewMenuEntry[] {
	const isHeader = state.header_id === state.photo.id;
	const isCover = state.cover_id === state.photo.id;
	return keep([
		[
			state.can_edit && state.header_id !== undefined,
			{ action: "header", label: isHeader ? "gallery.menus.remove_header" : "gallery.menus.set_header", icon: "lucide:image" },
		],
		[
			state.can_edit && state.cover_id !== undefined,
			{ action: "cover", label: isCover ? "gallery.menus.remove_cover" : "gallery.menus.set_cover", icon: "lucide:id-card" },
		],
		[
			state.can_highlight,
			{ action: "highlight", label: state.photo.is_highlighted ? "gallery.menus.unhighlight" : "gallery.menus.highlight", icon: "lucide:flag" },
		],
	]);
}

function deleteSection(state: PhotoViewMenuState): PhotoViewMenuEntry[] {
	return keep([
		[state.can_edit && state.can_delete, { action: "delete", label: "gallery.menus.delete", icon: "lucide:trash", is_destructive: true }],
	]);
}

/** Menu sections, separated by dividers when shown; empty sections are dropped. */
export function photoViewMenu(state: PhotoViewMenuState): PhotoViewMenuEntry[][] {
	return [zoomSection(state), transferSection(state), imageSection(state), albumSection(state), deleteSection(state)].filter(
		(section) => section.length > 0,
	);
}
