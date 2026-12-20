<template>
	<UModal v-model:open="visible" :dismissible="true">
		<template #header>
			<span class="font-bold">{{ $t("people.claim_by_selfie") }}</span>
		</template>
		<template #body>
			<div class="flex flex-col gap-4 p-2">
				<div class="text-sm text-muted text-center">{{ $t("people.claim_by_selfie_description") }}</div>

				<!-- Upload area -->
				<div
					v-if="!matchedPerson && !isCameraOpen"
					class="border-2 border-dashed border-default rounded-lg p-8 flex flex-col items-center gap-3 cursor-pointer hover:border-primary transition-colors"
					@click="triggerFileInput"
					@dragover.prevent
					@drop.prevent="onDrop"
				>
					<UIcon name="lucide:camera" class="text-4xl text-muted" />
					<div class="text-sm text-muted text-center">{{ $t("people.claim_by_selfie_description") }}</div>
					<div class="flex flex-wrap justify-center gap-2">
						<UButton color="primary" variant="outline" size="sm" icon="lucide:upload" :label="$t('dialogs.camera.upload')" />
						<UButton
							color="primary"
							variant="outline"
							size="sm"
							icon="lucide:camera"
							:label="$t('dialogs.camera.title')"
							@click.stop="openCamera"
						/>
					</div>
					<input ref="fileInput" type="file" accept="image/*" class="hidden" @change="onFileSelected" />
				</div>

				<!-- Camera -->
				<div v-if="isCameraOpen && !matchedPerson" class="flex flex-col items-center gap-3">
					<div v-if="errorMessage" class="text-error text-sm text-center">{{ errorMessage }}</div>
					<div v-if="!capturedBlob" class="relative w-full">
						<video ref="videoEl" autoplay playsinline class="w-full max-h-[50vh] rounded-xl object-contain" />
						<div v-if="cameraLoading" class="absolute inset-0 flex items-center justify-center rounded-xl bg-neutral-900/50">
							<LycheeLoadingIcon fast class="text-3xl text-white" />
						</div>
					</div>
					<img v-else :src="capturedDataUrl" :alt="$t('people.claim_by_selfie')" class="w-full max-h-[50vh] rounded-xl object-contain" />
					<canvas ref="canvasEl" class="hidden" />
					<div class="flex w-full gap-2">
						<UButton
							icon="lucide:arrow-left"
							:label="$t('dialogs.button.cancel')"
							color="neutral"
							variant="soft"
							class="flex-1 justify-center"
							@click="closeCamera"
						/>
						<UButton
							v-if="!capturedBlob"
							icon="lucide:camera"
							:label="$t('dialogs.camera.capture')"
							color="primary"
							variant="solid"
							class="flex-1 justify-center"
							:disabled="!cameraReady"
							@click="captureSelfie"
						/>
						<UButton
							v-else
							icon="lucide:refresh-cw"
							:label="$t('dialogs.camera.retake')"
							color="neutral"
							variant="soft"
							class="flex-1 justify-center"
							@click="retakeSelfie"
						/>
					</div>
				</div>

				<!-- Preview file name -->
				<div v-if="selectedFile && !matchedPerson && !isCameraOpen" class="text-sm text-center text-muted">
					{{ selectedFile.name }}
				</div>

				<!-- Match result -->
				<div v-if="matchedPerson" class="flex flex-col items-center gap-4">
					<div class="w-24 h-24 rounded-full overflow-hidden bg-elevated flex items-center justify-center">
						<img
							v-if="matchedPerson.representative_crop_url"
							:src="matchedPerson.representative_crop_url"
							:alt="matchedPerson.name"
							class="w-full h-full object-cover"
						/>
						<UIcon v-else name="lucide:user" class="text-4xl text-muted" />
					</div>
					<div class="text-center">
						<div class="font-semibold text-lg">{{ matchedPerson.name }}</div>
						<div class="text-sm text-muted">{{ $tChoice("people.photos_count", matchedPerson.photo_count) }}</div>
					</div>
					<div class="text-sm text-success">{{ $t("people.claims.success") }}</div>
				</div>

				<LycheeLoadingIcon fast v-if="uploading" class="mx-auto w-8 h-8" />
			</div>
		</template>
		<template #footer>
			<div class="flex gap-2 justify-end w-full">
				<UButton :label="$t('gallery.cancel')" color="neutral" variant="soft" @click="reset" />
				<UButton
					variant="solid"
					v-if="selectedFile && !matchedPerson"
					:label="$t('people.claim_by_selfie')"
					color="primary"
					:loading="uploading"
					:disabled="!selectedFile"
					@click="submit"
				/>
				<UButton
					variant="solid"
					v-if="matchedPerson"
					:label="$t('gallery.done')"
					color="success"
					@click="
						() => {
							visible = false;
						}
					"
				/>
			</div>
		</template>
	</UModal>
</template>

<script setup lang="ts">
import { ref, watch } from "vue";
import { useAppToast } from "@/v8/composables/useAppToast";
import { useCamera } from "@/v8/composables/useCamera";
import { trans } from "laravel-vue-i18n";
import PeopleService from "@/services/people-service";
import LycheeLoadingIcon from "@/v8/components/LycheeLoadingIcon.vue";

const emits = defineEmits<{
	claimed: [person: App.Http.Resources.Models.PersonResource];
}>();

const visible = defineModel<boolean>("visible", { default: false });

const toast = useAppToast();
const fileInput = ref<HTMLInputElement | null>(null);
const selectedFile = ref<File | undefined>(undefined);
const matchedPerson = ref<App.Http.Resources.Models.PersonResource | undefined>(undefined);
const uploading = ref(false);
const isCameraOpen = ref(false);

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
} = useCamera("user");

function openCamera() {
	selectedFile.value = undefined;
	isCameraOpen.value = true;
	startCamera();
}

function closeCamera() {
	stopCamera();
	isCameraOpen.value = false;
	selectedFile.value = undefined;
}

function captureSelfie() {
	capture().then(() => {
		selectedFile.value = capturedFile("selfie");
	});
}

function retakeSelfie() {
	selectedFile.value = undefined;
	retake();
}

function triggerFileInput() {
	fileInput.value?.click();
}

function onFileSelected(event: Event) {
	const input = event.target as HTMLInputElement;
	if (input.files && input.files[0]) {
		selectedFile.value = input.files[0];
		matchedPerson.value = undefined;
	}
}

function onDrop(event: DragEvent) {
	if (event.dataTransfer?.files[0]) {
		selectedFile.value = event.dataTransfer.files[0];
		matchedPerson.value = undefined;
	}
}

function submit() {
	if (!selectedFile.value) {
		return;
	}
	uploading.value = true;
	PeopleService.claimBySelfie(selectedFile.value)
		.then((response) => {
			// The match replaces the camera panel: a camera restarted while the claim ran must not stay on.
			closeCamera();
			matchedPerson.value = response.data;
			emits("claimed", response.data);
			toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("people.claims.success"), life: 4000 });
		})
		.catch((e) => {
			const status = e.response?.status;
			let detail = e.response?.data?.message;
			if (status === 422) {
				detail = trans("people.claims.no_face");
			} else if (status === 404) {
				detail = trans("people.claims.no_match");
			} else if (status === 409) {
				detail = trans("people.claims.already_claimed");
			}
			toast.add({ severity: "error", summary: trans("toasts.error"), detail, life: 4000 });
		})
		.finally(() => {
			uploading.value = false;
		});
}

function reset() {
	closeCamera();
	matchedPerson.value = undefined;
	visible.value = false;
}

// However the modal closes, the camera must not stay on.
watch(visible, (is_visible) => {
	if (!is_visible) {
		closeCamera();
	}
});
</script>
