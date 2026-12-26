<template>
	<UModal v-model:open="open">
		<template #body>
			<div class="flex text-highlighted w-full pb-2">
				<div class="w-1/2">
					<span class="w-full">{{ $t("sharing.username") }}</span>
				</div>
				<div class="w-1/2 flex justify-around items-center">
					<UTooltip :text="$t('sharing.grants.read')"><UIcon name="lucide:eye" /></UTooltip>
					<UTooltip :text="$t('sharing.grants.original')"><UIcon name="lucide:app-window" /></UTooltip>
					<UTooltip :text="$t('sharing.grants.download')"><UIcon name="lucide:cloud-download" /></UTooltip>
					<UTooltip :text="$t('sharing.grants.upload')"><UIcon name="lucide:upload" /></UTooltip>
					<UTooltip :text="$t('sharing.grants.edit')"><UIcon name="lucide:file-edit" /></UTooltip>
					<UTooltip :text="$t('sharing.grants.move')"><UIcon name="lucide:folder" /></UTooltip>
					<UTooltip :text="$t('sharing.grants.delete')"><UIcon name="lucide:trash" /></UTooltip>
					<UTooltip :text="$t('sharing.grants.highlight')"><UIcon name="lucide:flag" /></UTooltip>
					<UTooltip v-if="isCullOffered" :text="$t('sharing.grants.cull')"><UIcon name="lucide:check-check" /></UTooltip>
				</div>
			</div>
			<div class="flex text-highlighted w-full">
				<div v-if="newShareUser" class="w-1/2 flex items-center">
					<span class="w-full">
						<UIcon v-if="newShareUser.type === 'group'" name="lucide:users" class="ltr:mr-1 rtl:ml-1" />
						{{ newShareUser.name }}
					</span>
					<span @click="newShareUser = undefined"><UIcon name="lucide:x" /></span>
				</div>
				<div v-if="!newShareUser" class="w-1/2">
					<SearchTargetUser :filtered-users-ids="props.filteredUsersIds" :with-groups="true" @selected="selectUser" />
				</div>
				<div class="w-1/2 flex items-center justify-around">
					<UCheckbox v-model="grantsReadAccess" disabled />
					<UCheckbox v-model="grantsFullPhotoAccess" />
					<UCheckbox v-model="grantsDownload" />
					<UCheckbox v-model="grantsUpload" :disabled="lockUpload(grantsUpload)" />
					<UCheckbox v-model="grantsEdit" :disabled="lockEdit(grantsEdit)" />
					<UCheckbox v-model="grantsMove" :disabled="lockEdit(grantsMove)" />
					<UCheckbox v-model="grantsDelete" :disabled="lockEdit(grantsDelete)" />
					<UCheckbox v-model="highlightShown" :disabled="isHighlightLocked" />
					<UCheckbox v-if="isCullOffered" v-model="cullShown" :disabled="isCullLocked" />
				</div>
			</div>
		</template>
		<template #footer>
			<UButton
				color="neutral"
				variant="soft"
				class="w-full font-bold justify-center"
				@click="
					() => {
						open = false;
					}
				"
			>
				{{ $t("dialogs.button.cancel") }}
			</UButton>
			<UButton
				color="success"
				variant="solid"
				class="font-bold w-full justify-center"
				:loading="isSharing"
				:disabled="!newShareUser || isSharing"
				@click="create"
			>
				<UIcon name="lucide:user-plus" /><span class="hidden md:inline">{{ $t("sharing.share") }}</span>
			</UButton>
		</template>
	</UModal>
</template>
<script setup lang="ts">
import { useHeldGrants } from "@/composables/useHeldGrants";
import SharingService from "@/services/sharing-service";
import { useHighlightCullGrants } from "@/v8/composables/sharing/highlightCullGrants";
import { trans } from "laravel-vue-i18n";
import { useAppToast } from "@/v8/composables/useAppToast";
import { ref } from "vue";
import SearchTargetUser from "./SearchTargetUser.vue";
import { type UserOrGroup, type UserOrGroupId } from "@/stores/UsersAndGroupsState";

const { lockUpload, lockEdit } = useHeldGrants();

const props = defineProps<{
	// Only `.id` is ever read below — kept minimal (rather than the full
	// Head*AlbumResource union) so any album-identified row (e.g. a
	// Sharing.vue tree row) can be passed in without adapting to a full
	// album resource shape.
	album: { id: string };
	filteredUsersIds?: UserOrGroupId[];
}>();

const open = defineModel<boolean>("open", { required: true });

const toast = useAppToast();
const emits = defineEmits<{
	createdPermission: [];
}>();

const newShareUser = ref<UserOrGroup | undefined>(undefined);
// Set while the request runs, so a second click does not send the share twice.
const isSharing = ref(false);
const grantsFullPhotoAccess = ref(false);
const grantsDownload = ref(false);
const grantsUpload = ref(false);
const grantsEdit = ref(false);
const grantsMove = ref(false);
const grantsDelete = ref(false);
const grantsReadAccess = ref(true);
const highlightCull = useHighlightCullGrants(grantsEdit);
const { highlightShown, cullShown, isHighlightLocked, isCullLocked, isCullOffered } = highlightCull;

function selectUser(target: UserOrGroup) {
	newShareUser.value = target;
}

function reset() {
	newShareUser.value = undefined;
	grantsFullPhotoAccess.value = false;
	grantsDownload.value = false;
	grantsUpload.value = false;
	grantsEdit.value = false;
	grantsMove.value = false;
	grantsDelete.value = false;
	highlightCull.reset();
}

function create() {
	if (newShareUser.value === undefined || isSharing.value) {
		return;
	}
	isSharing.value = true;
	const data = {
		album_ids: [props.album.id],
		user_ids: [] as number[],
		group_ids: [] as number[],
		grants_download: grantsDownload.value,
		grants_full_photo_access: grantsFullPhotoAccess.value,
		grants_upload: grantsUpload.value,
		grants_edit: grantsEdit.value,
		grants_move: grantsMove.value,
		grants_delete: grantsDelete.value,
		...highlightCull.payload(),
	};

	if (newShareUser.value.type === "group") {
		data.group_ids = [newShareUser.value.id];
	} else {
		data.user_ids = [newShareUser.value.id];
	}

	SharingService.add(data)
		.then(() => {
			toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("sharing.permission_created"), life: 3000 });
			open.value = false;
			reset();
			emits("createdPermission");
		})
		.finally(() => {
			isSharing.value = false;
		});
}
</script>
