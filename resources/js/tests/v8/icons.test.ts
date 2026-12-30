/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */
import { beforeAll, describe, expect, it } from "vite-plus/test";
import { iconLoaded } from "@iconify/vue";
import { oauthProviderIcon, registerIconCollections } from "@/v8/icons";

// `satisfies` makes the type check fail when a provider is added to the enum but not here.
const providers = Object.keys({
	amazon: true,
	apple: true,
	authelia: true,
	authentik: true,
	facebook: true,
	github: true,
	google: true,
	kanidm: true,
	mastodon: true,
	microsoft: true,
	nextcloud: true,
	openidconnect: true,
	pocketid: true,
	keycloak: true,
} satisfies Record<App.Enum.OauthProvidersType, true>) as App.Enum.OauthProvidersType[];

beforeAll(() => {
	registerIconCollections();
});

describe("oauthProviderIcon", () => {
	it.each(providers)("gives %s an icon shipped with the app", (provider) => {
		const name = oauthProviderIcon(provider);

		expect(name).toContain(":");
		expect(iconLoaded(name)).toBe(true);
	});

	it("uses the brand logo where one exists", () => {
		expect(oauthProviderIcon("github")).toBe("social:github");
		expect(oauthProviderIcon("facebook")).toBe("social:facebook");
	});
});
