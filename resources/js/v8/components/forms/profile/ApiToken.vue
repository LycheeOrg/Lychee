<template>
	<UModal v-model:open="visible" :dismissible="true">
		<template #body>
			<div class="flex flex-col justify-center gap-2 w-full items-center">
				<template v-if="token === undefined">
					<span>{{ tokenText }}</span>
					<a v-if="isDisabled" class="cursor-pointer font-bold text-primary underline" @click="resetToken">
						{{ $t("profile.token.create") }}
					</a>
					<a v-else class="cursor-pointer font-bold text-primary underline" @click="resetToken">
						{{ $t("profile.token.reset") }}
					</a>
				</template>
				<template v-else>
					<span><UIcon name="lucide:triangle-alert" class="text-error ltr:mr-2 rtl:ml-2" />{{ $t("profile.token.warning") }}</span>
					<UInput v-model="token" readonly class="w-full" />
				</template>
			</div>
			<div v-if="mcpUrl !== null" class="flex flex-col gap-2 w-full mt-4">
				<USeparator />
				<span class="font-bold mt-2">{{ $t("profile.token.mcp.title") }}</span>
				<span class="text-sm text-muted">{{ $t("profile.token.mcp.description") }}</span>
				<div class="flex gap-2 w-full">
					<UInput :model-value="mcpUrl" readonly class="w-full" :aria-label="$t('profile.token.mcp.url')" />
					<UButton icon="lucide:copy" color="neutral" variant="soft" :aria-label="$t('profile.token.mcp.copy')" @click="copy(mcpUrl)" />
				</div>
				<span class="text-sm text-muted">{{ $t("profile.token.mcp.config") }}</span>
				<div class="flex gap-2 w-full items-start">
					<UTextarea
						:model-value="mcpConfig"
						readonly
						:rows="11"
						class="w-full"
						:ui="{ base: 'font-mono text-xs' }"
						:aria-label="$t('profile.token.mcp.config')"
					/>
					<UButton icon="lucide:copy" color="neutral" variant="soft" :aria-label="$t('profile.token.mcp.copy')" @click="copy(mcpConfig)" />
				</div>
				<span v-if="isDisabled && token === undefined" class="text-sm text-warning">{{ $t("profile.token.mcp.no_token") }}</span>
			</div>
		</template>
		<template #footer>
			<div class="flex w-full gap-2">
				<UButton class="flex-1 justify-center" color="neutral" variant="soft" @click="close">
					{{ $t("dialogs.button.close") }}
				</UButton>
				<UButton v-if="!isDisabled && token === undefined" variant="solid" class="flex-1 justify-center" color="error" @click="disable">
					{{ $t("profile.token.disable") }}
				</UButton>
			</div>
		</template>
	</UModal>
</template>
<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { trans } from "laravel-vue-i18n";
import AuthService from "@/services/auth-service";
import ProfileService from "@/services/profile-service";
import { useAppToast } from "@/v8/composables/useAppToast";
import { mcpClientConfig } from "@/v8/composables/profile/mcpClientConfig";

const visible = defineModel<boolean>();

const isDisabled = ref(true);
const token = ref<string | undefined>(undefined);
const tokenText = ref("");
// Feature 125 (FR-125-12): null when the MCP server is off or the user may not use it.
const mcpUrl = ref<string | null>(null);
// Carries the freshly created token until the dialog closes, a placeholder otherwise.
const mcpConfig = computed(() => mcpClientConfig(mcpUrl.value ?? "", token.value));
const toast = useAppToast();

function resetToken() {
	ProfileService.resetToken().then((response) => {
		token.value = response.data.token;
		isDisabled.value = false;
	});
}

function copy(text: string) {
	navigator.clipboard
		.writeText(text)
		.then(() => toast.add({ severity: "info", summary: trans("toasts.info"), detail: trans("profile.token.mcp.copied"), life: 3000 }));
}

function close() {
	// ! We hide this value to prevent the token from being displayed again.
	token.value = undefined;
	visible.value = false;
}

function disable() {
	ProfileService.unsetToken().then(() => {
		toast.add({
			severity: "success",
			summary: trans("profile.token.disabled"),
			life: 3000,
		});
		visible.value = false;
	});
}

watch(visible, () => {
	AuthService.user().then((response) => {
		tokenText.value = response.data.has_token ? trans("profile.token.unavailable") : trans("profile.token.no_data");
		isDisabled.value = !response.data.has_token;
		mcpUrl.value = response.data.mcp_url;
	});
});
</script>
