<template>
	<div
		class="cursor-pointer w-40 rounded-lg bg-elevated shadow-md shadow-black/25 border border-transparent p-3 flex flex-col items-center gap-2 transition-colors duration-200 hover:border-primary"
		@click="$router.push({ name: 'person', params: { personId: person.id } })"
		@contextmenu="emit('contextmenu', $event)"
	>
		<div class="mx-auto aspect-square overflow-hidden bg-accented flex items-center justify-center rounded-full w-18 h-18">
			<img v-if="person.representative_crop_url" :src="person.representative_crop_url" :alt="person.name" class="w-full h-full object-cover" />
			<UIcon v-else name="lucide:user" class="text-6xl text-muted" />
		</div>
		<div data-testid="person-card-name" class="flex items-center gap-2 justify-center max-w-full">
			<span class="text-lg truncate font-semibold text-default" :title="person.name">{{ person.name }}</span>
		</div>
		<!-- Birthdate and current age (Feature 128, FR-128-14) -->
		<div
			v-if="birthdateText !== ''"
			data-testid="person-card-birthdate"
			class="text-xs text-muted flex items-center gap-1 justify-center max-w-full"
		>
			<UIcon v-if="person.birthdate !== null" name="lucide:cake" class="shrink-0" />
			<span class="truncate">{{ birthdateText }}</span>
		</div>
		<div class="flex gap-2 items-center justify-center">
			<div class="text-sm text-muted">{{ $tChoice("people.photos_count", person.photo_count) }}</div>
			<UBadge v-if="!person.is_searchable" color="neutral" variant="soft" class="text-xs">{{ $t("people.not_searchable") }}</UBadge>
		</div>
	</div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { formatBirthdate, formatPersonAge } from "@/utils/personAge";
import { intlLocale } from "@/utils/intlLocale";

const props = defineProps<{
	person: App.Http.Resources.Models.PersonResource;
}>();

// "<birthdate> · <age>", or the part the viewer may see.
const birthdateText = computed(() => {
	const parts: string[] = [];
	if (props.person.birthdate) {
		parts.push(formatBirthdate(props.person.birthdate, intlLocale(), "short"));
	}
	if (props.person.current_age) {
		parts.push(formatPersonAge(props.person.current_age));
	}
	return parts.join(" · ");
});

const emit = defineEmits<{
	contextmenu: [event: MouseEvent];
}>();
</script>
