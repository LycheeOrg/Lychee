<template>
	<div class="flex items-center gap-4">
		<div class="flex-1 min-w-0 truncate text-muted">
			<template v-if="props.withAlbum">
				<RouterLink :to="{ name: 'album', params: { albumId: props.perm.album_id } }" class="hover:text-highlighted underline">{{
					props.perm.album_title
				}}</RouterLink>
			</template>
			<template v-else>
				<UIcon v-if="props.perm.user_group_id !== null" name="lucide:users" class="ltr:mr-1 rtl:ml-1" />
				{{ props.perm.username ?? props.perm.user_group_name }}
			</template>
		</div>
		<div class="flex items-center gap-2 shrink-0">
			<UCheckbox v-model="grantsReadAccess" disabled />
			<UCheckbox v-model="grantsFullPhotoAccess" @update:model-value="edit" />
			<UCheckbox v-model="grantsDownload" @update:model-value="edit" />
			<UCheckbox v-model="grantsUpload" :disabled="lockUpload(grantsUpload)" @update:model-value="edit" />
			<UCheckbox v-model="grantsEdit" :disabled="lockEdit(grantsEdit)" @update:model-value="edit" />
			<UCheckbox v-model="grantsMove" :disabled="lockEdit(grantsMove)" @update:model-value="edit" />
			<UCheckbox v-model="grantsDelete" :disabled="lockEdit(grantsDelete)" @update:model-value="edit" />
			<UCheckbox v-model="highlightShown" :disabled="isHighlightLocked" @update:model-value="edit" />
			<UCheckbox v-if="isCullOffered" v-model="cullShown" :disabled="isCullLocked" @update:model-value="edit" />
			<UTooltip :text="$t('dialogs.button.delete')">
				<UButton color="error" variant="ghost" size="xs" icon="lucide:user-minus" @click="deletePermission" />
			</UTooltip>
		</div>
	</div>
</template>

<script setup lang="ts">
import { useHeldGrants } from "@/composables/useHeldGrants";
import { ref, watch } from "vue";
import { useAppToast } from "@/v8/composables/useAppToast";
import { trans } from "laravel-vue-i18n";
import SharingService from "@/services/sharing-service";
import { useHighlightCullGrants } from "@/v8/composables/sharing/highlightCullGrants";

const { lockUpload, lockEdit } = useHeldGrants();

const props = defineProps<{
	withAlbum: boolean;
	perm: App.Http.Resources.Models.AccessPermissionResource;
}>();

const toast = useAppToast();
const emits = defineEmits<{
	delete: [id: number];
}>();

const grantsFullPhotoAccess = ref(false);
const grantsDownload = ref(false);
const grantsUpload = ref(false);
const grantsEdit = ref(false);
const grantsMove = ref(false);
const grantsDelete = ref(false);
const grantsReadAccess = ref(true);
const highlightCull = useHighlightCullGrants(grantsEdit);
const { highlightShown, cullShown, isHighlightLocked, isCullLocked, isCullOffered } = highlightCull;

// Last values the server accepted: restored when a save is refused,
// so that the checkboxes never show a change that was not saved.
let saved = props.perm;

function load(permisison: App.Http.Resources.Models.AccessPermissionResource) {
	grantsFullPhotoAccess.value = permisison.grants_full_photo_access;
	grantsDownload.value = permisison.grants_download;
	grantsUpload.value = permisison.grants_upload;
	grantsEdit.value = permisison.grants_edit;
	grantsMove.value = permisison.grants_move;
	grantsDelete.value = permisison.grants_delete;
	highlightCull.load(permisison);
}

function edit() {
	const data = {
		perm_id: props.perm.id as number,
		grants_full_photo_access: grantsFullPhotoAccess.value,
		grants_download: grantsDownload.value,
		grants_upload: grantsUpload.value,
		grants_edit: grantsEdit.value,
		grants_move: grantsMove.value,
		grants_delete: grantsDelete.value,
		...highlightCull.payload(),
	};
	SharingService.edit(data)
		.then((response) => {
			saved = response.data;
			load(saved);
			toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("sharing.permission_edited"), life: 1000 });
		})
		.catch(() => load(saved));
}

load(props.perm);

const deletePermission = () => {
	if (props.perm.id === null) {
		return;
	}
	emits("delete", props.perm.id);
};

watch(
	() => props.perm,
	(newVal) => {
		saved = newVal;
		load(newVal);
	},
);
</script>
