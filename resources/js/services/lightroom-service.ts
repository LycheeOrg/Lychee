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
	/** The edit for display (FR-132-10), cached per album and photo. */
	get(album_id: string, photo_id: string): Promise<AxiosResponse<App.Http.Resources.Lightroom.LightroomEditResponse>> {
		const requester = axios as unknown as AxiosCacheInstance;
		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/${photo_id}/lightroom`, {
			data: {},
			id: `lightroom-${album_id}-${photo_id}`,
		});
	},

	/** Where the browser downloads the edit as a Lightroom preset (FR-132-11). */
	presetUrl(album_id: string, photo_id: string): string {
		return `${Constants.getApiUrlV3()}Albums/${album_id}/${photo_id}/preset`;
	},
};

export default LightroomService;
