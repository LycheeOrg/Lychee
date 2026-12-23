/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Feature 138: what the v8 photo view shows of a photo's Content Credentials
 * (C2PA). Pure helpers, shared by the header badge and the summary panel.
 */

export type C2paVerdict = App.Http.Resources.C2pa.C2paResource;

/** How a verdict is coloured; `neutral` while nothing is known, or nothing was found. */
export type C2paTone = "trusted" | "legacy" | "valid" | "invalid" | "neutral";

/** Key of a state under `gallery.c2pa.states` and `gallery.c2pa.sentences`. */
export type C2paStateKey = "trusted" | "trusted_legacy" | "valid" | "invalid" | "none" | "remote";

export type C2paNotice = "modified" | "stored_check" | "stored_invalid";

export type C2paVisibilityInput = {
	/** The album right (`can_see_c2pa`). */
	canSeeC2pa: boolean;
	/** A smart album, or any album without an owner: the level is applied per photo. */
	isOwnerlessAlbum: boolean;
	/** The instance level (`c2pa_visibility`). */
	visibility: App.Enum.C2paAccess;
	isAdmin: boolean;
	photoOwnerId: number | null | undefined;
	albumOwnerId: number | null | undefined;
	userId: number | null | undefined;
	/** The photo's file carries credentials (`has_c2pa`). */
	hasC2pa: boolean;
};

/**
 * `App\Enum\C2paAccess::allows()` (FR-138-09): whether a user passes a
 * level. Admins pass every level.
 */
export function c2paLevelAllows(level: App.Enum.C2paAccess, isLoggedIn: boolean, isOwner: boolean, isAdmin: boolean): boolean {
	const rules: Record<App.Enum.C2paAccess, boolean> = {
		guest: true,
		authenticated: isLoggedIn,
		owner: isOwner || isAdmin,
		admin: isAdmin,
	};
	return rules[level];
}

/**
 * Whether the photo view shows the Content Credentials of the open photo
 * (FR-138-13): the album right, a photo that carries credentials, and, in
 * an album without owner, the level applied to this photo as the server
 * does (FR-138-10).
 */
export function c2paIsShown(input: C2paVisibilityInput): boolean {
	const isLoggedIn = input.userId !== null && input.userId !== undefined;
	const ownerId = input.photoOwnerId ?? input.albumOwnerId;
	const isOwner = isLoggedIn && ownerId === input.userId;
	const photoAllowed = !input.isOwnerlessAlbum || c2paLevelAllows(input.visibility, isLoggedIn, isOwner, input.isAdmin);

	return input.canSeeC2pa && input.hasC2pa && photoAllowed;
}

/** The translation key of a verdict's state; a trusted signer of the frozen interim list has its own. */
export function c2paStateKey(verdict: C2paVerdict): C2paStateKey {
	if (verdict.state === "trusted" && verdict.trust_list === "legacy") {
		return "trusted_legacy";
	}
	return verdict.state;
}

export function c2paTone(verdict: C2paVerdict | null | undefined): C2paTone {
	if (verdict === null || verdict === undefined) {
		return "neutral";
	}
	const tones: Record<C2paStateKey, C2paTone> = {
		trusted: "trusted",
		trusted_legacy: "legacy",
		valid: "valid",
		invalid: "invalid",
		none: "neutral",
		remote: "neutral",
	};
	return tones[c2paStateKey(verdict)];
}

/** Icon and colour of each tone (UI-138-01). */
export const C2PA_TONES: Record<C2paTone, { icon: string; colour: string }> = {
	trusted: { icon: "lucide:badge-check", colour: "text-green-500" },
	legacy: { icon: "lucide:badge-check", colour: "text-teal-400" },
	valid: { icon: "lucide:badge-info", colour: "text-amber-500" },
	invalid: { icon: "lucide:badge-x", colour: "text-red-500" },
	neutral: { icon: "lucide:badge", colour: "text-muted" },
};

/**
 * What the panel adds so the verdict is not read for more than it says
 * (FR-138-15): the stored file is no longer the one whose credentials held;
 * the check was made on the stored file, not the upload; and then an
 * invalid verdict cannot tell when the file was changed.
 */
export function c2paNotices(verdict: C2paVerdict): C2paNotice[] {
	const notices: C2paNotice[] = [];
	if (verdict.is_file_modified && (verdict.state === "valid" || verdict.state === "trusted")) {
		notices.push("modified");
	}
	if (!verdict.is_upload_check) {
		notices.push("stored_check");
	}
	if (!verdict.is_upload_check && verdict.state === "invalid") {
		notices.push("stored_invalid");
	}
	return notices;
}

const KNOWN_ACTIONS = new Set([
	"created",
	"opened",
	"edited",
	"cropped",
	"resized",
	"color_adjustments",
	"filtered",
	"orientation",
	"placed",
	"removed",
	"drawing",
	"converted",
	"transcoded",
	"published",
	"redacted",
	"watermarked",
]);

const KNOWN_SOURCES = new Set([
	"digitalCapture",
	"computationalCapture",
	"compositeCapture",
	"trainedAlgorithmicMedia",
	"compositeWithTrainedAlgorithmicMedia",
	"algorithmicMedia",
	"compositeSynthetic",
	"digitalCreation",
	"screenCapture",
]);

/** The translation key of a C2PA action label (`c2pa.cropped`), `null` for one Lychee has no name for. */
export function c2paActionKey(action: string): string | null {
	const name = action.startsWith("c2pa.") ? action.slice("c2pa.".length) : null;
	return name !== null && KNOWN_ACTIONS.has(name) ? `gallery.c2pa.actions.${name}` : null;
}

/** The translation key of an IPTC digital source type, `null` for one Lychee has no name for. */
export function c2paSourceKey(sourceType: string | null): string | null {
	return sourceType !== null && KNOWN_SOURCES.has(sourceType) ? `gallery.c2pa.sources.${sourceType}` : null;
}
