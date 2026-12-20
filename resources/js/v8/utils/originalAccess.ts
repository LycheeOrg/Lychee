/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * Whether one of the photos gives its original, whichever album grants the access.
 *
 * The original comes without url when the photo view downgrades the photo.
 * A SoA tile has no size variants until its details are loaded: `loadDetails` runs first.
 * A photo whose original stays unknown counts as giving it, and the server caps the download.
 */
export async function canAccessOriginalOf(photos: App.Http.Resources.Models.PhotoResource[], loadDetails: () => Promise<boolean>): Promise<boolean> {
	await loadDetails();
	return photos.some((photo) => photo.size_variants.original?.url !== null);
}
