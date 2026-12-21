/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import axios, { type AxiosProgressEvent, type AxiosRequestConfig, type AxiosResponse } from "axios";
import Constants from "./constants";
import { assetBlobToUrl } from "./asset-url";

/** Files of a version: every size variant type but the inline placeholder. */
export type PhotoVersionFile = "raw" | "original" | "medium2x" | "medium" | "small2x" | "small" | "thumb2x" | "thumb";

/**
 * Feature 134 (FR-134-15 … 17): the versions of a photo, for its editors, on SE.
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

	/**
	 * Makes an older version current; answers the photo like `Photo::rotate`.
	 * The version is named by its original's `size_variant_id`, which stays while versions shift (Q-134-26).
	 */
	restore(photoId: string, sizeVariantId: number, albumId: string | null): Promise<AxiosResponse<App.Http.Resources.Models.PhotoResource>> {
		return axios.post(`${Constants.getApiUrl()}Photo::restoreVersion`, { photo_id: photoId, size_variant_id: sizeVariantId, from_id: albumId });
	},

	/** Deletes an older version, named by its original's `size_variant_id` (Q-134-26). */
	delete(photoId: string, sizeVariantId: number): Promise<AxiosResponse> {
		return axios.delete(`${Constants.getApiUrl()}Photo::version`, { data: { photo_id: photoId, size_variant_id: sizeVariantId } });
	},

	/**
	 * Feature 134 (FR-134-20): sends a file, chunk after chunk like `POST /Photo`, as the photo's new version.
	 * Reports the share sent (0 … 100) and answers the last chunk's meta, which holds the provisional ID.
	 */
	async upload(
		photoId: string,
		file: File,
		chunkSize: number,
		onProgress: (percent: number) => void,
	): Promise<App.Http.Resources.Editable.UploadMetaResource> {
		const total = Math.max(1, Math.ceil(file.size / chunkSize));
		let uuidName: string | null = null;
		let extension: string | null = null;
		let meta: App.Http.Resources.Editable.UploadMetaResource | undefined = undefined;
		for (let chunk = 1; chunk <= total; chunk++) {
			const start = (chunk - 1) * chunkSize;
			const end = Math.min(start + chunkSize, file.size);
			const formData = new FormData();
			formData.append("file", file.slice(start, end), file.name);
			formData.append("photo_id", photoId);
			formData.append("file_name", file.name);
			formData.append("file_last_modified_time", file.lastModified.toString());
			formData.append("uuid_name", uuidName ?? "");
			formData.append("extension", extension ?? "");
			formData.append("chunk_number", chunk.toString());
			formData.append("total_chunks", total.toString());
			const config: AxiosRequestConfig<FormData> = {
				onUploadProgress: (event: AxiosProgressEvent) => {
					const sent = start + (event.loaded / (event.total ?? 1)) * (end - start);
					onProgress(Math.round((sent / Math.max(file.size, 1)) * 100));
				},
				// As `UploadService.upload`: the browser sets the multipart boundary.
				headers: { "Content-Type": "application/json" },
				transformRequest: [(data) => data],
			};
			const response: AxiosResponse<App.Http.Resources.Editable.UploadMetaResource> = await axios.post(
				`${Constants.getApiUrl()}Photo::version`,
				formData,
				config,
			);
			meta = response.data;
			uuidName = meta.uuid_name;
			extension = meta.extension;
		}
		return meta as App.Http.Resources.Editable.UploadMetaResource;
	},

	/** The outcome of an upload by its provisional ID (Feature 116). */
	uploadStatus(expectedId: string): Promise<AxiosResponse<App.Http.Resources.Models.UploadStatusResource[]>> {
		return axios.get(`${Constants.getApiUrl()}Photo::uploadStatus`, { params: { photo_ids: [expectedId] }, data: {} });
	},
};

export default PhotoVersionsService;
