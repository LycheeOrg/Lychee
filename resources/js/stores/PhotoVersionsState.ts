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

/**
 * Feature 134 (FR-134-18, FR-134-19): the versions of the open photo, asked
 * when an editor opens it (Q-134-15 A), the versions drawer, and the two
 * versions the photo view compares (Q-134-14 A: the chosen one on the left,
 * the current one on the right, each side switchable to any version with a
 * file but the other side's). The drawer and the comparison open and close
 * together (Q-134-16 A).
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
	/** Counts the list requests: only the answer to the last one is kept. */
	let request = 0;

	const comparable = computed(() => versions.value.filter(hasFileToCompare));

	function versionOf(number: number): PhotoVersion | undefined {
		return versions.value.find((entry) => entry.version === number);
	}

	function isComparable(number: number): boolean {
		return comparable.value.some((entry) => entry.version === number);
	}

	/**
	 * The versions of a photo; another photo, or a list without one of the pair, ends the comparison;
	 * another photo, or a single version left, closes the drawer.
	 */
	function setVersions(photoId: string, list: PhotoVersion[]) {
		const isSamePhoto = photo_id.value === photoId;
		photo_id.value = photoId;
		versions.value = list;
		const pair = compared.value;
		if (!isSamePhoto || (pair !== undefined && !(isComparable(pair.left) && isComparable(pair.right)))) {
			compared.value = undefined;
		}
		if (!isSamePhoto || list.length < 2) {
			is_open.value = false;
		}
	}

	/** Asks the list of a photo; the server decides who may read it, a refusal is no versions. */
	function load(photoId: string) {
		const mine = ++request;
		if (photo_id.value !== photoId) {
			setVersions(photoId, []);
		}
		PhotoVersionsService.list(photoId)
			.then((response) => mine === request && setVersions(photoId, response.data.versions))
			.catch(() => mine === request && setVersions(photoId, []));
	}

	/** Forgets the photo, its drawer and comparison, and any answer still on its way. */
	function reset() {
		request++;
		closeVersions();
		photo_id.value = undefined;
		versions.value = [];
	}

	/** Whether this photo has older versions to show. */
	function hasVersions(photoId: string | undefined): boolean {
		return photoId !== undefined && photo_id.value === photoId && versions.value.length > 1;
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
		if (versions.value.length < 2) {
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
		versionOf,
		setVersions,
		load,
		reset,
		hasVersions,
		openVersions,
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
