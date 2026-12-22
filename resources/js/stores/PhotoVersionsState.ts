import { defineStore } from "pinia";
import { computed, ref } from "vue";
import PhotoVersionsService from "@/services/photo-versions-service";

type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

export type CompareSide = "left" | "right";

/** Vertical: the versions side by side; horizontal: the left one above the right one. */
export type CompareSeparator = "vertical" | "horizontal";

/** Where the versions drawer sits: beside the photo, or below it (Q-134-17 A). */
export type VersionsDrawerPlacement = "side" | "bottom";

/** Version numbers shown on each side of the comparison. */
export type ComparedVersions = { left: number; right: number };

/** A file being uploaded as the open photo's new version (FR-134-21): sent, then processed by the server. */
export type VersionUpload = { photo_id: string; file_name: string; progress: number; stage: "uploading" | "processing" };

/** How an upload of a version ended; `stopped` when the photo was left before. */
export type VersionUploadOutcome =
	| { kind: "versioned"; photo_id: string }
	| { kind: "duplicate"; message: string | null }
	| { kind: "failed"; message: string | null }
	| { kind: "stopped" };

/** Q-134-22 A: the status is asked again every 2 s while the server processes the file. */
const STATUS_POLL_MS = 2000;

const STOPPED: VersionUploadOutcome = { kind: "stopped" };

/** The current version's number (FR-134-05). */
const CURRENT_VERSION = 0;

function hasFileToCompare(version: PhotoVersion): boolean {
	return version.compare_variant !== null;
}

function otherSide(side: CompareSide): CompareSide {
	return side === "left" ? "right" : "left";
}

/** The newest older version first: the lowest number above the current one's. */
function newestFirst(a: PhotoVersion, b: PhotoVersion): number {
	return a.version - b.version;
}

function wait(ms: number): Promise<void> {
	return new Promise((resolve) => setTimeout(resolve, ms));
}

/** The outcome told by a finished upload status (Feature 116). */
function outcomeOfStatus(status: App.Http.Resources.Models.UploadStatusResource | undefined): VersionUploadOutcome {
	switch (status?.status) {
		case "versioned":
			return { kind: "versioned", photo_id: status.photo_id ?? "" };
		case "duplicate":
		case "skipped":
			return { kind: "duplicate", message: status.message };
		default:
			return { kind: "failed", message: status?.message ?? null };
	}
}

/** A refused chunk: a conflict (a skipped duplicate on a `sync` queue, a busy photo) warns, anything else fails. */
function outcomeOfError(error: unknown): VersionUploadOutcome {
	const response = (error as { response?: { status?: number; data?: { message?: string } } }).response;
	const message = response?.data?.message ?? null;
	return response?.status === 409 ? { kind: "duplicate", message } : { kind: "failed", message };
}

/**
 * Feature 134 (FR-134-18, FR-134-19): the versions of the open photo, asked
 * when an editor opens it (Q-134-15 A), the versions drawer, and the two
 * versions the photo view compares (Q-134-14 A: the chosen one on the left,
 * the current one on the right, each side switchable to any version with a
 * file but the other side's). The drawer and the comparison open and close
 * together (Q-134-16 A). The list also tells whether the reader may upload a
 * file as a new version (FR-134-20); one such upload is followed here until
 * its outcome (FR-134-21, Q-134-22 A).
 */
export const usePhotoVersionsStore = defineStore("photo-versions-store", () => {
	const photo_id = ref<string | undefined>(undefined);
	const versions = ref<PhotoVersion[]>([]);
	const compared = ref<ComparedVersions | undefined>(undefined);
	/** A version menu of the comparison is open: Escape is its own then (see `definePanelShortcuts`). */
	const is_menu_open = ref(false);
	/** Kept from one comparison to the next until the page reloads (owner 2026-12-19). */
	const separator = ref<CompareSeparator>("vertical");
	/** The versions drawer is open. */
	const is_open = ref(false);
	/** The version under the pointer in the comparison: its row in the drawer is emphasised (owner 2026-12-19). */
	const pointed = ref<number | undefined>(undefined);
	/** The reader may upload a file as a new version of this photo (FR-134-20). */
	const can_upload = ref(false);
	/** The upload being followed, shown at the top of the drawer. */
	const upload = ref<VersionUpload | undefined>(undefined);
	/** The photo a version of which is made current or deleted, until the list is read again after a delete (FR-134-18). */
	const changing = ref<string | undefined>(undefined);
	/** Counts the list requests: only the answer to the last one is kept. */
	let request = 0;
	/** Counts the uploads followed: leaving the photo stops following the current one. */
	let following = 0;
	/** Counts the changes of versions: only the last one started unlocks the actions (S-134-67). */
	let changes = 0;

	const comparable = computed(() => versions.value.filter(hasFileToCompare));

	function versionOf(number: number): PhotoVersion | undefined {
		return versions.value.find((entry) => entry.version === number);
	}

	function isComparable(number: number): boolean {
		return comparable.value.some((entry) => entry.version === number);
	}

	/**
	 * The versions of a photo; another photo, or a list without one of the pair, ends the comparison;
	 * another photo, or a single version left that the reader may not add to, closes the drawer;
	 * another photo stops following an upload.
	 */
	function setVersions(photoId: string, list: PhotoVersion[], canUpload = false) {
		const isSamePhoto = photo_id.value === photoId;
		photo_id.value = photoId;
		versions.value = list;
		can_upload.value = canUpload;
		const pair = compared.value;
		if (!isSamePhoto || (pair !== undefined && !(isComparable(pair.left) && isComparable(pair.right)))) {
			compared.value = undefined;
		}
		if (!isSamePhoto || (list.length < 2 && !canUpload)) {
			is_open.value = false;
		}
		if (!isSamePhoto) {
			stopFollowing();
		}
	}

	/**
	 * Asks the list of a photo; the server decides who may read it, a refusal is no versions.
	 * Settles once the answer is kept, or ignored when another list was asked since.
	 */
	function load(photoId: string): Promise<void> {
		const mine = ++request;
		if (photo_id.value !== photoId) {
			setVersions(photoId, []);
		}
		return PhotoVersionsService.list(photoId)
			.then((response) => {
				if (mine === request) {
					setVersions(photoId, response.data.versions, response.data.can_upload === true);
				}
			})
			.catch(() => {
				if (mine === request) {
					setVersions(photoId, []);
				}
			});
	}

	/** Forgets the photo, its drawer and comparison, any answer still on its way, the upload followed and any change running. */
	function reset() {
		request++;
		closeVersions();
		stopFollowing();
		photo_id.value = undefined;
		versions.value = [];
		can_upload.value = false;
		changes++;
		changing.value = undefined;
	}

	/**
	 * FR-134-18: the versions of this photo are not acted on while an upload of it is followed, nor while one of
	 * them is made current or deleted: the rows shown would no longer match the server.
	 */
	function areActionsLocked(photoId: string | undefined): boolean {
		return photoId !== undefined && (changing.value === photoId || upload.value?.photo_id === photoId);
	}

	/** FR-134-21: a file may be uploaded as this photo's new version now: it is open, the reader may, and nothing changes its versions. */
	function canStartUpload(photoId: string | undefined): boolean {
		return photoId !== undefined && photo_id.value === photoId && can_upload.value && !areActionsLocked(photoId);
	}

	/** Locks the actions of the photo for a change; returns the number that unlocks them. */
	function lock(photoId: string): number {
		changing.value = photoId;
		return ++changes;
	}

	/** Unlocks the actions, unless another change started since this one, or the view was left. */
	function release(mine: number) {
		if (mine === changes) {
			changing.value = undefined;
		}
	}

	/**
	 * FR-134-17: deletes a version, named by its original (Q-134-26), then reads the list again; the actions stay
	 * locked until it has arrived. Answered once another photo is open, or the view was left, it reads nothing.
	 * Rejects as the request does.
	 */
	async function deleteVersion(photoId: string, sizeVariantId: number): Promise<void> {
		const mine = lock(photoId);
		try {
			await PhotoVersionsService.delete(photoId, sizeVariantId);
			if (photo_id.value === photoId) {
				await load(photoId);
			}
		} finally {
			release(mine);
		}
	}

	/**
	 * FR-134-16: makes a version current, named by its original (Q-134-26). Resolves whether the photo is still
	 * open, for the page to be read again: its actions stay locked until then. Rejects as the request does.
	 */
	async function restoreVersion(photoId: string, sizeVariantId: number, albumId: string | null): Promise<boolean> {
		const mine = lock(photoId);
		try {
			await PhotoVersionsService.restore(photoId, sizeVariantId, albumId);
		} catch (error) {
			release(mine);
			throw error;
		}
		const isOpen = photo_id.value === photoId;
		if (!isOpen) {
			release(mine);
		}
		return isOpen;
	}

	/** Whether this photo has older versions to show. */
	function hasVersions(photoId: string | undefined): boolean {
		return photoId !== undefined && photo_id.value === photoId && versions.value.length > 1;
	}

	/** Whether the versions drawer has something for this photo: older versions, or an upload the reader may make (Q-134-19 A). */
	function hasVersionsEntry(photoId: string | undefined): boolean {
		return hasVersions(photoId) || (photoId !== undefined && photo_id.value === photoId && can_upload.value);
	}

	/** An older version with a file to show, while the current version has one too. */
	function canCompare(version: PhotoVersion): boolean {
		return !version.is_current && hasFileToCompare(version) && isComparable(CURRENT_VERSION);
	}

	function openCompare(number: number) {
		const version = versionOf(number);
		if (version === undefined || !canCompare(version)) {
			return;
		}
		compared.value = { left: number, right: CURRENT_VERSION };
	}

	/** The versions a side may show: every one with a file but the other side's. */
	function optionsFor(side: CompareSide): PhotoVersion[] {
		const taken = compared.value?.[otherSide(side)];
		return comparable.value.filter((entry) => entry.version !== taken);
	}

	function setSide(side: CompareSide, number: number) {
		const pair = compared.value;
		if (pair === undefined || !optionsFor(side).some((entry) => entry.version === number)) {
			return;
		}
		compared.value = { ...pair, [side]: number };
	}

	function closeCompare() {
		compared.value = undefined;
		is_menu_open.value = false;
		pointed.value = undefined;
	}

	/** Compare pressed again on the version shown on the left ends the comparison (owner 2026-12-19). */
	function toggleCompare(number: number) {
		if (compared.value?.left === number) {
			closeCompare();
			return;
		}
		openCompare(number);
	}

	function toggleSeparator() {
		separator.value = separator.value === "vertical" ? "horizontal" : "vertical";
	}

	/** Opens the drawer, comparing the newest older version that has a file with the current one, when there is one. */
	function openVersions() {
		if (!hasVersionsEntry(photo_id.value)) {
			return;
		}
		is_open.value = true;
		const newest = versions.value.filter(canCompare).sort(newestFirst)[0];
		if (newest !== undefined) {
			openCompare(newest.version);
		}
	}

	function closeVersions() {
		is_open.value = false;
		closeCompare();
	}

	/** Opens the drawer without comparing, for an upload started from the right-click menu. */
	function openDrawer() {
		if (hasVersionsEntry(photo_id.value)) {
			is_open.value = true;
		}
	}

	function stopFollowing() {
		following++;
		upload.value = undefined;
	}

	/**
	 * Feature 134 (FR-134-21, Q-134-22 A): sends a file as the photo's new version, showing the share sent,
	 * then asks its status at once and every 2 s while it is processed. Leaving the photo stops following
	 * it (the chunks already on their way still arrive).
	 */
	async function uploadVersion(photoId: string, file: File, chunkSize: number): Promise<VersionUploadOutcome> {
		const mine = ++following;
		const isMine = () => mine === following;
		upload.value = { photo_id: photoId, file_name: file.name, progress: 0, stage: "uploading" };
		let expectedId: string | null;
		try {
			const meta = await PhotoVersionsService.upload(photoId, file, chunkSize, (percent) => {
				if (isMine() && upload.value !== undefined) {
					upload.value.progress = percent;
				}
			});
			expectedId = meta.expected_id;
		} catch (error) {
			return isMine() ? finish(outcomeOfError(error)) : STOPPED;
		}
		if (!isMine() || upload.value === undefined) {
			return STOPPED;
		}
		upload.value.stage = "processing";
		return expectedId === null ? finish({ kind: "failed", message: null }) : followStatus(expectedId, isMine);
	}

	async function followStatus(expectedId: string, isMine: () => boolean): Promise<VersionUploadOutcome> {
		while (isMine()) {
			const status = await PhotoVersionsService.uploadStatus(expectedId)
				.then((response) => response.data[0])
				.catch(() => undefined);
			if (!isMine()) {
				break;
			}
			if (status?.status !== "processing") {
				return finish(outcomeOfStatus(status));
			}
			await wait(STATUS_POLL_MS);
		}
		return STOPPED;
	}

	function finish(outcome: VersionUploadOutcome): VersionUploadOutcome {
		upload.value = undefined;
		return outcome;
	}

	function toggleVersions() {
		if (is_open.value) {
			closeVersions();
			return;
		}
		openVersions();
	}

	/** Whether the photo view of this photo shows the comparison. */
	function isComparing(photoId: string | undefined): boolean {
		return compared.value !== undefined && photoId !== undefined && photo_id.value === photoId;
	}

	return {
		photo_id,
		versions,
		compared,
		is_menu_open,
		separator,
		is_open,
		pointed,
		can_upload,
		upload,
		versionOf,
		setVersions,
		load,
		reset,
		areActionsLocked,
		canStartUpload,
		deleteVersion,
		restoreVersion,
		hasVersions,
		hasVersionsEntry,
		openVersions,
		openDrawer,
		uploadVersion,
		closeVersions,
		toggleVersions,
		canCompare,
		openCompare,
		optionsFor,
		setSide,
		closeCompare,
		toggleCompare,
		toggleSeparator,
		isComparing,
	};
});
