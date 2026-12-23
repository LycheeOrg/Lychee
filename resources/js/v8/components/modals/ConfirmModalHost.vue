<template>
	<!-- Dialogs have no z-index: the last one in the page is the one on top. This host is mounted once, before
	     any view, so its modal is made anew for each confirmation: it then comes after every dialog open by
	     then, the full-screen photo view included, instead of opening behind it. -->
	<UModal :key="asked" v-model:open="state.open" :title="state.options.title" @update:open="onUpdateOpen">
		<template #body>
			<p>{{ state.options.message }}</p>
		</template>
		<template #footer>
			<UButton
				:label="state.options.rejectLabel ?? $t('dialogs.button.cancel')"
				color="neutral"
				variant="outline"
				@click="settleConfirmDialog(false)"
			/>
			<UButton
				variant="solid"
				:label="state.options.acceptLabel ?? $t('dialogs.button.confirm')"
				:color="acceptColor"
				@click="settleConfirmDialog(true)"
			/>
		</template>
	</UModal>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { confirmDialogState as state, settleConfirmDialog } from "@/v8/composables/useConfirmDialog";

/** Counts the confirmations asked: each one gets a modal of its own (see the template). */
const asked = ref(0);

watch(
	() => state.open,
	(open) => {
		if (open) {
			asked.value++;
		}
	},
);

const acceptColor = computed(() => {
	switch (state.options.severity) {
		case "danger":
			return "error";
		case "warning":
			return "warning";
		default:
			return "primary";
	}
});

function onUpdateOpen(open: boolean): void {
	if (!open) {
		settleConfirmDialog(false);
	}
}
</script>
