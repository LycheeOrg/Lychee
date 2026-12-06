<template>
	<div class="flex justify-center mt-6 pb-8">
		<UButton :label="$t('people.claim_by_selfie')" icon="lucide:camera" color="neutral" variant="outline" @click="isSelfieOpen = true" />
	</div>
	<SelfieClaimModal v-model:visible="isSelfieOpen" />
</template>
<script setup lang="ts">
import { ref } from "vue";
import SelfieClaimModal from "@/v8/components/modals/faceRecog/SelfieClaimModal.vue";

const isSelfieOpen = ref(false);
</script>
