<template>
	<UModal v-model:open="is_camera_capture_visible" :dismissible="true">
		<template #body>
			<div class="flex flex-col items-center gap-3">
				<h3 class="text-lg font-semibold">{{ $t("dialogs.camera.title") }}</h3>

				<div v-if="errorMessage" class="text-red-500 text-sm text-center">{{ errorMessage }}</div>

				<div v-if="!capturedBlob" class="relative w-full">
					<video ref="videoEl" autoplay playsinline class="w-full max-h-[60vh] rounded-xl object-contain" />
					<div v-if="cameraLoading" class="absolute inset-0 flex items-center justify-center rounded-xl bg-neutral-900/50">
						<LycheeLoadingIcon fast class="text-3xl text-white" />
					</div>
				</div>

				<div v-else class="w-full">
					<img :src="capturedDataUrl" class="w-full max-h-[60vh] rounded-xl object-contain" />
				</div>

				<canvas ref="canvasEl" class="hidden" />
			</div>
		</template>
		<template #footer>
			<div v-if="!capturedBlob" class="flex w-full gap-2">
				<UButton
					icon="lucide:x"
					:label="$t('dialogs.button.cancel')"
					color="neutral"
					variant="soft"
					class="flex-1 justify-center"
					@click="
						() => {
							is_camera_capture_visible = false;
						}
					"
				/>
				<UButton
					variant="solid"
					:disabled="!cameraReady"
					icon="lucide:camera"
					:label="$t('dialogs.camera.capture')"
					color="primary"
					class="flex-1 justify-center"
					@click="capture"
				/>
			</div>
			<div v-else class="flex w-full gap-2">
				<UButton
					icon="lucide:x"
					:label="$t('dialogs.button.cancel')"
					color="neutral"
					variant="soft"
					class="flex-1 justify-center"
					@click="
						() => {
							is_camera_capture_visible = false;
						}
					"
				/>
				<UButton
					icon="lucide:refresh-cw"
					:label="$t('dialogs.camera.retake')"
					color="neutral"
					variant="soft"
					class="flex-1 justify-center"
					@click="retake"
				/>
				<UButton
					variant="solid"
					icon="lucide:upload"
					:label="$t('dialogs.camera.upload')"
					color="primary"
					class="flex-1 justify-center"
					@click="upload"
				/>
			</div>
		</template>
	</UModal>
</template>
<script setup lang="ts">
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";
import { watch } from "vue";
import { storeToRefs } from "pinia";
import { useTogglablesStateStore } from "@/stores/ModalsState";
import { useRandomId } from "@/composables/useRandomId";
import { useCamera } from "@/v8/composables/useCamera";
const togglableStore = useTogglablesStateStore();
const generateId = useRandomId();
const { is_camera_capture_visible, is_upload_visible, list_upload_files } = storeToRefs(togglableStore);

const {
	videoEl,
	canvasEl,
	cameraReady,
	cameraLoading,
	capturedBlob,
	capturedDataUrl,
	errorMessage,
	startCamera,
	stopCamera,
	capture,
	retake,
	capturedFile,
} = useCamera("environment");

function upload() {
	const file = capturedFile("photo");
	if (!file) return;

	list_upload_files.value.push({ uid: generateId(), file, status: "waiting" });
	is_upload_visible.value = true;
	is_camera_capture_visible.value = false;
}

watch(is_camera_capture_visible, function (visible) {
	if (visible) {
		startCamera();
	} else {
		stopCamera();
	}
});
</script>
