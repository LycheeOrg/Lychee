import axios, { type AxiosResponse } from "axios";
import Constants from "./constants";

export type PhotoUpdateRequest = {
	title: string;
	description: string;
	tags: string[];
	license: App.Enum.LicenseType;
	upload_date: string;
	taken_at: string | null;
	is_360?: boolean;
	// Feature 131 (FR-131-03): absent leaves the position untouched, false resets it to the file's.
	is_gps_modified?: boolean;
	latitude?: number | null;
	longitude?: number | null;
	altitude?: number | null;
	// Feature 140 (FR-140-13): absent leaves the tone untouched; never null.
	watermark_tone?: App.Enum.WatermarkTone;
};

export type PhotoMove = {
	photo_ids: string[];
	album_id: string | null;
	from_id: string | null;
};

const PhotoService = {
	importFromUrl(urls: string[], album_id: string | null): Promise<AxiosResponse<string>> {
		return axios.post(`${Constants.getApiUrl()}Photo::fromUrl`, { urls: urls.filter(Boolean), album_id: album_id });
	},

	update(photo_id: string, album_id: string | null, data: PhotoUpdateRequest): Promise<AxiosResponse<App.Http.Resources.Models.PhotoResource>> {
		return axios.patch(`${Constants.getApiUrl()}Photo?photo_id=${photo_id}&from_id=${album_id ? album_id : ""}`, data);
	},

	rename(photo_id: string, title: string): Promise<AxiosResponse> {
		return axios.patch(`${Constants.getApiUrl()}Photo::rename`, { photo_id: photo_id, title: title });
	},

	move(data: PhotoMove): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Photo::move`, data);
	},

	tags(photo_ids: string[], tags: string[], shall_override: boolean): Promise<AxiosResponse> {
		return axios.patch(`${Constants.getApiUrl()}Photo::tags`, { photo_ids: photo_ids, tags: tags, shall_override: shall_override });
	},

	license(photo_ids: string[], license: App.Enum.LicenseType): Promise<AxiosResponse> {
		return axios.patch(`${Constants.getApiUrl()}Photo::license`, { photo_ids: photo_ids, license: license });
	},

	/** `from_id`: the album copied from, so its highlight, pick/reject and colour come along (Feature 129, FR-129-10). */
	copy(destination_id: string | null, photo_ids: string[], from_id?: string): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Photo::copy`, {
			album_id: destination_id,
			photo_ids: photo_ids,
			...(from_id !== undefined ? { from_id: from_id } : {}),
		});
	},

	delete(photo_ids: string[], from_id: string): Promise<AxiosResponse> {
		return axios.delete(`${Constants.getApiUrl()}Photo`, { data: { photo_ids: photo_ids, from_id: from_id } });
	},

	/** Pick (1), reject (-1) or clear (0) photos in one regular album (Feature 129, FR-129-02, Pro). */
	cull(album_id: string, photo_ids: string[], cull_status: App.Enum.CullStatus): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Photo::cull`, { album_id: album_id, photo_ids: photo_ids, cull_status: cull_status });
	},

	/** Colour-label or clear (null) photos in one regular album (Feature 129, FR-129-03, Pro). */
	colourLabel(album_id: string, photo_ids: string[], colour_label: App.Enum.ColourLabel | null): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Photo::colourLabel`, { album_id: album_id, photo_ids: photo_ids, colour_label: colour_label });
	},

	/** Highlight in one regular album (Feature 129, FR-129-01). */
	highlight(album_id: string, photo_ids: string[], is_highlighted: boolean): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Photo::highlight`, { album_id: album_id, photo_ids: photo_ids, is_highlighted: is_highlighted });
	},

	duplicate(destination_id: string | null, photo_ids: string[]): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Photo::duplicate`, { album_id: destination_id, photo_ids: photo_ids });
	},

	rotate(photo_id: string, direction: "1" | "-1", album_id: string | null): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Photo::rotate`, { photo_id: photo_id, direction: direction, from_id: album_id });
	},

	setAsCover(photo_id: string, album_id: string): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Album::cover`, { photo_id: photo_id, album_id: album_id });
	},

	setAsHeader(photo_id: string, album_id: string, is_compact: boolean): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Album::header`, { header_id: photo_id, album_id: album_id, is_compact: is_compact });
	},

	download(photo_ids: string[], from_id: string | undefined, download_type: App.Enum.DownloadVariantType = "ORIGINAL"): void {
		location.href = `${Constants.getApiUrl()}Zip?photo_ids=${photo_ids.join(",")}&variant=${download_type}&from_id=${from_id ?? null}`;
	},

	getChunkCount(
		photo_ids: string[],
		from_id: string | null,
		variant: App.Enum.DownloadVariantType,
	): Promise<AxiosResponse<App.Http.Resources.GalleryConfigs.ZipChunkData>> {
		return axios.get(`${Constants.getApiUrl()}Zip/chunks`, { params: { photo_ids: photo_ids.join(","), from_id: from_id, variant }, data: {} });
	},

	downloadChunk(photo_ids: string[], from_id: string | null, variant: App.Enum.DownloadVariantType, chunk: number): Promise<void> {
		return axios
			.get(`${Constants.getApiUrl()}Zip`, {
				params: { photo_ids: photo_ids.join(","), from_id: from_id, variant, chunk },
				responseType: "blob",
			})
			.then(function (response) {
				const url = URL.createObjectURL(response.data as Blob);
				const a = document.createElement("a");
				const disposition = response.headers["content-disposition"] as string | undefined;
				let filename = "photos.zip";
				if (disposition) {
					const match = disposition.match(/filename\*?=(?:UTF-8'')?([^;]+)/i);
					if (match) {
						filename = decodeURIComponent(match[1].replace(/['"]/g, ""));
					}
				}
				a.href = url;
				a.download = filename;
				document.body.appendChild(a);
				a.click();
				document.body.removeChild(a);
				URL.revokeObjectURL(url);
			});
	},

	watermark(photo_ids: string[]): Promise<AxiosResponse> {
		return axios.post(`${Constants.getApiUrl()}Photo::watermark`, { photo_ids: photo_ids });
	},

	setRating(photo_id: string, rating: 0 | 1 | 2 | 3 | 4 | 5): Promise<AxiosResponse<App.Http.Resources.Models.PhotoResource>> {
		return axios.post(`${Constants.getApiUrl()}Photo::setRating`, { photo_id: photo_id, rating: rating });
	},

	albums(photo_id: string): Promise<AxiosResponse<App.Http.Resources.Models.PhotoAlbumResource[]>> {
		return axios.get(`${Constants.getApiUrl()}Photo/${photo_id}/albums`, { data: {} });
	},
};

export default PhotoService;
