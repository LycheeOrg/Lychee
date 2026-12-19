import axios, { type AxiosResponse } from "axios";
import Constants from "./constants";

/**
 * Query of `GET /api/v3/Insights` (Feature 085). `owner_id` and
 * `whole_instance` are honoured for administrators only; `album_id` for the
 * album's owner and administrators.
 */
export type InsightsQuery = {
	period: App.Enum.InsightsPeriodType;
	year?: number;
	from?: string;
	to?: string;
	owner_id?: number;
	whole_instance?: 1;
	album_id?: string;
};

/**
 * Query of `GET /api/v3/Insights/public` (Feature 135, API-135-01): guests
 * may only ask for the Library period.
 */
export type PublicInsightsQuery = Pick<InsightsQuery, "period" | "year" | "from" | "to">;

const InsightsService = {
	get(query: InsightsQuery): Promise<AxiosResponse<App.Http.Resources.Insights.InsightsResource>> {
		return axios.get(`${Constants.getApiUrlV3()}Insights`, { params: query, data: {} });
	},

	getPublic(query: PublicInsightsQuery): Promise<AxiosResponse<App.Http.Resources.Insights.InsightsResource>> {
		return axios.get(`${Constants.getApiUrlV3()}Insights/public`, { params: query, data: {} });
	},
};

export default InsightsService;
