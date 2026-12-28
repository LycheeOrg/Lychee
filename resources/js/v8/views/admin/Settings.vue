<template>
	<LoadingProgress :loading="!isReady || configs === undefined" />
	<UHeader :toggle="false">
		<template #left>
			<OpenLeftMenu />
		</template>
		{{ $t("settings.title") }}
	</UHeader>
	<div class="text-center lg:hidden font-bold text-error py-3" v-html="$t('settings.small_screen')"></div>
	<div class="pl-[calc(100vw-100%)] flex justify-center pb-10">
		<div class="max-w-6xl w-full p-4">
			<template v-if="isReady && configs !== undefined">
				<UInput
					id="settingsSearch"
					v-model="query"
					type="search"
					icon="lucide:search"
					class="w-full mb-2"
					:placeholder="$t('settings.search.placeholder')"
					:aria-label="$t('settings.search.placeholder')"
					@keydown.esc="clearQuery"
				/>
				<!-- Mounted with the field, so the text it gets is announced (FR-139-05). -->
				<div class="sr-only" role="status">{{ isSearching && matches.length === 0 ? $t("settings.search.no_results") : "" }}</div>
			</template>
			<ConfirmSave
				:is-save-visible="modified.length > 0"
				:is-collapsed="isCollapsed"
				:has-experts="hasExperts"
				:are-all-settings-enabled="tab === 'all' && !isSearching"
				:is-searching="isSearching"
				:is-saving="is_busy"
				@save="save"
				@ready="isReady = true"
			/>
			<!-- While a write and its reload run, the content takes no input, like a locked row (FR-139-18). -->
			<fieldset
				v-if="isReady && configs !== undefined"
				ref="content"
				class="min-w-0"
				:class="{ 'pointer-events-none': is_busy }"
				:disabled="is_busy"
				:role="is_busy ? undefined : 'none'"
			>
				<SettingsSearchResults
					v-if="isSearching"
					class="mt-2"
					:configs="configs"
					:matches="matches"
					:modified="modified"
					@filled="update"
					@reset="revert"
				/>
				<!-- Hidden, not unmounted, while searching: Custom CSS & JS keeps its unsaved editors (FR-139-13). -->
				<div v-if="tab !== 'all'" v-show="!isSearching" class="flex gap-4 flex-wrap lg:flex-nowrap mt-2">
					<div class="w-full lg:w-3xs shrink-0">
						<nav class="border-0 lg:sticky top-11 mt-2 flex flex-col">
							<a
								class="px-4 py-2 rounded hover:bg-elevated cursor-pointer"
								:class="navItemClass('')"
								@click="router.push({ name: 'settings', params: { tab: '' } })"
							>
								{{ $t("settings.groups.general") }}
							</a>
							<template v-for="(group, gIdx) in menuGroups" :key="`group-${gIdx}`">
								<hr class="my-2 border-default" />
								<span class="px-4 py-1 text-xs uppercase text-muted font-semibold">{{ $t(group.header) }}</span>
								<a
									v-for="item in group.items"
									:key="item.cat"
									class="px-4 py-2 rounded hover:bg-elevated cursor-pointer"
									:class="navItemClass(item.cat)"
									@click="router.push({ name: 'settings', params: { tab: item.cat } })"
								>
									{{ item.label }}
								</a>
							</template>
							<hr class="my-2 border-default" />
							<a
								class="px-4 py-2 rounded hover:bg-elevated cursor-pointer"
								:class="navItemClass('CssJs')"
								@click="router.push({ name: 'settings', params: { tab: 'CssJs' } })"
							>
								{{ $t("settings.cssjs.header") }}
							</a>
							<a
								class="px-4 py-2 rounded hover:bg-elevated cursor-pointer flex items-center gap-2"
								@click="router.push({ name: 'settings', params: { tab: 'all' } })"
							>
								<UIcon name="lucide:triangle-alert" class="text-warning-600" />
								{{ $t("settings.tabs.all_settings") }}
							</a>
						</nav>
					</div>
					<div class="w-full">
						<General v-if="tab === '' && !isSearching" :configs="configs" :hash="hash" @filled="update" @reset="revert" />
						<CssJs v-if="tab === 'CssJs'" />
						<template v-for="config in configs" :key="config.cat">
							<Fieldset
								v-if="tab === config.cat && !isSearching"
								:legend="tCatName({ key: config.cat, name: config.name })"
								class="pb-20 h-full"
								legend-class="text-primary-700 dark:text-primary"
							>
								<div
									v-if="tCatDesc({ key: config.cat, description: config.description })"
									class="configDescription w-full text-highlighted pl-6 pb-8"
									v-html="tCatDesc({ key: config.cat, description: config.description })"
								></div>
								<ConfigGroup
									:configs="config.configs"
									:all-configs="allConfigs"
									:modified="modified"
									@filled="update"
									@reset="revert"
								/>
							</Fieldset>
						</template>
					</div>
				</div>
				<AllSettings v-else-if="!isSearching" :configs="configs" :hash="hash" :modified="modified" @filled="update" @reset="revert" />
			</fieldset>
		</div>
	</div>
</template>
<script setup lang="ts">
import OpenLeftMenu from "@/v8/components/headers/OpenLeftMenu.vue";
import LoadingProgress from "@/v8/components/loading/LoadingProgress.vue";
import { useAppToast } from "@/v8/composables/useAppToast";
import { onUnmounted, ref } from "vue";
import { computed } from "vue";
import SettingsService from "@/services/settings-service";
import { trans } from "laravel-vue-i18n";
import { onMounted } from "vue";
import { useSplitter } from "@/composables/album/splitter";
import ConfigGroup from "@/v8/components/settings/ConfigGroup.vue";
import ConfirmSave from "@/v8/components/settings/ConfirmSave.vue";
import General from "@/v8/components/settings/General.vue";
import AllSettings from "@/v8/components/settings/AllSettings.vue";
import CssJs from "@/v8/components/settings/CssJs.vue";
import { useRoute, useRouter } from "vue-router";
import { watch } from "vue";
import Fieldset from "@/v8/components/forms/basic/Fieldset.vue";
import { useTranslation } from "@/composables/useTranslation";
import SettingsSearchResults from "@/v8/components/settings/SettingsSearchResults.vue";
import { filterConfigCategories, isSettingShown, searchTerms } from "@/v8/utils/settingsSearch";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useSettingsStore } from "@/stores/SettingsState";
import { storeToRefs } from "pinia";
import { useDarkMode } from "@/v8/composables/useDarkMode";

const props = defineProps<{
	tab: string | undefined;
}>();

const toast = useAppToast();
const tab = ref(props.tab ?? ""); // Default to empty string if props.tab is undefined
const router = useRouter();
const route = useRoute();
const isReady = ref(false);
// The configs, the pending edits and the one write at a time live in the store, which every settings field reads (FR-139-10).
const settingsStore = useSettingsStore();
const { configs, hash, modified, is_busy } = storeToRefs(settingsStore);
const { update, revert } = settingsStore;
const content = ref<HTMLFieldSetElement>();

const { spliter } = useSplitter();
const translation = useTranslation();
const { tCatName, tCatDesc } = translation;
const { is_old_style } = storeToRefs(useLycheeStateStore());
const { applyGlobal } = useDarkMode();

// Page state only: never in the URL, gone when the page is left (FR-139-08).
const query = ref("");
const terms = computed(() => searchTerms(query.value));
// Whether the results are shown: it follows the query only while no write runs, so the view never changes on
// unfinished work (FR-139-15). The results keep the terms of the last query with a word until they close.
const isSearching = ref(false);
const resultTerms = ref<string[]>([]);
watch([terms, is_busy], () => {
	if (terms.value.length > 0) {
		resultTerms.value = terms.value;
	}
	if (!is_busy.value) {
		isSearching.value = terms.value.length > 0;
	}
});
// The results list expert settings too, locked while Expert Mode is off (FR-139-04).
const matches = computed(() =>
	isSearching.value
		? filterConfigCategories(configs.value ?? [], resultTerms.value, translation, (c) =>
				isSettingShown(c, { isOldStyle: is_old_style.value, isExpertShown: true }),
			)
		: [],
);

// Bound on the field only, so an Escape in a result's control (closing a select) keeps the query;
// an Escape that ends an input method composition belongs to it, as in `blurOnEscape`.
function clearQuery(event: KeyboardEvent) {
	if (!event.isComposing) {
		query.value = "";
	}
}

const allConfigs = computed(() => configs.value?.flatMap((c) => c.configs) ?? []);

// The sidebar entry of the section currently shown is coloured primary, matching the legend of
// that section's fieldset on the right.
function navItemClass(cat: string): string {
	return tab.value === cat ? "text-primary-700 dark:text-primary font-semibold" : "";
}

const isCollapsed = computed(() => {
	return !isSearching.value && (tab.value === "" || tab.value === "CssJs");
});

const hasExperts = computed(() => {
	if (configs.value === undefined) {
		return false;
	}
	if (tab.value === "all" || isSearching.value) {
		return true;
	}

	return configs.value?.filter((c) => c.cat === tab.value).some((c) => c.configs.some((config) => config.is_expert));
});

const menuGroups = computed(() => {
	if (configs.value === undefined) {
		return [];
	}

	const categories = spliter(
		configs.value,
		(c) => {
			if (c.priority < 10) {
				return "system";
			}
			if (c.priority < 100) {
				return "modules";
			}
			return "advanced";
		},
		(c) => {
			if (c.priority < 10) {
				return "settings.groups.system";
			}
			if (c.priority < 100) {
				return "settings.groups.modules";
			}
			return "settings.groups.advanced";
		},
	);

	return categories.map((c) => ({
		header: c.header,
		items: c.data.map((item) => ({
			cat: item.cat,
			label: tCatName({ key: item.cat, name: item.name }),
		})),
	}));
});

function save() {
	if (modified.value.length === 0) {
		return;
	}
	// Copies: `update` changes entries in place, and an edit arriving meanwhile must stay pending (FR-139-17).
	const sent = modified.value.map((e) => ({ key: e.key, value: e.value ?? "" }));
	settingsStore
		.write(sent, () => SettingsService.setConfigs({ configs: sent }).then((response) => response.data))
		.then((done) => {
			if (done) {
				applyColorScheme(sent);
				toast.add({
					severity: "success",
					summary: trans("settings.toasts.change_saved"),
					detail: trans("settings.toasts.details"),
					life: 3000,
				});
			}
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("settings.toasts.error"), detail: e.response?.data?.message, life: 3000 });
		});
}

// Focus comes back only where it was lost: to the control that started the write, else to the search field (FR-139-18).
let focusBeforeBusy: HTMLElement | null = null;
watch(is_busy, async (isBusy) => {
	if (isBusy) {
		focusBeforeBusy = document.activeElement instanceof HTMLElement ? document.activeElement : null;
		return;
	}
	// A task, not `nextTick`: the writer's own `then`, on a promise the page never sees, runs after this flush (Register removes its button).
	await new Promise((resolve) => setTimeout(resolve));
	const active = document.activeElement;
	if (!is_busy.value && (active === null || active === document.body || content.value?.contains(active) === true)) {
		(focusBeforeBusy?.isConnected === true ? focusBeforeBusy : document.getElementById("settingsSearch"))?.focus();
	}
});

// A saved admin default applies at once and drops this browser's own choice (FR-145-06).
function applyColorScheme(sent: App.Http.Resources.Editable.EditableConfigResource[]) {
	const scheme = sent.find((c) => c.key === "color_scheme")?.value;
	if (scheme) {
		applyGlobal(scheme as App.Enum.ColorScheme);
	}
}

// A visit starts and ends with no configs and nothing pending, so other pages' fields show the saved value.
onMounted(() => {
	settingsStore.reset();
	settingsStore.load().catch((e) => {
		toast.add({ severity: "error", summary: trans("settings.toasts.error"), detail: e.response?.data?.message, life: 3000 });
	});
});
onUnmounted(() => settingsStore.reset());

watch(
	() => route.params.tab,
	(newTab, _oldTab) => {
		tab.value = (newTab as string | undefined) ?? "";
		// Switching category swaps the whole panel below the sidebar without a real page
		// navigation, so the browser has no reason to reset scroll on its own - without this the
		// new category opens wherever the previous one had been scrolled to.
		window.scrollTo({ top: 0, behavior: "smooth" });
	},
);
</script>
