import { useAlbumStore } from "@/stores/AlbumState";

export function useAlbumActions() {
	function canInteractAlbum(album: App.Http.Resources.Models.ThumbAlbumResource): boolean {
		return album.rights.can_download || album.rights.can_move || album.rights.can_edit || album.rights.can_delete;
	}

	function canInteractPhoto(): boolean {
		const albumStore = useAlbumStore();
		// Feature 129, FR-129-12: highlight and cull holders select photos too.
		return (
			albumStore.rights?.can_download || albumStore.rights?.can_edit || albumStore.rights?.can_highlight || albumStore.rights?.can_cull || false
		);
	}

	return {
		canInteractAlbum,
		canInteractPhoto,
	};
}
