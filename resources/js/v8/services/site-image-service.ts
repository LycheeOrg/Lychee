import axios, { AxiosRequestConfig, type AxiosResponse } from "axios";
import Constants from "@/services/constants";

/** Site images: logos, landing backgrounds, the social media card and watermarks stored outside the gallery (Feature 146). */
export default {
	upload(file: File): Promise<AxiosResponse<App.Http.Resources.Models.SiteImageResource>> {
		const formData = new FormData();
		formData.append("file", file);

		const config: AxiosRequestConfig<FormData> = {
			headers: {
				"Content-Type": "application/json",
			},
			transformRequest: [(data) => data],
		};

		return axios.post(`${Constants.getApiUrl()}Settings::uploadSiteImage`, formData, config);
	},
};
