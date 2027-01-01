<template>
	<UHeader :toggle="false">
		<template #left>
			<OpenLeftMenu />
		</template>
		{{ $t("watermark.preview.title") }}
	</UHeader>

	<!-- SE / SE Preview gate -->
	<div v-if="!isSeAvailable" class="max-w-5xl mx-auto mt-8 px-4 text-center">
		<UIcon name="lucide:lock" class="text-5xl text-muted mb-4" />
		<p class="text-muted">{{ $t("watermark.preview.se_required") }}</p>
	</div>

	<div v-else class="max-w-7xl mx-auto mt-4 px-4 pb-10 flex flex-col xl:flex-row gap-6">
		<!-- ─────────────── LEFT: Settings Panel ─────────────── -->
		<div class="w-full xl:w-96 shrink-0 flex flex-col gap-4">
			<!-- Watermark settings -->
			<Fieldset :legend="$t('watermark.preview.section_settings')">
				<div class="flex flex-col gap-4">
					<!-- Watermark photo ID -->
					<div class="flex flex-col gap-1">
						<label class="text-sm font-medium">{{ $t("watermark.preview.watermark_photo_id") }}</label>
						<div class="flex gap-2">
							<UInput
								v-model="watermarkPhotoId"
								:placeholder="$t('watermark.preview.watermark_photo_id_placeholder')"
								class="flex-1 text-sm"
								:ui="{ trailing: 'pe-1' }"
								@keydown.enter="loadWatermarkImage"
							>
								<template #trailing>
									<SiteImageUpload @uploaded="(image) => uploaded(image, 'light')" />
								</template>
							</UInput>
							<UTooltip :text="$t('watermark.preview.load')">
								<UButton
									icon="lucide:refresh-cw"
									color="neutral"
									variant="ghost"
									:aria-label="$t('watermark.preview.load')"
									@click="refresh(watermarkPhotoId, loadWatermarkImage)"
								/>
							</UTooltip>
						</div>
						<small class="text-muted text-xs">{{ $t("watermark.preview.watermark_photo_id_hint") }}</small>
						<small v-if="watermarkLoadError" class="text-error text-xs">{{ $t("watermark.preview.watermark_load_error") }}</small>
					</div>

					<!-- Dark watermark photo ID -->
					<div class="flex flex-col gap-1">
						<label class="text-sm font-medium">{{ $t("watermark.preview.watermark_photo_id_dark") }}</label>
						<div class="flex gap-2">
							<UInput
								v-model="watermarkPhotoIdDark"
								:placeholder="$t('watermark.preview.watermark_photo_id_placeholder')"
								class="flex-1 text-sm"
								:ui="{ trailing: 'pe-1' }"
								@keydown.enter="loadDarkWatermarkImage"
							>
								<template #trailing>
									<SiteImageUpload @uploaded="(image) => uploaded(image, 'dark')" />
								</template>
							</UInput>
							<UTooltip :text="$t('watermark.preview.load')">
								<UButton
									icon="lucide:refresh-cw"
									color="neutral"
									variant="ghost"
									:aria-label="$t('watermark.preview.load')"
									@click="refresh(watermarkPhotoIdDark, loadDarkWatermarkImage)"
								/>
							</UTooltip>
						</div>
						<small class="text-muted text-xs">{{ $t("watermark.preview.watermark_photo_id_dark_hint") }}</small>
						<small v-if="darkWatermarkLoadError" class="text-error text-xs">{{ $t("watermark.preview.watermark_load_error") }}</small>
					</div>

					<!-- Size slider -->
					<div class="flex flex-col gap-1">
						<label for="watermarkSize" class="text-sm font-medium">{{
							$t("watermark.preview.size", { value: String(watermarkSize) })
						}}</label>
						<input
							id="watermarkSize"
							type="range"
							min="1"
							max="100"
							class="w-full accent-primary-500"
							:value="String(watermarkSize)"
							@input="watermarkSize = updateNumberInput($event.target)"
						/>
					</div>

					<!-- Opacity slider -->
					<div class="flex flex-col gap-1">
						<label for="watermarkOpacity" class="text-sm font-medium">{{
							$t("watermark.preview.opacity", { value: String(watermarkOpacity) })
						}}</label>
						<input
							id="watermarkOpacity"
							type="range"
							min="1"
							max="100"
							class="w-full accent-primary-500"
							:value="String(watermarkOpacity)"
							@input="watermarkOpacity = updateNumberInput($event.target)"
						/>
					</div>

					<!-- Position grid -->
					<div class="flex flex-col gap-1">
						<span id="watermarkPosition" class="text-sm font-medium">{{ $t("watermark.preview.position") }}</span>
						<div class="grid grid-cols-3 gap-1" dir="ltr" role="group" aria-labelledby="watermarkPosition">
							<UButton
								v-for="pos in positionOptions"
								:key="pos.value"
								:label="pos.label"
								size="xs"
								:color="watermarkPosition === pos.value ? 'primary' : 'neutral'"
								:variant="watermarkPosition === pos.value ? 'solid' : 'ghost'"
								:aria-pressed="watermarkPosition === pos.value"
								class="text-xs"
								@click="setWatermarkPosition(pos.value)"
							/>
						</div>
					</div>
				</div>
			</Fieldset>

			<!-- Shift / offset -->
			<Fieldset :legend="$t('watermark.preview.section_shift')">
				<div class="flex flex-col gap-4">
					<!-- Shift unit -->
					<div class="flex flex-col gap-1">
						<span id="watermarkShiftType" class="text-sm font-medium">{{ $t("watermark.preview.shift_type") }}</span>
						<div class="grid grid-cols-2 gap-1" role="group" aria-labelledby="watermarkShiftType">
							<UButton
								:label="$t('watermark.preview.shift_type_options.relative')"
								size="xs"
								:color="watermarkShiftType === 'relative' ? 'primary' : 'neutral'"
								:variant="watermarkShiftType === 'relative' ? 'solid' : 'ghost'"
								:aria-pressed="watermarkShiftType === 'relative'"
								class="text-xs"
								@click="setWatermarkShiftType('relative')"
							/>
							<UButton
								:label="$t('watermark.preview.shift_type_options.absolute')"
								size="xs"
								:color="watermarkShiftType === 'absolute' ? 'primary' : 'neutral'"
								:variant="watermarkShiftType === 'absolute' ? 'solid' : 'ghost'"
								:aria-pressed="watermarkShiftType === 'absolute'"
								class="text-xs"
								@click="setWatermarkShiftType('absolute')"
							/>
						</div>
						<small class="text-muted text-xs">{{ $t("watermark.preview.shift_type_hint") }}</small>
					</div>

					<!-- Input mode toggle -->
					<div class="flex justify-end">
						<UButton
							:label="
								shiftInputMode === 'slider'
									? $t('watermark.preview.shift_mode_use_classic')
									: $t('watermark.preview.shift_mode_use_slider')
							"
							:icon="shiftInputMode === 'slider' ? 'lucide:list' : 'lucide:sliders-horizontal'"
							size="xs"
							color="neutral"
							variant="ghost"
							class="text-xs"
							@click="toggleShiftInputMode"
						/>
					</div>

					<!-- Horizontal shift (locked to LTR: "left"/"right" refer to the physical photo, not text direction) -->
					<div class="flex flex-col gap-1">
						<label
							id="watermarkShiftXLabel"
							for="watermarkShiftX"
							class="group text-sm font-medium cursor-pointer select-none w-full"
							@click="sliderX = 0"
						>
							<span class="group-hover:sr-only">{{ $t("watermark.preview.shift_x", { value: String(sliderX) }) }}</span>
							<span class="hidden group-hover:inline" aria-hidden="true">{{ $t("watermark.preview.reset_to_zero") }}</span>
						</label>

						<div v-if="shiftInputMode === 'slider'" class="flex items-center gap-2" dir="ltr">
							<span class="text-xs text-muted w-10 shrink-0 text-right">{{
								$t("watermark.preview.shift_x_direction_options.left")
							}}</span>
							<div class="relative flex-1">
								<div class="pointer-events-none absolute top-0 left-1/2 -translate-x-1/2 h-full w-px bg-muted/50" />
								<input
									id="watermarkShiftX"
									type="range"
									min="-100"
									max="100"
									step="1"
									class="w-full accent-primary-500"
									:value="String(sliderX)"
									@input="sliderX = updateNumberInput($event.target)"
								/>
							</div>
							<span class="text-xs text-muted w-10 shrink-0">{{ $t("watermark.preview.shift_x_direction_options.right") }}</span>
						</div>

						<div v-else class="flex gap-2 items-center">
							<UInputNumber id="watermarkShiftX" v-model="watermarkShiftX" :min="0" class="w-24" />
							<div class="grid grid-cols-2 gap-1 flex-1" role="group" aria-labelledby="watermarkShiftXLabel">
								<UButton
									:label="$t('watermark.preview.shift_x_direction_options.left')"
									size="xs"
									:color="watermarkShiftXDirection === 'left' ? 'primary' : 'neutral'"
									:variant="watermarkShiftXDirection === 'left' ? 'solid' : 'ghost'"
									:aria-pressed="watermarkShiftXDirection === 'left'"
									class="text-xs"
									@click="setWatermarkShiftXDirection('left')"
								/>
								<UButton
									:label="$t('watermark.preview.shift_x_direction_options.right')"
									size="xs"
									:color="watermarkShiftXDirection === 'right' ? 'primary' : 'neutral'"
									:variant="watermarkShiftXDirection === 'right' ? 'solid' : 'ghost'"
									:aria-pressed="watermarkShiftXDirection === 'right'"
									class="text-xs"
									@click="setWatermarkShiftXDirection('right')"
								/>
							</div>
						</div>
					</div>

					<!-- Vertical shift (locked to LTR: layout only, "up"/"down" text is unaffected by direction) -->
					<div class="flex flex-col gap-1" dir="ltr">
						<label
							id="watermarkShiftYLabel"
							for="watermarkShiftY"
							class="group text-sm font-medium cursor-pointer select-none w-full"
							@click="sliderY = 0"
						>
							<span class="group-hover:sr-only">{{ $t("watermark.preview.shift_y", { value: String(sliderY) }) }}</span>
							<span class="hidden group-hover:inline" aria-hidden="true">{{ $t("watermark.preview.reset_to_zero") }}</span>
						</label>

						<div v-if="shiftInputMode === 'slider'" class="flex items-center gap-2" dir="ltr">
							<span class="text-xs text-muted w-10 shrink-0 text-right">{{
								$t("watermark.preview.shift_y_direction_options.down")
							}}</span>
							<div class="relative flex-1">
								<div class="pointer-events-none absolute top-0 left-1/2 -translate-x-1/2 h-full w-px bg-muted/50" />
								<input
									id="watermarkShiftY"
									type="range"
									min="-100"
									max="100"
									step="1"
									class="w-full accent-primary-500"
									:value="String(sliderY)"
									@input="sliderY = updateNumberInput($event.target)"
								/>
							</div>
							<span class="text-xs text-muted w-10 shrink-0">{{ $t("watermark.preview.shift_y_direction_options.up") }}</span>
						</div>

						<div v-else class="flex gap-2 items-center">
							<UInputNumber id="watermarkShiftY" v-model="watermarkShiftY" :min="0" class="w-24" />
							<div class="grid grid-cols-2 gap-1 flex-1" role="group" aria-labelledby="watermarkShiftYLabel">
								<UButton
									:label="$t('watermark.preview.shift_y_direction_options.up')"
									size="xs"
									:color="watermarkShiftYDirection === 'up' ? 'primary' : 'neutral'"
									:variant="watermarkShiftYDirection === 'up' ? 'solid' : 'ghost'"
									:aria-pressed="watermarkShiftYDirection === 'up'"
									class="text-xs"
									@click="setWatermarkShiftYDirection('up')"
								/>
								<UButton
									:label="$t('watermark.preview.shift_y_direction_options.down')"
									size="xs"
									:color="watermarkShiftYDirection === 'down' ? 'primary' : 'neutral'"
									:variant="watermarkShiftYDirection === 'down' ? 'solid' : 'ghost'"
									:aria-pressed="watermarkShiftYDirection === 'down'"
									class="text-xs"
									@click="setWatermarkShiftYDirection('down')"
								/>
							</div>
						</div>
					</div>
				</div>
			</Fieldset>
		</div>

		<!-- ─────────────── RIGHT: Live Preview ─────────────── -->
		<div class="flex-1 flex flex-col gap-4">
			<Fieldset :legend="$t('watermark.preview.section_preview')" class="h-full">
				<div class="flex flex-col gap-4">
					<!-- Preview background photo -->
					<div class="flex flex-col gap-2">
						<label class="text-sm font-medium">{{ $t("watermark.preview.preview_photo_id") }}</label>
						<div class="flex gap-2">
							<UInput
								v-model="previewPhotoId"
								:placeholder="$t('watermark.preview.preview_photo_id_placeholder')"
								class="flex-1 text-sm"
								@keydown.enter="loadPreviewPhoto"
							/>
							<UTooltip :text="$t('watermark.preview.load')">
								<UButton
									icon="lucide:refresh-cw"
									color="neutral"
									variant="ghost"
									:aria-label="$t('watermark.preview.load')"
									@click="loadPreviewPhoto"
								/>
							</UTooltip>
						</div>
						<small class="text-muted text-xs">{{ $t("watermark.preview.preview_photo_id_hint") }}</small>
						<small v-if="previewLoadError" class="text-error text-xs">{{ $t("watermark.preview.photo_load_error") }}</small>
					</div>

					<!-- Light / dark switch (Feature 140) -->
					<div v-if="isToneChoiceShown" class="flex flex-col gap-2">
						<span id="previewTone" class="text-sm font-medium">{{ $t("watermark.preview.tone") }}</span>
						<UFieldGroup role="group" aria-labelledby="previewTone">
							<UButton
								v-for="tone in TONES"
								:key="tone"
								size="xs"
								:color="previewTone === tone ? 'primary' : 'neutral'"
								:variant="previewTone === tone ? 'solid' : 'outline'"
								:aria-pressed="previewTone === tone"
								@click="previewTone = tone"
								>{{ $t(`watermark.preview.tone_options.${tone}`) }}</UButton
							>
						</UFieldGroup>
					</div>

					<!-- No watermark image configured -->
					<div v-if="!watermarkImageUrl" class="flex flex-col items-center justify-center py-16 text-muted gap-3">
						<UIcon name="lucide:image" class="text-4xl" />
						<p class="text-sm text-center">{{ $t("watermark.preview.no_watermark_image") }}</p>
					</div>

					<!-- Preview canvas: always dark, so it takes the dark theme colours. -->
					<div
						v-else
						class="dark w-full overflow-hidden rounded flex items-center justify-center"
						style="min-height: 400px; background: #1e1e1e"
					>
						<!-- A box the size of the shown photo, so the overlay sits and is measured on the photo, not on the empty area around it. -->
						<div ref="photoBox" class="relative w-full overflow-hidden" :style="photoBoxStyle">
							<!-- Background photo or placeholder -->
							<img
								v-if="previewPhotoUrl"
								ref="previewImg"
								:src="previewPhotoUrl"
								class="block w-full h-auto"
								alt="Preview background"
								@load="onPhotoLoad"
							/>
							<div v-else class="flex flex-col items-center justify-center text-muted gap-2" style="min-height: 400px">
								<UIcon name="lucide:image" class="text-5xl opacity-30" />
								<p class="text-sm text-center px-4">{{ $t("watermark.preview.no_preview_photo") }}</p>
							</div>

							<!-- The light image, unseen: the brightness is measured under its area whichever image is shown, as on the server. -->
							<img
								v-if="isToneChoiceShown"
								ref="lightImg"
								:src="watermarkImageUrl ?? undefined"
								class="absolute invisible pointer-events-none"
								:style="watermarkStyle"
								alt=""
								aria-hidden="true"
								@load="measure"
								@error="onWatermarkImageError('light')"
							/>

							<!-- Watermark overlay -->
							<img
								:src="overlayUrl ?? undefined"
								class="absolute pointer-events-none"
								:class="{ invisible: !previewPhotoUrl }"
								:style="watermarkStyle"
								alt="Watermark"
								@error="onWatermarkImageError(shownTone)"
							/>
						</div>
					</div>

					<p v-if="isToneChoiceShown && previewPhotoUrl" class="text-xs" :class="luma === null ? 'text-toned' : 'text-muted'">
						<UIcon v-if="luma === null" name="lucide:triangle-alert" class="align-middle text-warning" />
						{{ brightnessLine }}
					</p>

					<p class="text-muted text-xs text-center">{{ $t("watermark.preview.disclaimer") }}</p>
				</div>
			</Fieldset>

			<!-- Save -->
			<div class="flex flex-col items-end gap-1">
				<UButton
					variant="solid"
					:label="$t('watermark.preview.save')"
					:loading="saving"
					:disabled="!is_se_enabled || !isLoaded"
					icon="lucide:save"
					color="primary"
					@click="save"
				/>
				<small v-if="!is_se_enabled" class="text-muted text-xs">{{ $t("watermark.preview.save_requires_se") }}</small>
			</div>
		</div>
	</div>
</template>

<script lang="ts" setup>
import { ref, computed, watch, type Ref } from "vue";
import { trans } from "laravel-vue-i18n";
import { storeToRefs } from "pinia";
import { useResizeObserver } from "@vueuse/core";
import OpenLeftMenu from "@/v8/components/headers/OpenLeftMenu.vue";
import Fieldset from "@/v8/components/forms/basic/Fieldset.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { useAppToast } from "@/v8/composables/useAppToast";
import SettingsService from "@/services/settings-service";
import ModerationService from "@/services/moderation-service";
import { chooseTone, meanLuma } from "@/v8/utils/watermarkTone";
import SiteImageUpload from "@/v8/components/forms/settings/SiteImageUpload.vue";
import { isSiteImage, useSiteImagesStore } from "@/stores/SiteImagesState";

const lycheeStore = useLycheeStateStore();
const toast = useAppToast();
const siteImages = useSiteImagesStore();
const { is_se_enabled, is_se_preview_enabled } = storeToRefs(lycheeStore);

const isSeAvailable = computed(() => is_se_enabled.value || is_se_preview_enabled.value);

// Settings state
// Save stays off until the settings are loaded: it would overwrite them with the default form.
const isLoaded = ref(false);
const watermarkPhotoId = ref("");
const watermarkPhotoIdDark = ref("");
// Sent on Save only when changed: changing it flushes every cached photo listing (FR-140-09).
const loadedPhotoIdDark = ref("");
// Sent on Save only when changed: the page left open must not write back a site image replaced elsewhere since (FR-146-09).
const loadedPhotoId = ref("");
const watermarkAutoColor = ref(false);
const watermarkDarkThreshold = ref(55);
const watermarkSize = ref(50);
const watermarkOpacity = ref(75);
const watermarkPosition = ref<App.Enum.WatermarkPosition>("center");
const watermarkShiftType = ref<App.Enum.ShiftType>("relative");
const watermarkShiftX = ref(0);
const watermarkShiftXDirection = ref<App.Enum.ShiftX>("right");
const watermarkShiftY = ref(0);
const watermarkShiftYDirection = ref<App.Enum.ShiftY>("up");
const shiftInputMode = ref<"slider" | "classic">("slider");

function setWatermarkPosition(pos: App.Enum.WatermarkPosition) {
	watermarkPosition.value = pos;
}
function setWatermarkShiftType(type: App.Enum.ShiftType) {
	watermarkShiftType.value = type;
}
function setWatermarkShiftXDirection(dir: App.Enum.ShiftX) {
	watermarkShiftXDirection.value = dir;
}
function setWatermarkShiftYDirection(dir: App.Enum.ShiftY) {
	watermarkShiftYDirection.value = dir;
}
function toggleShiftInputMode() {
	shiftInputMode.value = shiftInputMode.value === "slider" ? "classic" : "slider";
}
function updateNumberInput(target: EventTarget | null): number {
	return Number((target as HTMLInputElement).value);
}

// Single signed slider (-100..100) standing in for the magnitude + direction pair: negative
// values map to "left"/"down", positive values map to "right"/"up".
const sliderX = computed<number>({
	get: () => (watermarkShiftXDirection.value === "left" ? -watermarkShiftX.value : watermarkShiftX.value),
	set: (v) => {
		watermarkShiftXDirection.value = v < 0 ? "left" : "right";
		watermarkShiftX.value = Math.abs(v);
	},
});
const sliderY = computed<number>({
	get: () => (watermarkShiftYDirection.value === "down" ? -watermarkShiftY.value : watermarkShiftY.value),
	set: (v) => {
		watermarkShiftYDirection.value = v < 0 ? "down" : "up";
		watermarkShiftY.value = Math.abs(v);
	},
});

// Preview state
const watermarkImageUrl = ref<string | null>(null);
const watermarkLoadError = ref(false);
const darkWatermarkImageUrl = ref<string | null>(null);
const darkWatermarkLoadError = ref(false);
const previewPhotoId = ref("");
const previewPhotoUrl = ref<string | null>(null);
const previewLoadError = ref(false);
const saving = ref(false);

const positionOptions: { value: App.Enum.WatermarkPosition; label: string }[] = [
	{ value: "top-left", label: trans("watermark.preview.position_options.top-left") },
	{ value: "top", label: trans("watermark.preview.position_options.top") },
	{ value: "top-right", label: trans("watermark.preview.position_options.top-right") },
	{ value: "left", label: trans("watermark.preview.position_options.left") },
	{ value: "center", label: trans("watermark.preview.position_options.center") },
	{ value: "right", label: trans("watermark.preview.position_options.right") },
	{ value: "bottom-left", label: trans("watermark.preview.position_options.bottom-left") },
	{ value: "bottom", label: trans("watermark.preview.position_options.bottom") },
	{ value: "bottom-right", label: trans("watermark.preview.position_options.bottom-right") },
];

// Signed shift amount, expressed in the unit matching `watermarkShiftType` (% of the preview
// canvas for "relative", raw CSS px for "absolute" — mirrors ShiftX/ShiftY direction signs used
// by CoordinateCalculator::apply_shift() on the backend: right/down are positive.
const shiftXCss = computed(() => {
	const signed = (watermarkShiftXDirection.value === "left" ? -1 : 1) * watermarkShiftX.value;
	return watermarkShiftType.value === "relative" ? `${signed}%` : `${signed}px`;
});
const shiftYCss = computed(() => {
	const signed = (watermarkShiftYDirection.value === "up" ? -1 : 1) * watermarkShiftY.value;
	return watermarkShiftType.value === "relative" ? `${signed}%` : `${signed}px`;
});

const watermarkStyle = computed(() => {
	const opacity = watermarkOpacity.value / 100;
	const size = watermarkSize.value;
	const pos = watermarkPosition.value;
	const sx = shiftXCss.value;
	const sy = shiftYCss.value;

	const base = `opacity: ${opacity}; width: ${size}%; max-width: ${size}%; object-fit: contain; position: absolute;`;

	// left/right/top/bottom are additive with the configured shift; right/bottom are inverted
	// since increasing "right"/"bottom" moves the element towards the center, not away from it.
	// Each is wrapped in clamp(0%, ..., 100%), mirroring the backend's own bounds check
	// (CoordinateCalculator::apply_shift() clamps the shifted coordinate to [0, image_dimension])
	// so a large shift can't push the watermark's anchor edge past the photo in the preview
	// when it wouldn't be allowed to in the real output.
	const positionMap: Record<App.Enum.WatermarkPosition, string> = {
		"top-left": `top: clamp(0%, calc(0% + ${sy}), 100%); left: clamp(0%, calc(0% + ${sx}), 100%);`,
		top: `top: clamp(0%, calc(0% + ${sy}), 100%); left: clamp(0%, calc(50% + ${sx}), 100%); transform: translateX(-50%);`,
		"top-right": `top: clamp(0%, calc(0% + ${sy}), 100%); right: clamp(0%, calc(0% - ${sx}), 100%);`,
		left: `top: clamp(0%, calc(50% + ${sy}), 100%); left: clamp(0%, calc(0% + ${sx}), 100%); transform: translateY(-50%);`,
		center: `top: clamp(0%, calc(50% + ${sy}), 100%); left: clamp(0%, calc(50% + ${sx}), 100%); transform: translate(-50%, -50%);`,
		right: `top: clamp(0%, calc(50% + ${sy}), 100%); right: clamp(0%, calc(0% - ${sx}), 100%); transform: translateY(-50%);`,
		"bottom-left": `bottom: clamp(0%, calc(0% - ${sy}), 100%); left: clamp(0%, calc(0% + ${sx}), 100%);`,
		bottom: `bottom: clamp(0%, calc(0% - ${sy}), 100%); left: clamp(0%, calc(50% + ${sx}), 100%); transform: translateX(-50%);`,
		"bottom-right": `bottom: clamp(0%, calc(0% - ${sy}), 100%); right: clamp(0%, calc(0% - ${sx}), 100%);`,
	};

	return base + " " + positionMap[pos];
});

// Light / dark choice (Feature 140, FR-140-10). A photo's own field is not applied here.
const TONES: App.Enum.WatermarkTone[] = ["auto", "light", "dark"];
const previewTone = ref<App.Enum.WatermarkTone>("auto");
const photoBox = ref<HTMLElement | null>(null);
const previewImg = ref<HTMLImageElement | null>(null);
const lightImg = ref<HTMLImageElement | null>(null);
const luma = ref<number | null>(null);

const isToneChoiceShown = computed(() => watermarkAutoColor.value && watermarkImageUrl.value !== null && darkWatermarkImageUrl.value !== null);
const shownTone = computed(() => {
	if (!isToneChoiceShown.value) {
		return "light";
	}
	return previewTone.value === "auto" ? chooseTone(luma.value, watermarkDarkThreshold.value) : previewTone.value;
});
const overlayUrl = computed(() => (shownTone.value === "dark" ? darkWatermarkImageUrl.value : watermarkImageUrl.value));
const brightnessLine = computed(() => {
	if (luma.value === null) {
		return trans("watermark.preview.brightness_unavailable");
	}
	const key = chooseTone(luma.value, watermarkDarkThreshold.value) === "dark" ? "brightness_dark" : "brightness_light";
	return trans(`watermark.preview.${key}`, { value: String(Math.round(luma.value)), threshold: String(watermarkDarkThreshold.value) });
});

// Aspect ratio of the shown photo: its box keeps the photo at most 600 px high, as wide as the preview otherwise.
const photoRatio = ref<number | null>(null);
const photoBoxStyle = computed(() => (previewPhotoUrl.value && photoRatio.value ? { maxWidth: `${600 * photoRatio.value}px` } : undefined));

function onPhotoLoad() {
	const photo = previewImg.value;
	photoRatio.value = photo !== null && photo.naturalHeight > 0 ? photo.naturalWidth / photo.naturalHeight : null;
	measure();
}

/** Mean luma of the displayed photo under the light image's area (DO-140-07); null when it cannot be read. */
function measure() {
	luma.value = null;
	const photo = previewImg.value;
	const mark = lightImg.value;
	if (!isToneChoiceShown.value || photo === null || mark === null || photo.naturalWidth === 0) {
		return;
	}
	try {
		// The photo fills its box with its own aspect ratio: one scale maps the box to the photo's pixels.
		const box = photo.getBoundingClientRect();
		const scale = box.width / photo.naturalWidth;
		const area = mark.getBoundingClientRect();
		const x0 = Math.max(0, Math.floor((area.left - box.left) / scale));
		const y0 = Math.max(0, Math.floor((area.top - box.top) / scale));
		const x1 = Math.min(photo.naturalWidth, Math.ceil((area.right - box.left) / scale));
		const y1 = Math.min(photo.naturalHeight, Math.ceil((area.bottom - box.top) / scale));
		if (!(x1 > x0 && y1 > y0)) {
			return;
		}
		const canvas = document.createElement("canvas");
		canvas.width = x1 - x0;
		canvas.height = y1 - y0;
		const context = canvas.getContext("2d");
		if (context === null) {
			return;
		}
		context.drawImage(photo, x0, y0, canvas.width, canvas.height, 0, 0, canvas.width, canvas.height);
		luma.value = meanLuma(context.getImageData(0, 0, canvas.width, canvas.height));
	} catch {
		// A photo from another origin taints the canvas (UI-140-03).
		luma.value = null;
	}
}

watch([watermarkStyle, isToneChoiceShown, photoBoxStyle], measure, { flush: "post" });
// A resize moves an absolute shift over other pixels of the photo.
useResizeObserver(photoBox, () => measure());

/** Latest request per image: an older answer, success or failure, must not replace a newer one. */
const latestRequests = new Map<Ref<string | null>, number>();

function loadOriginal(photoId: string, imageUrl: Ref<string | null>, loadError: Ref<boolean>) {
	const request = (latestRequests.get(imageUrl) ?? 0) + 1;
	latestRequests.set(imageUrl, request);
	const isLatest = () => latestRequests.get(imageUrl) === request;
	const id = photoId.trim();
	if (!id) {
		imageUrl.value = null;
		loadError.value = false;
		return;
	}

	// A site image is no photo: it shows the URL the page knows for it (FR-146-09).
	if (isSiteImage(id)) {
		imageUrl.value = siteImages.urls[id] ?? null;
		loadError.value = imageUrl.value === null;
		return;
	}

	loadError.value = false;
	ModerationService.getPhoto(id)
		.then((resp) => {
			if (!isLatest()) {
				return;
			}
			// The Watermarker stamps the original: a smaller variant may be a square, opaque thumb crop.
			const url = resp.data.size_variants.original?.url ?? null;
			imageUrl.value = url;
			if (!url) {
				loadError.value = true;
			}
		})
		.catch(() => {
			if (!isLatest()) {
				return;
			}
			imageUrl.value = null;
			loadError.value = true;
		});
}

function loadWatermarkImage() {
	loadOriginal(watermarkPhotoId.value, watermarkImageUrl, watermarkLoadError);
}

function loadDarkWatermarkImage() {
	loadOriginal(watermarkPhotoIdDark.value, darkWatermarkImageUrl, darkWatermarkLoadError);
}

/** A saved site image's URL may be a temporary S3 link: refresh takes a fresh one first; an unsaved upload keeps its URL (FR-146-09). */
function refresh(photoId: string, load: () => void) {
	if (!isSiteImage(photoId.trim())) {
		load();
		return;
	}
	SettingsService.getAll()
		.then((resp) => siteImages.rememberConfigs(resp.data))
		.finally(load);
}

function uploaded(image: App.Http.Resources.Models.SiteImageResource, tone: "light" | "dark") {
	if (tone === "dark") {
		watermarkPhotoIdDark.value = image.value;
		loadDarkWatermarkImage();
		return;
	}
	watermarkPhotoId.value = image.value;
	loadWatermarkImage();
}

/** A format the browser cannot decode (e.g. JPEG XL) fails like a missing image instead of showing a broken one. */
function onWatermarkImageError(tone: "light" | "dark") {
	if (tone === "dark") {
		darkWatermarkImageUrl.value = null;
		darkWatermarkLoadError.value = true;
		return;
	}
	watermarkImageUrl.value = null;
	watermarkLoadError.value = true;
}

function loadPreviewPhoto() {
	const id = previewPhotoId.value.trim();
	if (!id) {
		previewPhotoUrl.value = null;
		previewLoadError.value = false;
		return;
	}

	previewLoadError.value = false;
	ModerationService.getPhoto(id)
		.then((resp) => {
			const photo = resp.data;
			const url =
				photo.size_variants.medium?.url ??
				photo.size_variants.small?.url ??
				photo.size_variants.thumb2x?.url ??
				photo.size_variants.thumb?.url ??
				photo.size_variants.original?.url ??
				null;
			previewPhotoUrl.value = url;
			if (!url) {
				previewLoadError.value = true;
			}
		})
		.catch(() => {
			previewPhotoUrl.value = null;
			previewLoadError.value = true;
		});
}

function save() {
	if (!isLoaded.value) {
		return;
	}
	saving.value = true;
	const darkId = watermarkPhotoIdDark.value.trim();
	const dark = darkId !== loadedPhotoIdDark.value ? [{ key: "watermark_photo_id_dark", value: darkId }] : [];
	const lightId = watermarkPhotoId.value.trim();
	const light = lightId !== loadedPhotoId.value ? [{ key: "watermark_photo_id", value: lightId }] : [];
	SettingsService.setConfigs({
		configs: [
			...dark,
			...light,
			{ key: "watermark_size", value: String(watermarkSize.value) },
			{ key: "watermark_opacity", value: String(watermarkOpacity.value) },
			{ key: "watermark_position", value: watermarkPosition.value },
			{ key: "watermark_shift_type", value: watermarkShiftType.value },
			{ key: "watermark_shift_x", value: String(watermarkShiftX.value) },
			{ key: "watermark_shift_x_direction", value: watermarkShiftXDirection.value },
			{ key: "watermark_shift_y", value: String(watermarkShiftY.value) },
			{ key: "watermark_shift_y_direction", value: watermarkShiftYDirection.value },
		],
	})
		.then(() => {
			loadedPhotoIdDark.value = darkId;
			loadedPhotoId.value = lightId;
			toast.add({ severity: "success", summary: trans("watermark.preview.saved"), life: 3000 });
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("watermark.preview.save_error"), detail: e?.response?.data?.message, life: 5000 });
		})
		.finally(() => {
			saving.value = false;
		});
}

function loadSettings() {
	SettingsService.getAll().then((resp) => {
		const allCategories = resp.data as App.Http.Resources.Models.ConfigCategoryResource[];
		siteImages.rememberConfigs(allCategories);
		const watermarkerCat = allCategories.find((c) => c.cat === "Mod Watermarker");
		if (!watermarkerCat) {
			return;
		}
		watermarkerCat.configs.forEach((config) => {
			if (config.key === "watermark_photo_id") {
				watermarkPhotoId.value = config.value ?? "";
				loadedPhotoId.value = watermarkPhotoId.value;
				if (watermarkPhotoId.value) {
					loadWatermarkImage();
				}
			} else if (config.key === "watermark_photo_id_dark") {
				watermarkPhotoIdDark.value = config.value ?? "";
				loadedPhotoIdDark.value = watermarkPhotoIdDark.value;
				if (watermarkPhotoIdDark.value) {
					loadDarkWatermarkImage();
				}
			} else if (config.key === "watermark_auto_color") {
				watermarkAutoColor.value = config.value === "1";
			} else if (config.key === "watermark_dark_threshold") {
				watermarkDarkThreshold.value = Number(config.value ?? "55");
			} else if (config.key === "watermark_size") {
				watermarkSize.value = parseInt(config.value ?? "50", 10) || 50;
			} else if (config.key === "watermark_opacity") {
				watermarkOpacity.value = parseInt(config.value ?? "75", 10) || 75;
			} else if (config.key === "watermark_position") {
				watermarkPosition.value = (config.value as App.Enum.WatermarkPosition) ?? "center";
			} else if (config.key === "watermark_shift_type") {
				watermarkShiftType.value = (config.value as App.Enum.ShiftType) ?? "relative";
			} else if (config.key === "watermark_shift_x") {
				watermarkShiftX.value = parseInt(config.value ?? "0", 10) || 0;
			} else if (config.key === "watermark_shift_x_direction") {
				watermarkShiftXDirection.value = (config.value as App.Enum.ShiftX) ?? "right";
			} else if (config.key === "watermark_shift_y") {
				watermarkShiftY.value = parseInt(config.value ?? "0", 10) || 0;
			} else if (config.key === "watermark_shift_y_direction") {
				watermarkShiftYDirection.value = (config.value as App.Enum.ShiftY) ?? "up";
			}
		});
		isLoaded.value = true;
	});
}

// The SE state may arrive after mount, e.g. when the page is opened directly: load the settings once it allows it.
watch(
	isSeAvailable,
	(available) => {
		if (available) {
			loadSettings();
		}
	},
	{ immediate: true },
);
</script>
