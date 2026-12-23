/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */
import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import axios, { AxiosError, AxiosHeaders, type InternalAxiosRequestConfig } from "axios";
import AxiosConfig from "@/config/axios-config";

vi.mock("@/config/client-cache", () => ({ isClientCacheEnabled: () => false, setUpClientCache: vi.fn() }));
vi.mock("@/config/csrf-getter", () => ({ default: { get: () => "test-token" } }));
vi.mock("@/services/init-service", () => ({ default: { fetchMac: vi.fn() } }));

afterEach(() => {
	axios.interceptors.request.clear();
	axios.interceptors.response.clear();
	vi.restoreAllMocks();
});

/** A request made ahead of the user (Feature 132, FR-132-13) fails without the error overlay. */
describe("silent requests", () => {
	it.each([
		[403, true, false],
		[500, true, false],
		[403, false, true],
		[500, undefined, true],
	])("status %i, silent=%s: global error=%s", async (status, silent, report) => {
		AxiosConfig.axiosSetUp();
		const listener = vi.fn();
		window.addEventListener("error", listener);
		try {
			await expect(
				axios.request({
					method: "get",
					url: "/api/v3/Albums/a/p/lightroom",
					silent,
					adapter: async (config: InternalAxiosRequestConfig) => {
						throw new AxiosError("Request failed", undefined, config, undefined, {
							status,
							statusText: "Error",
							data: { message: "Request failed" },
							headers: new AxiosHeaders(),
							config,
						});
					},
				}),
			).rejects.toBeInstanceOf(AxiosError);
			expect(listener).toHaveBeenCalledTimes(report ? 1 : 0);
		} finally {
			window.removeEventListener("error", listener);
		}
	});
});
