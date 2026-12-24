<template>
	<div class="text-sm">
		<div v-if="props.loading" class="flex items-center gap-2 text-muted">
			<LycheeLoadingIcon fast class="text-lg" />
			<span>{{ $t("gallery.c2pa.loading") }}</span>
		</div>
		<div v-else-if="props.failed" class="text-muted" data-part="error">
			<UIcon name="lucide:triangle-alert" class="mr-1" />
			{{ $t("gallery.c2pa.error") }}
		</div>
		<template v-else-if="props.verdict">
			<div class="flex items-center gap-2 font-bold" :class="tone.colour" data-part="state" :data-tone="toneName">
				<UIcon :name="tone.icon" class="text-lg shrink-0" />
				<span>{{ $t(`gallery.c2pa.states.${stateKey}`) }}</span>
			</div>
			<p class="mt-1 text-muted">{{ $t(`gallery.c2pa.sentences.${stateKey}`) }}</p>
			<p v-if="props.verdict.is_ai_generated" class="mt-2 flex items-center gap-2 font-bold text-highlighted" data-part="ai">
				<UIcon name="lucide:sparkles" class="shrink-0" />
				{{ $t("gallery.c2pa.ai_generated") }}
			</p>

			<!-- Every value below comes from the file: plain text only (NFR-138-07). -->
			<dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-muted">
				<template v-for="field in fields" :key="field.name">
					<dt class="font-medium text-highlighted">{{ $t(`gallery.c2pa.fields.${field.name}`) }}</dt>
					<dd class="break-words min-w-0" :data-field="field.name">{{ field.value }}</dd>
				</template>
			</dl>

			<p v-for="notice in notices" :key="notice" class="mt-2 flex gap-2 text-warning-600" data-part="notice">
				<UIcon name="lucide:info" class="shrink-0 mt-0.5" />
				<span>{{ $t(`gallery.c2pa.notices.${notice}`) }}</span>
			</p>
		</template>
	</div>
</template>

<script setup lang="ts">
/**
 * Feature 138, FR-138-14, FR-138-15 (UI-138-02): the Content Credentials of
 * a photo, as a summary: what the validation found, who signed, what made
 * the file and how, and what the verdict does not say. Shown in the details
 * drawer and under the header badge.
 */
import { computed } from "vue";
import { trans } from "laravel-vue-i18n";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import { C2PA_TONES, c2paActionKey, c2paNotices, c2paSourceKey, c2paStateKey, c2paTone, type C2paVerdict } from "@/v8/utils/c2pa";

const props = defineProps<{
	verdict: C2paVerdict | null;
	loading: boolean;
	failed: boolean;
}>();

const toneName = computed(() => c2paTone(props.verdict));
const tone = computed(() => C2PA_TONES[toneName.value]);
const stateKey = computed(() => (props.verdict ? c2paStateKey(props.verdict) : "none"));
const notices = computed(() => (props.verdict ? c2paNotices(props.verdict) : []));

function date(iso: string | null): string | null {
	if (iso === null) {
		return null;
	}
	const parsed = new Date(iso);
	return Number.isNaN(parsed.getTime()) ? null : parsed.toLocaleString();
}

/** The rows of the summary: fields the manifest lacks are left out. */
const fields = computed(() => {
	const verdict = props.verdict;
	if (!verdict || verdict.state === "none" || verdict.state === "remote") {
		return [];
	}
	const sourceKey = c2paSourceKey(verdict.source_type);
	// An unknown signer is what `valid` means: only invalid credentials list their problems.
	const problems = verdict.state === "invalid" ? verdict.failure_codes : [];
	const rows: { name: string; value: string | null }[] = [
		{ name: "signer", value: verdict.signer },
		{ name: "issuer", value: verdict.issuer },
		{ name: "signed_at", value: date(verdict.signed_at) },
		{ name: "generator", value: verdict.generator },
		{ name: "source", value: sourceKey !== null ? trans(sourceKey) : verdict.source_type },
		{ name: "actions", value: verdict.actions.map((action) => actionName(action)).join(", ") },
		{ name: "ingredients", value: String(verdict.ingredients_count) },
		{ name: "problems", value: problems.join(", ") },
		{ name: "checked_at", value: date(verdict.checked_at) },
	];
	return rows.filter((row): row is { name: string; value: string } => row.value !== null && row.value !== "");
});

function actionName(action: string): string {
	const key = c2paActionKey(action);
	return key !== null ? trans(key) : action;
}
</script>
