<template>
	<UModal v-model:open="visible" :dismissible="true" :title="$t('people.birthdate.dialog_title', { name: person.name })">
		<template #body>
			<div class="flex flex-col gap-4">
				<USwitch v-model="isYearOnly" :label="$t('people.birthdate.year_only')" />
				<UFormField v-if="isYearOnly" :label="$t('people.birthdate.year')">
					<UInput v-model="year" inputmode="numeric" maxlength="4" placeholder="1990" class="w-32" />
				</UFormField>
				<UFormField v-else :label="$t('people.birthdate.date')">
					<InputDatePicker v-model="dateValue" :label="$t('people.birthdate.date')" :min-value="MIN_DATE" :max-value="maxDate" />
				</UFormField>
				<p v-if="!isValid && hasInput" class="text-error text-sm">{{ $t("people.birthdate.invalid") }}</p>
				<div class="flex flex-col gap-2">
					<UCheckbox v-model="isBirthdateHidden" :label="$t('people.birthdate.hide_birthdate')" />
					<UCheckbox v-model="isAgeHidden" :label="$t('people.birthdate.hide_age')" />
					<p class="text-muted text-xs">{{ $t("people.birthdate.privacy_note") }}</p>
				</div>
			</div>
		</template>
		<template #footer>
			<div class="flex w-full gap-2">
				<UButton v-if="person.birthdate !== null" color="error" variant="ghost" class="font-bold" :disabled="saving" @click="clear">
					{{ $t("people.birthdate.clear") }}
				</UButton>
				<UButton color="neutral" variant="soft" class="ml-auto font-bold" @click="visible = false">
					{{ $t("people.birthdate.cancel") }}
				</UButton>
				<UButton color="primary" variant="solid" class="font-bold" :disabled="!isValid || saving" @click="save">
					{{ $t("people.birthdate.save") }}
				</UButton>
			</div>
		</template>
	</UModal>
</template>

<script setup lang="ts">
import { computed, ref, shallowRef, watch } from "vue";
import { CalendarDate, parseDate, toCalendarDate, type DateValue } from "@internationalized/date";
import { trans } from "laravel-vue-i18n";
import { useAppToast } from "@/v8/composables/useAppToast";
import PeopleService from "@/services/people-service";
import { birthdateInput, todayString } from "@/utils/personAge";
import InputDatePicker from "@/v8/components/forms/basic/InputDatePicker.vue";

// Feature 128, FR-128-13, UI-128-03: birthdate and its two hide switches.
const props = defineProps<{
	person: App.Http.Resources.Models.PersonResource;
}>();

const visible = defineModel<boolean>("open", { default: false });
const emits = defineEmits<{
	saved: [person: App.Http.Resources.Models.PersonResource];
}>();

const toast = useAppToast();
// Refreshed on each opening: the dialog stays mounted across days.
const today = ref(todayString());
const isYearOnly = ref(false);
const year = ref("");
const dateValue = shallowRef<DateValue | undefined>(undefined);
// `YYYY-MM-DD`, or empty while the picker holds no complete date.
const date = computed(() => (dateValue.value === undefined ? "" : toCalendarDate(dateValue.value).toString()));
const MIN_DATE = new CalendarDate(1000, 1, 1);
const maxDate = computed(() => parseDate(today.value));
const isBirthdateHidden = ref(false);
const isAgeHidden = ref(false);
const saving = ref(false);

const birthdate = computed(() => birthdateInput(isYearOnly.value, year.value, date.value, today.value));
const isValid = computed(() => birthdate.value !== null);
// Only the field on screen counts for the "invalid" hint.
const hasInput = computed(() => (isYearOnly.value ? year.value : date.value) !== "");

// Start from the stored values each time the dialog opens.
watch(
	visible,
	(open) => {
		if (!open) {
			return;
		}
		today.value = todayString();
		const stored = props.person.birthdate ?? "";
		isYearOnly.value = stored.length === 4;
		year.value = stored.slice(0, 4);
		dateValue.value = stored.length === 10 ? parseDate(stored) : undefined;
		isBirthdateHidden.value = props.person.is_birthdate_hidden;
		isAgeHidden.value = props.person.is_age_hidden;
	},
	{ immediate: true },
);

function send(data: { birthdate: string | null; is_birthdate_hidden?: boolean; is_age_hidden?: boolean }) {
	saving.value = true;
	PeopleService.update(props.person.id, data)
		.then((response) => {
			visible.value = false;
			toast.add({ severity: "success", summary: trans("toasts.success"), life: 3000 });
			emits("saved", response.data);
		})
		.catch((e) => {
			toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response?.data?.message, life: 3000 });
		})
		.finally(() => {
			saving.value = false;
		});
}

function save() {
	if (birthdate.value === null) {
		return;
	}
	send({ birthdate: birthdate.value, is_birthdate_hidden: isBirthdateHidden.value, is_age_hidden: isAgeHidden.value });
}

function clear() {
	send({ birthdate: null });
}
</script>
