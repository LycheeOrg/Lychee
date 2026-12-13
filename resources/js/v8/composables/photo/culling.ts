import AlbumService from "@/services/album-service";
import PhotoService from "@/services/photo-service";
import { useAlbumStore } from "@/stores/AlbumState";
import { usePhotoStore } from "@/stores/PhotoState";
import { usePhotosStore } from "@/stores/PhotosState";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useEventListener } from "@vueuse/core";
import { computed } from "vue";

export const COLOUR_LABELS: App.Enum.ColourLabel[] = ["red", "yellow", "green", "blue", "purple"];

/** Tailwind background of each colour label (dock, filters). */
export const COLOUR_LABEL_BG: Record<App.Enum.ColourLabel, string> = {
	red: "bg-red-500",
	yellow: "bg-yellow-400",
	green: "bg-green-500",
	blue: "bg-blue-500",
	purple: "bg-purple-500",
};

/** Tailwind text colour of each colour label: the dot before each colour in the right-click menu (UI-129-11). */
export const COLOUR_LABEL_TEXT: Record<App.Enum.ColourLabel, string> = {
	red: "text-red-500",
	yellow: "text-yellow-400",
	green: "text-green-500",
	blue: "text-blue-500",
	purple: "text-purple-500",
};

/** Shadow colour of each colour label at 50 %, on `::after`: the photo view's soft inner frame (UI-129-09). */
export const COLOUR_LABEL_FRAME: Record<App.Enum.ColourLabel, string> = {
	red: "after:shadow-red-500/50",
	yellow: "after:shadow-yellow-400/50",
	green: "after:shadow-green-500/50",
	blue: "after:shadow-blue-500/50",
	purple: "after:shadow-purple-500/50",
};

/** Tailwind shadow colour of each colour label: the glow around a labelled thumbnail (UI-129-04). */
export const COLOUR_LABEL_SHADOW: Record<App.Enum.ColourLabel, string> = {
	red: "shadow-red-500/70",
	yellow: "shadow-yellow-400/70",
	green: "shadow-green-500/70",
	blue: "shadow-blue-500/70",
	purple: "shadow-purple-500/70",
};

/**
 * Feature 129: pick/reject and colour labels of photos in the open regular
 * album (FR-129-02, FR-129-03, FR-129-12). Pro and the album's `can_cull`
 * gate every write; local stores follow the server.
 */
export function useCulling() {
	const albumStore = useAlbumStore();
	const photosStore = usePhotosStore();
	const photoStore = usePhotoStore();
	const lycheeStore = useLycheeStateStore();

	const albumId = computed(() => albumStore.modelAlbum?.id);
	const canCull = computed(() => lycheeStore.is_pro_enabled && albumId.value !== undefined && (albumStore.rights?.can_cull ?? false));

	function patch(photoIds: string[], values: Partial<App.Http.Resources.Models.PhotoResource>) {
		const ids = new Set(photoIds);
		photosStore.photos.filter((p) => ids.has(p.id)).forEach((p) => Object.assign(p, values));
		if (photoStore.photo !== undefined && ids.has(photoStore.photo.id)) {
			Object.assign(photoStore.photo, values);
		}
		// A filter or hidden rejects may now leave the photo out (FR-129-18).
		photosStore.relinkNeighbours();
		AlbumService.clearCache(albumId.value);
	}

	/** Resolves whether the server accepted the change; a refusal is reported by the global error handler. */
	function setCullStatus(photoIds: string[], cull_status: App.Enum.CullStatus): Promise<boolean> {
		if (!canCull.value || albumId.value === undefined || photoIds.length === 0) {
			return Promise.resolve(false);
		}
		return PhotoService.cull(albumId.value, photoIds, cull_status).then(
			() => {
				patch(photoIds, { cull_status });
				return true;
			},
			() => false,
		);
	}

	/** Resolves whether the server accepted the change, as {@link setCullStatus}. */
	function setColourLabel(photoIds: string[], colour_label: App.Enum.ColourLabel | null): Promise<boolean> {
		if (!canCull.value || albumId.value === undefined || photoIds.length === 0) {
			return Promise.resolve(false);
		}
		return PhotoService.colourLabel(albumId.value, photoIds, colour_label).then(
			() => {
				patch(photoIds, { colour_label });
				return true;
			},
			() => false,
		);
	}

	/** A colour key clears the label when every target already has it, otherwise sets it on all (FR-129-12). */
	function toggleColourLabel(photos: App.Http.Resources.Models.PhotoResource[], colour_label: App.Enum.ColourLabel): Promise<boolean> {
		const all = photos.length > 0 && photos.every((p) => p.colour_label === colour_label);
		return setColourLabel(
			photos.map((p) => p.id),
			all ? null : colour_label,
		);
	}

	return { canCull, setCullStatus, setColourLabel, toggleColourLabel };
}

/** Colour keys matched on the physical key, so AZERTY works without Shift (FR-129-12). */
const CODE_TO_COLOUR: Record<string, App.Enum.ColourLabel> = {
	Digit6: "red",
	Numpad6: "red",
	Digit7: "yellow",
	Numpad7: "yellow",
	Digit8: "green",
	Numpad8: "green",
	Digit9: "blue",
	Numpad9: "blue",
};

function isEditable(target: EventTarget | null): boolean {
	return target instanceof HTMLElement && (target.isContentEditable || ["INPUT", "TEXTAREA", "SELECT"].includes(target.tagName));
}

/**
 * `6`–`9` toggle the colour label of `targets()` (the open photo, or the
 * grid selection), outside inputs and modals (Feature 129, FR-129-12).
 * `after` receives the key and the write, for the Caps Lock advance.
 */
export function useColourLabelKeys(
	targets: () => App.Http.Resources.Models.PhotoResource[],
	after?: (event: KeyboardEvent, write: Promise<boolean>) => void,
) {
	const { canCull, toggleColourLabel } = useCulling();
	const togglableStore = useTogglablesStateStore();

	useEventListener(window, "keydown", (event: KeyboardEvent) => {
		const colour = CODE_TO_COLOUR[event.code];
		if (
			colour === undefined ||
			event.ctrlKey ||
			event.metaKey ||
			event.altKey ||
			!canCull.value ||
			togglableStore.is_modal_open ||
			isEditable(event.target)
		) {
			return;
		}
		const photos = targets();
		if (photos.length === 0) {
			return;
		}
		event.preventDefault();
		const write = toggleColourLabel(photos, colour);
		after?.(event, write);
	});
}

/**
 * With Caps Lock on, a culling or rating key in the photo view opens the next
 * photo once the server accepts the change (Feature 129, FR-129-12,
 * Q-129-45): not after a failed write, not at the last photo, not in the
 * grid, and not when another photo is open by the time the server answers.
 */
export function useCapsLockAdvance(next: () => void) {
	const photoStore = usePhotoStore();

	function advanceAfter(event: KeyboardEvent | undefined, write: Promise<boolean>) {
		const photoId = photoStore.photo?.id;
		if (event?.getModifierState("CapsLock") !== true || photoId === undefined) {
			return;
		}
		write.then((written) => {
			if (written && photoStore.photo?.id === photoId && photoStore.hasNext) {
				next();
			}
		});
	}

	return { advanceAfter };
}
