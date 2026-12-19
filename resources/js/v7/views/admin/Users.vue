<template>
	<InviteUser v-model:visible="isInviteUserVisible" />
	<CreateEditUser v-model:visible="isCreateUserVisible" class="mt-10" :user="selectedUser" :is-edit="isEdit" @refresh="load" />
	<Toolbar class="w-full border-0 h-14 rounded-none">
		<template #start>
			<OpenLeftMenu />
		</template>

		<template #center>
			{{ $t("users.title") }}
		</template>

		<template #end></template>
	</Toolbar>
	<Panel class="border-0 max-w-6xl mx-auto">
		<div class="flex flex-wrap justify-center gap-4">
			<div class="w-full lg:w-2/3 xl:w-3/6">
				<p class="text-muted-color-emphasis">{{ $t("users.description") }}</p>
				<div class="flex justify-between mt-8 mb-8">
					<Button severity="primary" class="border-none p-3" @click="inviteUser">{{ $t("users.invite.button") }}</Button>
					<Button severity="primary" class="border-none p-3" @click="createUser">{{ $t("users.create") }}</Button>
				</div>
				<div class="flex flex-col">
					<div class="flex flex-wrap md:flex-nowrap border-b border-solid border-b-surface-700 mb-4 pb-4">
						<div class="w-9/12 lg:w-8/12 flex">
							<span class="w-2/3 font-bold">{{ $t("users.username") }}</span>
							<div class="w-1/3 flex justify-evenly">
								<span v-tooltip.top="$t('users.upload_rights')" class="w-full text-center"><i class="pi pi-upload" /></span>
								<span v-tooltip.top="$t('users.share_rights')" class="w-full text-center"><i class="pi pi-share-alt" /></span>
								<span v-tooltip.top="$t('users.content_rights')" class="w-full text-center"><i class="pi pi-pencil" /></span>
								<span v-tooltip.top="$t('users.mcp_rights')" class="w-full text-center"><i class="pi pi-microchip-ai" /></span>
								<span v-tooltip.top="$t('users.edit_rights')" class="w-full text-center">
									<i class="pi pi-lock-open" />
								</span>
								<span v-tooltip.top="$t('users.upload_trust_level')" class="w-full text-center">
									<i class="pi pi-shield" />
								</span>
								<span v-if="isQuotaEnabled" v-tooltip.top="$t('users.quota')" class="w-full text-center">
									<i class="pi pi-chart-pie" />
								</span>
							</div>
						</div>
						<span class="w-1/12 lg:w-2/12"></span>
						<span class="w-1/12 lg:w-2/12"></span>
					</div>

					<ListUser
						v-for="user in users"
						:key="user.id"
						:user="user"
						:total-used-space="totalUsedSpace"
						:is-quota-enabled="isQuotaEnabled"
						@delete-user="deleteUser"
						@edit-user="editUser"
					/>
				</div>
			</div>
			<Card class="text-muted-color w-full lg:w-2/3 xl:w-2/6 xl:pl-12" :pt:body:class="'px-0 lg:pt-0'">
				<template #title>{{ $t("users.legend") }}</template>
				<template #content>
					<ul class="text-sm">
						<li class="ltr:ml-2 rtl:mr-2 pt-2 flex items-start gap-x-4">
							<i class="pi pi-upload"></i>
							<span>{{ $t("users.upload_rights") }}</span>
						</li>
						<li class="ltr:ml-2 rtl:mr-2 pt-2 flex items-start gap-x-4">
							<i class="pi pi-share-alt"></i>
							<span>{{ $t("users.share_rights") }}</span>
						</li>
						<li class="ltr:ml-2 rtl:mr-2 pt-2 flex items-start gap-x-4">
							<i class="pi pi-pencil"></i>
							<span>{{ $t("users.content_rights") }}</span>
						</li>
						<li class="ltr:ml-2 rtl:mr-2 pt-2 flex items-start gap-x-4">
							<i class="pi pi-microchip-ai"></i>
							<span>{{ $t("users.mcp_rights") }}</span>
						</li>
						<li class="ltr:ml-2 rtl:mr-2 pt-2 flex items-start gap-x-4">
							<i class="pi pi-lock-open"></i>
							<span>{{ $t("users.edit_rights") }}</span>
						</li>
						<li class="ltr:ml-2 rtl:mr-2 pt-2 flex items-start gap-x-4">
							<i class="pi pi-shield text-create-600"></i>
							<span>{{ $t("users.upload_trust_level") }}</span>
						</li>
						<li v-if="is_se_enabled" class="ltr:ml-2 rtl:mr-2 pt-2 flex items-start gap-x-4">
							<i class="pi pi-chart-pie"></i>
							<span>{{ $t("users.quota") }}</span>
						</li>
					</ul>
				</template>
			</Card>
		</div>
	</Panel>
</template>
<script setup lang="ts">
import { computed, ref } from "vue";
import { storeToRefs } from "pinia";
import Button from "primevue/button";
import Panel from "primevue/panel";
import Toolbar from "primevue/toolbar";
import Card from "primevue/card";
import { useToast } from "primevue/usetoast";
import { useConfirm } from "primevue/useconfirm";
import CreateEditUser from "@/v7/components/forms/users/CreateEditUser.vue";
import ListUser from "@/v7/components/forms/users/ListUser.vue";
import OpenLeftMenu from "@/v7/components/headers/OpenLeftMenu.vue";
import UserManagementService from "@/services/user-management-service";
import UsersService from "@/services/users-service";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { trans } from "laravel-vue-i18n";
import InviteUser from "@/v7/components/modals/InviteUser.vue";

const lycheeStore = useLycheeStateStore();
lycheeStore.load();
const { is_se_enabled } = storeToRefs(lycheeStore);

const users = ref<App.Http.Resources.Models.UserManagementResource[]>([]);
const isCreateUserVisible = ref(false);
const isInviteUserVisible = ref(false);
const totalUsedSpace = ref(0);

const toast = useToast();
const confirm = useConfirm();

const selectedUser = ref<App.Http.Resources.Models.UserManagementResource | undefined>(undefined);
const isEdit = ref(false);
const isQuotaEnabled = computed(() => is_se_enabled && users.value.reduce((acc, user) => acc || user.quota_kb !== null, false));

function load() {
	UserManagementService.get().then((response) => {
		users.value = response.data;
		totalUsedSpace.value = response.data.reduce((acc, user) => acc + (user.space ?? 0), 0);
	});
}

function inviteUser() {
	isInviteUserVisible.value = true;
}

/** Deleting a user cannot be undone, and their albums and photos move to the admin deleting them. */
function deleteUser(id: number) {
	const user = users.value.find((u) => u.id === id);
	if (user === undefined) {
		return;
	}
	confirm.require({
		header: trans("users.confirm_delete.header"),
		message: trans("users.confirm_delete.message", { username: user.username }),
		icon: "pi pi-exclamation-triangle before:text-orange-500",
		rejectProps: {
			label: trans("dialogs.button.cancel"),
			severity: "secondary",
			class: "border-none",
			outlined: true,
		},
		acceptProps: {
			label: trans("dialogs.button.delete"),
			severity: "danger",
			class: "border-none",
		},
		accept: () => {
			UserManagementService.delete({ id: id }).then(() => {
				toast.add({ severity: "success", summary: "Success", detail: trans("users.user_deleted") });

				// Clear user count as it is cachable.
				UsersService.clearCount();

				load();
			});
		},
	});
}

function editUser(id: number) {
	selectedUser.value = users.value.find((user) => user.id === id);
	isEdit.value = true;
	isCreateUserVisible.value = true;
}

function createUser() {
	selectedUser.value = undefined;
	isEdit.value = false;
	isCreateUserVisible.value = true;
}

load();
</script>
