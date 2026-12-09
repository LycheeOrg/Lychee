<template>
	<UModal v-model:open="visible" :dismissible="true">
		<template #body>
			<div class="flex flex-col items-center gap-4">
				<div class="text-highlighted">
					{{ $t("sharing.bulk_share_instr") }}
				</div>
				<div class="w-full flex gap-2">
					<USelectMenu
						v-model="selectedAlbums"
						:items="targetAlbums"
						label-key="original"
						value-key="id"
						multiple
						class="w-full"
						:placeholder="$t('sharing.albums')"
					>
						<template #item-label="{ item }">{{ trim(item.original) }}</template>
					</USelectMenu>
					<USelectMenu
						v-model="selectedUserMenuValues"
						:items="userMenuItems"
						label-key="name"
						multiple
						class="w-full"
						:loading="usersGroupsList === undefined"
						:placeholder="$t('sharing.users')"
					>
						<template #item-leading="{ item }">
							<UIcon v-if="(item as unknown as UserOrGroup).type === 'group'" name="lucide:users" />
						</template>
					</USelectMenu>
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
			<div class="flex w-full gap-2">
				<UButton color="neutral" variant="soft" class="flex-1 justify-center font-bold" @click="closeCallback">{{
					$t("dialogs.button.cancel")
				}}</UButton>
				<UButton
					:disabled="!selectedAlbums.length || !selectedUsersOrGroups.length"
					color="success"
					variant="solid"
					icon="lucide:user-plus"
					class="flex-1 justify-center"
					@click="create"
				>
					{{ $t("sharing.share") }}
				</UButton>
			</div>
		</template>
	</UModal>
</template>
<script setup lang="ts">
import { useHeldGrants } from "@/composables/useHeldGrants";
import { computed, ref } from "vue";
import { onMounted } from "vue";
import SharingService from "@/services/sharing-service";
import { useHighlightCullGrants } from "@/v8/composables/sharing/highlightCullGrants";
import { useAppToast } from "@/v8/composables/useAppToast";
import { trans } from "laravel-vue-i18n";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { storeToRefs } from "pinia";
import { UserOrGroup, useUsersAndGroupStore } from "@/stores/UsersAndGroupsState";
import type { SelectMenuItem } from "@nuxt/ui";

const { lockUpload, lockEdit } = useHeldGrants();

const visible = defineModel("visible", { default: false });
const lycheeStore = useLycheeStateStore();
const usersAndGroupsStore = useUsersAndGroupStore();
const { usersGroupsList } = storeToRefs(usersAndGroupsStore);
const toast = useAppToast();
const emits = defineEmits<{
	createdPermission: [];
}>();

const targetAlbums = ref<App.Http.Resources.Models.TargetAlbumResource[] | undefined>(undefined);
const selectedAlbums = ref<string[]>([]);
const selectedUsersOrGroups = ref<UserOrGroup[]>([]);

// USelectMenu's generic item type reserves `type` for "label" | "item" | "separator";
// UserOrGroup's own `type` field ("user" | "group") collides structurally, so bind through
// an opaque cast rather than renaming the shared `UserOrGroup` type (used by v7 too).
const userMenuItems = computed(() => usersGroupsList.value as unknown as SelectMenuItem[] | undefined);
const selectedUserMenuValues = computed<SelectMenuItem[]>({
	get: () => selectedUsersOrGroups.value as unknown as SelectMenuItem[],
	set: (v) => {
		selectedUsersOrGroups.value = v as unknown as UserOrGroup[];
	},
});

const grantsFullPhotoAccess = ref(false);
const grantsDownload = ref(false);
const grantsUpload = ref(false);
const grantsEdit = ref(false);
const grantsMove = ref(false);
const grantsDelete = ref(false);
const grantsReadAccess = ref(true);
const highlightCull = useHighlightCullGrants(grantsEdit);
const { highlightShown, cullShown, isHighlightLocked, isCullLocked, isCullOffered } = highlightCull;

function trim(str: string) {
	if (str.length > 20) {
		return str.replace(/^\s+|\s+$/g, "").substring(0, 20) + "...";
	}
	return str;
}

function reset() {
	selectedUsersOrGroups.value = [];
	selectedAlbums.value = [];
	grantsFullPhotoAccess.value = false;
	grantsDownload.value = false;
	grantsUpload.value = false;
	grantsEdit.value = false;
	grantsMove.value = false;
	grantsDelete.value = false;
	highlightCull.reset();
}

function closeCallback() {
	reset();
	visible.value = false;
}

function loadAlbums() {
	SharingService.listAlbums().then((response) => {
		targetAlbums.value = response.data;
	});
}

function create() {
	if (selectedUsersOrGroups.value === undefined || selectedUsersOrGroups.value.length === 0) {
		return;
	}
	if (selectedAlbums.value === undefined || selectedAlbums.value.length === 0) {
		return;
	}

	const userIds = selectedUsersOrGroups.value.filter((user) => user.type === "user").map((user) => user.id);
	const groupIds = selectedUsersOrGroups.value.filter((group) => group.type === "group").map((group) => group.id);

	const data = {
		album_ids: selectedAlbums.value,
		user_ids: userIds,
		group_ids: groupIds,
		grants_download: grantsDownload.value,
		grants_full_photo_access: grantsFullPhotoAccess.value,
		grants_upload: grantsUpload.value,
		grants_edit: grantsEdit.value,
		grants_move: grantsMove.value,
		grants_delete: grantsDelete.value,
		...highlightCull.payload(),
	};

	SharingService.add(data).then(() => {
		toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("sharing.permission_created"), life: 3000 });
		emits("createdPermission");
		closeCallback();
	});
}

onMounted(async () => {
	await lycheeStore.load();
	await usersAndGroupsStore.load();
	loadAlbums();
});
</script>
