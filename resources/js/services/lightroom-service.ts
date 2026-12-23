/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import axios, { type AxiosResponse } from "axios";
import { AxiosCacheInstance } from "axios-cache-interceptor";
import Constants from "./constants";

/** Feature 132: Lightroom develop edits of a photo (v3, Supporter Edition). */
const LightroomService = {
	/**
	 * The edit for display (FR-132-10). Not cached here: the Lightroom edits store keeps each
	 * answer for the page's lifetime (FR-132-13). `silent` for an edit loaded ahead of the user:
	 * its failure shows no error overlay.
	 */
	get(album_id: string, photo_id: string, silent: boolean): Promise<AxiosResponse<App.Http.Resources.Lightroom.LightroomEditResponse>> {
		const requester = axios as unknown as AxiosCacheInstance;
		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/${photo_id}/lightroom`, {
			data: {},
			cache: false,
			silent,
		});
	},

	/** Where the browser downloads the edit as a Lightroom preset (FR-132-11). */
	presetUrl(album_id: string, photo_id: string): string {
		return `${Constants.getApiUrlV3()}Albums/${album_id}/${photo_id}/preset`;
	},
};

export default LightroomService;
