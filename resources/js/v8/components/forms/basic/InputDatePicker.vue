<template>
	<UInputDate
		ref="inputDate"
		v-model="modelValue"
		:granularity="props.granularity ?? 'day'"
		:min-value="props.minValue"
		:max-value="props.maxValue"
		:disabled="props.disabled"
		:color="props.color"
		:highlight="props.highlight"
		:locale="locale"
		:aria-label="props.label"
	>
		<template #trailing>
			<UPopover :reference="inputDate?.inputsRef?.[3]?.$el">
				<UButton
					color="neutral"
					variant="link"
					size="sm"
					icon="lucide:calendar"
					:aria-label="props.label"
					:disabled="props.disabled"
					class="px-0"
				/>

				<template #content>
					<UCalendar v-model="day" :min-value="props.minValue" :max-value="props.maxValue" :locale="locale" class="p-2" />
				</template>
			</UPopover>
		</template>
	</UInputDate>
</template>
<script setup lang="ts">
import { computed, useTemplateRef } from "vue";
import { toCalendarDate, toCalendarDateTime, toTime, type CalendarDate, type DateValue } from "@internationalized/date";
import { intlLocale } from "@/utils/intlLocale";

// A date, or a date and time (granularity "second"), typed segment by segment in the page's locale,
// with a calendar to pick the day. Picking a day keeps the time already typed.
// `label` names the segments' group: a `<label for>` reaches only Reka's hidden native input.
const modelValue = defineModel<DateValue | undefined>();
const props = defineProps<{
	label: string;
	granularity?: "day" | "second";
	minValue?: DateValue;
	maxValue?: DateValue;
	disabled?: boolean;
	color?: "error";
	highlight?: boolean;
}>();

const inputDate = useTemplateRef("inputDate");
const locale = intlLocale();

const day = computed<CalendarDate | undefined>({
	get: () => (modelValue.value === undefined ? undefined : toCalendarDate(modelValue.value)),
	set: (picked) => {
		if (picked === undefined) {
			return;
		}
		if (props.granularity !== "second") {
			modelValue.value = picked;
			return;
		}
		const current = modelValue.value;
		modelValue.value = current !== undefined && "hour" in current ? toCalendarDateTime(picked, toTime(current)) : toCalendarDateTime(picked);
	},
});
</script>
