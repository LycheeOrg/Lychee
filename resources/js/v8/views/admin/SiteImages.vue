<template>
	<UHeader :toggle="false">
		<template #left>
			<OpenLeftMenu />
		</template>

		{{ $t("settings.site_image.title") }}

		<template #right>
			<UButton :label="$t('settings.all.save')" color="primary" :loading="saving" :disabled="changes.length === 0 || saving" @click="save" />
		</template>
	</UHeader>

	<ul v-if="configs" class="max-w-3xl mx-auto mt-4 px-4 pb-10 divide-y divide-default">
		<li v-for="key in KEYS" :key="key" class="flex items-center gap-3 py-3">
			<img
				v-if="thumbnail(key)"
				:src="thumbnail(key) ?? undefined"
				:alt="$t('settings.site_image.preview')"
				class="size-12 shrink-0 rounded-sm object-contain bg-neutral-400"
			/>
			<span v-else class="size-12 shrink-0 flex items-center justify-center rounded-sm bg-elevated">
				<UIcon name="lucide:image" class="size-6 text-dimmed" />
			</span>
			<div class="flex-1 min-w-0 text-sm">
				<p :class="locked(key) ? 'text-primary' : 'text-highlighted'">{{ label(key) }}</p>
				<p v-if="isBackground(key)" class="text-muted">
					{{ $t("landing_config.field_background_mode") }}: {{ $t(`landing_config.background_mode_options.${mode(key)}`) }}
				</p>
				<p v-if="configs[key] && !otherSource(key)" class="text-muted truncate">{{ draft[key] || $t("settings.site_image.none") }}</p>
				<p v-if="locked(key)" class="text-muted">{{ $t("settings.site_image.requires_se") }}</p>
				<p v-else-if="otherSource(key)" class="text-muted">{{ $t("settings.site_image.to_static") }}</p>
			</div>
			<!-- Hidden while saving: a reset then could bring back a file the save deletes. -->
			<ResetField v-if="changed(key) && !saving" @click="draft[key] = configs[key].value" />
			<!-- Fixed width: the upload buttons stay in one column while a remove button is hidden. -->
			<fieldset :disabled="locked(key) || saving" class="flex w-16 shrink-0">
				<SiteImageUpload @uploaded="(image) => (draft[key] = image.value)" />
				<UTooltip v-if="draft[key] && !otherSource(key)" :text="$t('settings.site_image.remove')">
					<UButton
						icon="lucide:x"
						color="neutral"
						variant="link"
						size="sm"
						:aria-label="$t('settings.site_image.remove')"
						@click="draft[key] = ''"
					/>
				</UTooltip>
			</fieldset>
		</li>
	</ul>
</template>
<script setup lang="ts">
/**
 * Feature 146 (FR-146-14 … FR-146-17): the eight image settings on one page, saved together.
 */
import { computed, ref } from "vue";
import { trans } from "laravel-vue-i18n";
import { storeToRefs } from "pinia";
import OpenLeftMenu from "@/v8/components/headers/OpenLeftMenu.vue";
import ResetField from "@/v8/components/forms/settings/ResetField.vue";
import SiteImageUpload from "@/v8/components/forms/settings/SiteImageUpload.vue";
import SettingsService from "@/services/settings-service";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useSiteImagesStore } from "@/stores/SiteImagesState";
import { useAppToast } from "@/v8/composables/useAppToast";
import { useTranslation } from "@/composables/useTranslation";

const KEYS = [
	"site_logo",
	"landing_logo",
	"landing_header_logo",
	"landing_background_landscape",
	"landing_background_portrait",
	"sm_card_image_url",
	"watermark_photo_id",
	"watermark_photo_id_dark",
];

const lycheeStore = useLycheeStateStore();
lycheeStore.load();
const { is_se_enabled } = storeToRefs(lycheeStore);
const siteImages = useSiteImagesStore();
const toast = useAppToast();
const { tDoc } = useTranslation();

// Every setting of `getAll` by key, as loaded or last saved; `draft` holds the values shown.
const configs = ref<Record<string, App.Http.Resources.Models.ConfigResource>>();
const draft = ref<Record<string, string>>({});
const saving = ref(false);

function fill(categories: App.Http.Resources.Models.ConfigCategoryResource[]) {
	siteImages.rememberConfigs(categories);
	configs.value = Object.fromEntries(categories.flatMap((c) => c.configs).map((c) => [c.key, c]));
	draft.value = Object.fromEntries(KEYS.filter((key) => configs.value![key]).map((key) => [key, configs.value![key].value]));
}

function changed(key: string): boolean {
	return draft.value[key] !== configs.value?.[key]?.value;
}

function isBackground(key: string): boolean {
	return key.startsWith("landing_background_");
}

// The page only ever switches a background to URL, so a changed background is a static one (FR-146-16).
function mode(key: string): string {
	return changed(key) ? "static" : (configs.value?.[`${key}_mode`]?.value ?? "static");
}

// The value belongs to the photo or album source: no thumbnail, no remove.
function otherSource(key: string): boolean {
	return isBackground(key) && mode(key) !== "static";
}

// Without SE preview `getAll` leaves the watermark keys out (FR-146-17).
function locked(key: string): boolean {
	return key.startsWith("watermark_") && !is_se_enabled.value;
}

function label(key: string): string {
	const config = configs.value?.[key];
	return config ? tDoc(config) : trans(`watermark.preview.${key}`);
}

function thumbnail(key: string): string | null {
	const config = configs.value?.[key];
	return config && !otherSource(key) ? siteImages.preview(draft.value[key], config) : null;
}

const changes = computed(() =>
	KEYS.filter(changed).flatMap((key) => {
		const config = { key, value: draft.value[key] };
		return isBackground(key) ? [{ key: `${key}_mode`, value: "static" }, config] : [config];
	}),
);

function save() {
	saving.value = true;
	const sent = { ...draft.value };
	SettingsService.setConfigs({ configs: changes.value })
		.then((response) => {
			// An upload that finished while the request ran stays pending for the next Save.
			const later = Object.fromEntries(KEYS.filter((key) => draft.value[key] !== sent[key]).map((key) => [key, draft.value[key]]));
			fill(response.data);
			Object.assign(draft.value, later);
			toast.add({ severity: "success", summary: trans("settings.toasts.change_saved"), detail: trans("settings.toasts.details"), life: 3000 });
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("settings.toasts.error"), detail: e.response?.data?.message, life: 3000 });
		})
		.finally(() => (saving.value = false));
}

SettingsService.getAll().then((response) => fill(response.data));
</script>
