<template>
	<UModal v-model:open="open">
		<template #body>
			<div class="flex flex-wrap gap-5 justify-center align-top max-w-lg w-full text-muted">
				<MiniIcon class="w-10 h-10 ionicons cursor-pointer" icon="twitter" @click="openTwitter" />
				<MiniIcon class="w-10 h-10 ionicons cursor-pointer" icon="facebook" @click="openFacebook" />
				<MiniIcon class="w-10 h-10 cursor-pointer" icon="envelope-closed" @click="openMailto" />
				<a class="cursor-pointer" @click="copyToClipboard()">
					<MiniIcon class="w-10 h-10" icon="link-intact" />
				</a>
			</div>
		</template>
		<template #footer>
			<UButton
				color="neutral"
				variant="ghost"
				class="font-bold w-full justify-center"
				:label="trans('dialogs.button.close')"
				@click="open = false"
			>
				{{ trans("dialogs.button.close") }}
			</UButton>
		</template>
	</UModal>
</template>
<script setup lang="ts">
import { ref, watch } from "vue";
import { useAppToast } from "@/v8/composables/useAppToast";
import { trans } from "laravel-vue-i18n";
import MiniIcon from "@/v8/components/icons/MiniIcon.vue";

/**
 * Shares the page being viewed: an album, or the photo open in the photo view.
 * The URL is read each time the dialog opens, so moving to another photo shares that photo.
 */
const props = defineProps<{
	title: string;
}>();
const toast = useAppToast();

const open = defineModel<boolean>("open", { default: false });
const url = ref(window.location.href);

watch(open, (isOpen) => {
	if (isOpen) {
		url.value = window.location.href;
	}
});

function copyToClipboard() {
	navigator.clipboard
		.writeText(url.value)
		.then(() => toast.add({ severity: "info", summary: trans("toasts.info"), detail: trans("dialogs.share_album.url_copied"), life: 3000 }));
}

function openTwitter() {
	window.open(`https://twitter.com/share?url=${encodeURIComponent(url.value)}`);
}
function openFacebook() {
	window.open(`https://www.facebook.com/sharer.php?u=${encodeURIComponent(url.value)}&t=${encodeURIComponent(props.title)}`);
}
function openMailto() {
	window.open(`mailto:?subject=${encodeURIComponent(props.title)}&body=${encodeURIComponent(url.value)}`);
}
</script>
