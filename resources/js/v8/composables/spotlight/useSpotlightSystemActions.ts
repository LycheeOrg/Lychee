import { computed, type ComputedRef, type Ref } from "vue";
import { trans } from "laravel-vue-i18n";
import { Router } from "vue-router";
import type { AdminTile } from "@/v8/composables/useAdminTiles";
import type { ToastLike } from "@/composables/toast-contract";
import type { SpotlightItem } from "./types";

const SCHEMES: { scheme: App.Enum.ColorScheme; label: string; icon: string }[] = [
	{ scheme: "light", label: "search-palette.light_mode", icon: "lucide:sun" },
	{ scheme: "dark", label: "search-palette.dark_mode", icon: "lucide:moon" },
	{ scheme: "system", label: "search-palette.system_mode", icon: "lucide:monitor" },
];

/**
 * Admin tiles (filtered to the ones the current user can see), the two colour schemes
 * not active (Feature 145, FR-145-07) and, for logged-in users, logout - the parts of the
 * "actions" group that aren't specific to the currently open/browsed album (see
 * useSpotlightGalleryActions for those).
 */
export function useSpotlightSystemActions(
	adminTiles: AdminTile[],
	router: Router,
	scheme: Ref<App.Enum.ColorScheme>,
	globalRights: Ref<App.Http.Resources.Rights.GlobalRightsResource | undefined>,
	setScheme: (scheme: App.Enum.ColorScheme) => void,
	setSchemeGlobal: (scheme: App.Enum.ColorScheme) => Promise<void>,
	toast: ToastLike,
	isLoggedIn: Ref<boolean>,
	logout: () => void,
	close: () => void,
): ComputedRef<SpotlightItem[]> {
	return computed(() => {
		const fromAdmin: SpotlightItem[] = adminTiles
			.filter((tile) => tile.visible.value && !(tile.disabled?.value ?? false))
			.map((tile) => ({
				label: trans(tile.label),
				icon: tile.icon,
				kind: "nav" as const,
				onSelect: () => {
					close();
					if (tile.isExternal) {
						window.open(tile.to, "_blank");
					} else {
						router.push(tile.to);
					}
				},
			}));

		// Admins persist the choice as the instance-wide default (see General.vue's own colour
		// scheme setting); everyone else only gets a browser-local choice.
		const themeItems: SpotlightItem[] = SCHEMES.filter((item) => item.scheme !== scheme.value).map((item) => ({
			label: trans(item.label),
			icon: item.icon,
			kind: "nav" as const,
			onSelect: () => {
				close();
				if (!globalRights.value?.settings.can_edit) {
					setScheme(item.scheme);
					return;
				}
				setSchemeGlobal(item.scheme).catch((e) => {
					toast.add({
						severity: "error",
						summary: trans("toasts.error"),
						detail: e.response?.data?.message || trans("toasts.error"),
						life: 3000,
					});
				});
			},
		}));

		if (!isLoggedIn.value) {
			return [...themeItems, ...fromAdmin];
		}

		const logoutItem: SpotlightItem = {
			label: trans("left-menu.sign_out"),
			icon: "account-logout",
			kind: "nav",
			onSelect: () => {
				close();
				logout();
			},
		};

		return [...themeItems, ...fromAdmin, logoutItem];
	});
}
