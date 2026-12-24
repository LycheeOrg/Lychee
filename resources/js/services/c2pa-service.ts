/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import axios, { type AxiosResponse } from "axios";
import { AxiosCacheInstance } from "axios-cache-interceptor";
import Constants from "./constants";

/** Feature 138: Content Credentials (C2PA) of a photo (v3, every edition). */
const C2paService = {
	/** The verdict and the summary of the manifest (FR-138-11), cached per album and photo. */
	get(album_id: string, photo_id: string): Promise<AxiosResponse<App.Http.Resources.C2pa.C2paResponse>> {
		const requester = axios as unknown as AxiosCacheInstance;
		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/${photo_id}/c2pa`, {
			data: {},
			id: `c2pa-${album_id}-${photo_id}`,
		});
	},
};

export default C2paService;
