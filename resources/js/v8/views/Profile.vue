<template>
	<UHeader :toggle="false">
		<template #left>
			<OpenLeftMenu />
		</template>
		{{ $t("profile.title") }}
	</UHeader>
	<UMain class="pt-6">
		<UContainer class="max-w-3xl mx-auto flex flex-col gap-4">
			<SetLogin />
			<SetOauth />
			<SetSecondFactor v-if="is_webauthn_enabled" />
			<SetSharedAlbumsVisibility />
			<ClaimBySelfie />
		</UContainer>
	</UMain>
</template>
<script setup lang="ts">
import SetLogin from "@/v8/components/forms/profile/SetLogin.vue";
import SetSecondFactor from "@/v8/components/forms/profile/SetSecondFactor.vue";
import SetOauth from "@/v8/components/forms/profile/SetOauth.vue";
import SetSharedAlbumsVisibility from "@/v8/components/forms/profile/SetSharedAlbumsVisibility.vue";
import ClaimBySelfie from "@/v8/components/forms/profile/ClaimBySelfie.vue";
import OpenLeftMenu from "@/v8/components/headers/OpenLeftMenu.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { storeToRefs } from "pinia";

const lycheeStore = useLycheeStateStore();
const { is_webauthn_enabled } = storeToRefs(lycheeStore);
</script>
