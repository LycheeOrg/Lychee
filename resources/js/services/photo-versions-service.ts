/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import axios, { type AxiosResponse } from "axios";
import Constants from "./constants";
import { assetBlobToUrl } from "./asset-url";

/** Files of a version: every size variant type but the inline placeholder. */
export type PhotoVersionFile = "raw" | "original" | "medium2x" | "medium" | "small2x" | "small" | "thumb2x" | "thumb";

/**
 * Feature 134 (FR-134-15 … 17): the versions of a photo, for its editors, on Pro.
 */
const PhotoVersionsService = {
	list(photoId: string): Promise<AxiosResponse<App.Http.Resources.Models.PhotoVersionsResource>> {
		return axios.get(`${Constants.getApiUrl()}Photo/${photoId}/versions`, { data: {} });
	},

	/** URL of a version's file: the file itself, or its S3 URL (Feature 113). */
	fileUrl(photoId: string, version: number, file: PhotoVersionFile, signal?: AbortSignal): Promise<string> {
		return axios
			.get(`${Constants.getApiUrlV3()}Photo/${photoId}/versions/${version}/${file}`, { responseType: "blob", signal, data: {} })
			.then((response) => assetBlobToUrl(response.data as Blob));
	},

	/** Makes an older version current; answers the photo like `Photo::rotate`. */
	restore(photoId: string, version: number, albumId: string | null): Promise<AxiosResponse<App.Http.Resources.Models.PhotoResource>> {
		return axios.post(`${Constants.getApiUrl()}Photo::restoreVersion`, { photo_id: photoId, version: version, from_id: albumId });
	},

	delete(photoId: string, version: number): Promise<AxiosResponse> {
		return axios.delete(`${Constants.getApiUrl()}Photo::version`, { data: { photo_id: photoId, version: version } });
	},
};

export default PhotoVersionsService;
