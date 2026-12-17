/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import axios, { type AxiosResponse } from "axios";
import { AxiosCacheInstance } from "axios-cache-interceptor";
import Constants from "./constants";

/** What a comment page is asked for (FR-133-07): the album's, a photo's, or only the album's without a photo. */
export type CommentScope = {
	photo_id?: string;
	without_photo?: boolean;
	cursor?: number;
};

export type NewComment = {
	album_id: string;
	content: string;
	photo_id?: string | null;
	guest_name?: string;
};

/** Feature 133: album comments (Pro). Never cached: a discussion changes under the reader. */
const CommentService = {
	/** A page of comments, oldest first; `next_cursor` asks for the older page (D5). */
	list(album_id: string, scope: CommentScope = {}): Promise<AxiosResponse<App.Http.Resources.Comment.CommentPageResource>> {
		const requester = axios as unknown as AxiosCacheInstance;
		return requester.get(`${Constants.getApiUrlV3()}Albums/${album_id}/comments`, {
			params: { photo_id: scope.photo_id, without_photo: scope.without_photo === true ? 1 : undefined, cursor: scope.cursor },
			data: {},
			cache: false,
		});
	},

	store(comment: NewComment): Promise<AxiosResponse<App.Http.Resources.Comment.CommentResource>> {
		return axios.post(`${Constants.getApiUrl()}Comment`, comment);
	},

	/** The author changes the content (FR-133-13). */
	update(comment_id: number, content: string): Promise<AxiosResponse<App.Http.Resources.Comment.CommentResource>> {
		return axios.patch(`${Constants.getApiUrl()}Comment`, { comment_id, content });
	},

	/** 1 … 500 comments (FR-133-10, D12). */
	delete(comment_ids: number[]): Promise<AxiosResponse<void>> {
		return axios.delete(`${Constants.getApiUrl()}Comment`, { data: { comment_ids } });
	},

	/** Every stored comment, newest first, for the Moderation page (FR-133-12). */
	moderationList(page: number = 1, album_id?: string): Promise<AxiosResponse<App.Http.Resources.Comment.CommentModerationPageResource>> {
		const requester = axios as unknown as AxiosCacheInstance;
		return requester.get(`${Constants.getApiUrlV3()}Comments`, {
			params: { page, album_id },
			data: {},
			cache: false,
		});
	},
};

export default CommentService;
