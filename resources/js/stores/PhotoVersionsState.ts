import { defineStore } from "pinia";
import { computed, ref } from "vue";

type PhotoVersion = App.Http.Resources.Models.PhotoVersionResource;

export type CompareSide = "left" | "right";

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

/**
 * Feature 134 (FR-134-18, FR-134-19): the versions of the open photo, read by
 * the drawer's Versions section, and the two versions the photo view compares
 * (Q-134-14 A: the chosen one on the left, the current one on the right, each
 * side switchable to any version with a file but the other side's).
 */
export const usePhotoVersionsStore = defineStore("photo-versions-store", () => {
	const photo_id = ref<string | undefined>(undefined);
	const versions = ref<PhotoVersion[]>([]);
	const compared = ref<ComparedVersions | undefined>(undefined);
	/** A version menu of the comparison is open: Escape is its own then (see `definePanelShortcuts`). */
	const is_menu_open = ref(false);

	const comparable = computed(() => versions.value.filter(hasFileToCompare));

	function versionOf(number: number): PhotoVersion | undefined {
		return versions.value.find((entry) => entry.version === number);
	}

	function isComparable(number: number): boolean {
		return comparable.value.some((entry) => entry.version === number);
	}

	/** The versions of a photo; another photo, or a list without one of the pair, ends the comparison. */
	function setVersions(photoId: string, list: PhotoVersion[]) {
		const isSamePhoto = photo_id.value === photoId;
		photo_id.value = photoId;
		versions.value = list;
		const pair = compared.value;
		if (!isSamePhoto || (pair !== undefined && !(isComparable(pair.left) && isComparable(pair.right)))) {
			compared.value = undefined;
		}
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
		versionOf,
		setVersions,
		canCompare,
		openCompare,
		optionsFor,
		setSide,
		closeCompare,
		isComparing,
	};
});
