<template>
	<span class="hidden" aria-hidden="true" />
</template>
<script setup lang="ts">
/**
 * Feature 130, FR-130-11: the server sends a refused sign-in link back to its
 * page with `magic_link_status=invalid`. Say so once, then drop the parameter.
 * Lives inside `UApp`, which provides the toaster.
 */
import { watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { wTrans } from "laravel-vue-i18n";
import { useAppToast } from "@/v8/composables/useAppToast";
import { MAGIC_LINK_STATUS_PARAMETER, withoutMagicLinkStatus } from "@/v8/utils/magicLink";

const MESSAGE_KEY = "dialogs.login.magic_link_invalid";

const route = useRoute();
const router = useRouter();
const toast = useAppToast();
// Translations load after mount: wait until the message is no longer its key.
const message = wTrans(MESSAGE_KEY);

watch(
	[() => route.query[MAGIC_LINK_STATUS_PARAMETER], message],
	([status, text]) => {
		if (status !== "invalid" || text === MESSAGE_KEY) {
			return;
		}

		toast.add({ severity: "error", summary: text, life: 8000 });
		void router.replace({ query: withoutMagicLinkStatus(route.query) });
	},
	{ immediate: true },
);
</script>
