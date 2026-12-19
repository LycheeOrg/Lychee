<template>
	<OverviewSection
		:overview="props.insights.overview"
		:newest="props.insights.time_span.last"
		:is-library="props.period === 'library'"
		:is-public="props.isPublic"
	/>
	<slot name="storage" />
	<div class="grid gap-4 md:grid-cols-2">
		<PeopleSection v-if="props.insights.people.has_faces" :people="props.insights.people" />
		<PlacesSection :places="props.insights.places" :class="{ 'md:col-span-2': !props.insights.people.has_faces }" />
	</div>
	<TimeSpanSection :time-span="props.insights.time_span" />
	<TimelineSection :timeline="props.insights.timeline" :calendar="props.insights.calendar" />
	<CalendarSection :calendar="props.insights.calendar" :year="props.period === 'year' ? props.year : undefined" />
	<RhythmSection :rhythm="props.insights.rhythm" />
	<DevicesSection :devices="props.insights.devices" />
	<FocalSection :focal="props.insights.exposure.focal" :per-device="props.insights.devices.focal_lengths" />
	<ExposureSection :exposure="props.insights.exposure" />
	<FormatsSection :formats="props.insights.formats" />
</template>
<script setup lang="ts">
import OverviewSection from "./OverviewSection.vue";
import PeopleSection from "./PeopleSection.vue";
import PlacesSection from "./PlacesSection.vue";
import TimeSpanSection from "./TimeSpanSection.vue";
import CalendarSection from "./CalendarSection.vue";
import RhythmSection from "./RhythmSection.vue";
import DevicesSection from "./DevicesSection.vue";
import ExposureSection from "./ExposureSection.vue";
import FocalSection from "./FocalSection.vue";
import FormatsSection from "./FormatsSection.vue";
import TimelineSection from "./TimelineSection.vue";

/**
 * The sections of an Insights page, shared by the owner page and the public
 * page (Feature 135, FR-135-04). The owner page puts its Storage section in
 * the `storage` slot, after the overview.
 */
const props = withDefaults(
	defineProps<{
		insights: App.Http.Resources.Insights.InsightsResource;
		period: App.Enum.InsightsPeriodType;
		year?: number;
		isPublic?: boolean;
	}>(),
	{ year: undefined, isPublic: false },
);
</script>
