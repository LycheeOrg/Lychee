<template>
	<Dialog v-model:visible="visible" modal class="border-none max-w-lg w-full">
		<template #container="{ closeCallback }">
			<div class="p-9 w-full flex flex-col gap-2 justify-center">
				<FloatLabel class="w-full" variant="on">
					<InputText id="username" v-model="username" aria-label="Username" :autofocus="true" />
					<label for="username">{{ $t("users.username") }}</label>
				</FloatLabel>
				<FloatLabel class="w-full" variant="on">
					<InputPassword id="password" v-model="password" aria-label="Password" />
					<label for="password">{{ $t("users.password") }}</label>
				</FloatLabel>
				<div class="w-full items-center text-muted-color">
					<Checkbox v-model="may_upload" input-id="mayUpload" :binary="true" />
					<label for="mayUpload" class="ltr:ml-2 rtl:mr-2 cursor-pointer3">{{ $t("users.create_edit.upload_rights") }}</label>
				</div>
				<div class="w-full items-center text-muted-color">
					<Checkbox v-model="shareRights" input-id="mayShare" :binary="true" :disabled="may_upload" />
					<label for="mayShare" class="ltr:ml-2 rtl:mr-2 cursor-pointer">{{ $t("users.create_edit.share_rights") }}</label>
				</div>
				<div class="w-full items-center text-muted-color">
					<Checkbox v-model="contentRights" input-id="mayEditContent" :binary="true" :disabled="may_upload" />
					<label for="mayEditContent" class="ltr:ml-2 rtl:mr-2 cursor-pointer">{{ $t("users.create_edit.content_rights") }}</label>
				</div>
				<div class="w-full items-center text-muted-color">
					<Checkbox v-model="may_use_mcp" input-id="mayUseMcp" :binary="true" />
					<label for="mayUseMcp" class="ltr:ml-2 rtl:mr-2 cursor-pointer">{{ $t("users.create_edit.mcp_rights") }}</label>
				</div>
				<div class="w-full items-center text-muted-color">
					<Checkbox v-model="may_edit_own_settings" input-id="mayEdit" :binary="true" />
					<label for="mayEdit" class="ltr:ml-2 rtl:mr-2 cursor-pointer">{{ $t("users.create_edit.edit_rights") }}</label>
				</div>
				<div v-if="is_se_enabled || is_se_preview_enabled" class="w-full items-center text-muted-color">
					<Checkbox
						v-model="may_administrate"
						input-id="mayAdministrate"
						:binary="true"
						:pt:box:class="'data-[p=checked]:bg-warning-700 data-[p=checked]:border-warning-700'"
					>
						<template #icon="{ checked }">
							<i v-if="checked" class="pi pi-exclamation-triangle text-xs text-white" />
						</template>
					</Checkbox>
					<label for="mayAdministrate" class="ltr:ml-2 rtl:mr-2 cursor-pointer">
						{{ $t("users.create_edit.admin_rights") }} <SETag />
					</label>
				</div>
				<div class="w-full flex items-center text-muted-color gap-2 pt-1">
					<label class="shrink-0">{{ $t("users.create_edit.upload_trust_level") }}</label>
					<Select
						v-model="upload_trust_level"
						:options="trustLevelOptions"
						option-label="label"
						option-value="value"
						class="w-full border-none"
					/>
				</div>
				<div v-if="is_se_enabled || is_se_preview_enabled" class="w-full items-center text-muted-color">
					<Checkbox v-model="has_quota" input-id="hasQuota" :binary="true" />
					<label for="hasQuota" class="ltr:ml-2 rtl:mr-2 cursor-pointer">{{ $t("users.create_edit.quota") }} <SETag /></label>
				</div>
				<div v-if="has_quota === true" class="w-full flex items-center text-muted-color">
					<InputText id="quotaKb" v-model="quota_kb" aria-label="quotaKb" class="w-1/2!" />
					<label class="pl-4 w-1/2" for="quotaKb">{{ $t("users.create_edit.quota_kb") }}</label>
				</div>
				<div v-if="canEditServerPath" class="w-full flex flex-col text-muted-color pt-2">
					<FloatLabel class="w-full" variant="on">
						<InputText
							id="serverPath"
							v-model="server_path"
							aria-label="Server import path"
							class="font-mono"
							:invalid="serverPathError !== undefined"
						/>
						<label for="serverPath">{{ $t("users.create_edit.server_path") }}</label>
					</FloatLabel>
					<small v-if="serverPathError !== undefined" class="text-danger-700">{{ serverPathError }}</small>
					<small>{{ $t("users.create_edit.server_path_hint") }}</small>
				</div>
				<div v-if="is_se_enabled" class="w-full flex items-center text-muted-color pt-2">
					<FloatLabel variant="on">
						<Textarea id="note" v-model="note" class="w-full h-18" :rows="2" :cols="40" />
						<label for="note">{{ $t("users.create_edit.note") }}</label>
					</FloatLabel>
				</div>
			</div>
			<div class="flex">
				<Button
					severity="secondary"
					class="w-full border-0 rounded-none ltr:rounded-bl-lg rtl:rounded-br-lg font-bold"
					@click="closeCallback"
				>
					{{ $t("dialogs.button.cancel") }}
				</Button>
				<Button
					v-if="!props.isEdit"
					class="w-full border-0 bg-transparent text-create-600 hover:bg-create-600 hover:text-white rounded-none ltr:rounded-br-lg rtl:rounded-bl-lg font-bold"
					:disabled="username === undefined || password === undefined || username === '' || password === ''"
					@click="createUser"
				>
					<i class="pi pi-user-plus" /><span class="hidden md:inline">{{ $t("users.create_edit.create") }}</span>
				</Button>
				<Button
					v-else
					severity="contrast"
					class="w-full border-0 rounded-none ltr:rounded-br-lg rtl:rounded-bl-lg font-bold"
					:disabled="username === undefined || username === ''"
					@click="editUser"
				>
					<i class="pi pi-user-edit" /><span class="hidden md:inline">{{ $t("users.create_edit.edit") }}</span>
				</Button>
			</div>
		</template>
	</Dialog>
</template>
<script setup lang="ts">
import { computed, Ref, ref, watch } from "vue";
import Dialog from "primevue/dialog";
import Button from "primevue/button";
import Checkbox from "primevue/checkbox";
import FloatLabel from "primevue/floatlabel";
import Select from "primevue/select";
import { useToast } from "primevue/usetoast";
import InputText from "@/v7/components/forms/basic/InputText.vue";
import InputPassword from "@/v7/components/forms/basic/InputPassword.vue";
import UserManagementService from "@/services/user-management-service";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { storeToRefs } from "pinia";
import Textarea from "@/v7/components/forms/basic/Textarea.vue";
import SETag from "@/v7/components/icons/SETag.vue";
import UsersService from "@/services/users-service";
import { useGlobalRights } from "@/composables/useGlobalRights";
import { trans } from "laravel-vue-i18n";

const lycheeStore = useLycheeStateStore();
const { is_se_preview_enabled, is_se_enabled } = storeToRefs(lycheeStore);

const trustLevelOptions = computed(() => {
	if (is_se_enabled.value || is_se_preview_enabled.value) {
		return [
			{ value: "trusted" as App.Enum.UserUploadTrustLevel, label: "Trusted" },
			{ value: "trust_but_verify" as App.Enum.UserUploadTrustLevel, label: "Trust but Verify" },
			{ value: "monitor" as App.Enum.UserUploadTrustLevel, label: "Monitor" },
			{ value: "check" as App.Enum.UserUploadTrustLevel, label: "Check" },
		];
	} else {
		return [
			{ value: "trusted" as App.Enum.UserUploadTrustLevel, label: "Trusted" },
			{ value: "check" as App.Enum.UserUploadTrustLevel, label: "Check" },
		];
	}
});

const visible = defineModel("visible") as Ref<boolean>;
const props = defineProps<{
	user: App.Http.Resources.Models.UserManagementResource | undefined;
	isEdit: boolean;
}>();

const id = ref<number | undefined>(props.user?.id);
const username = ref<string | undefined>(props.user?.username);
const note = ref<string | undefined>(props.user?.note ?? undefined);
const password = ref<string | undefined>(undefined);
const may_edit_own_settings = ref(props.user?.may_edit_own_settings ?? false);
const may_administrate = ref(props.user?.may_administrate ?? false);
const may_upload = ref(props.user?.may_upload ?? false);
const may_share = ref(props.user?.may_share ?? false);
const may_edit = ref(props.user?.may_edit ?? false);
const may_use_mcp = ref(props.user?.may_use_mcp ?? false);

// Upload implies share and edit (Feature 118, FR-118-22): while upload is ticked both
// show ticked and locked; unticking upload shows their own values again.
const shareRights = computed<boolean>({
	get: () => may_upload.value || may_share.value,
	set: (v) => {
		may_share.value = v;
	},
});
const contentRights = computed<boolean>({
	get: () => may_upload.value || may_edit.value,
	set: (v) => {
		may_edit.value = v;
	},
});
const has_quota = ref(props.user?.quota_kb !== undefined && props.user?.quota_kb !== null);
const quota_kb = ref(props.user?.quota_kb?.toString() ?? "0");
const upload_trust_level = ref<App.Enum.UserUploadTrustLevel>(props.user?.upload_trust_level ?? "trusted");
const { rights } = useGlobalRights();
const server_path = ref<string>(props.user?.server_path ?? "");
const serverPathError = ref<string | undefined>(undefined);

const toast = useToast();

// Only the server owner may change the path (FR-115-19): the field is hidden for anyone else.
const canEditServerPath = computed(() => rights.value?.user_management.can_edit_server_path ?? false);

// Always sent. Empty field = import from server disabled.
// Other admins send `null`, ignored by the server: a stale stored path cannot fail their save.
function serverPathPayload(): string | null {
	const value = server_path.value.trim();
	return !canEditServerPath.value || value === "" ? null : value;
}

function onSaveError(e: { response: { status: number; data: { message: string; errors?: Record<string, string[]> } } }) {
	serverPathError.value = e.response.status === 422 ? e.response.data.errors?.server_path?.[0] : undefined;
	toast.add({ severity: "error", summary: trans("toasts.error"), detail: e.response.data.message, life: 3000 });
}
const emits = defineEmits<{
	refresh: [];
}>();

function createUser() {
	if (username.value === undefined || password.value === undefined) {
		return;
	}

	UserManagementService.create({
		username: username.value,
		password: password.value,
		may_edit_own_settings: may_edit_own_settings.value,
		may_administrate: may_administrate.value,
		may_upload: may_upload.value,
		may_share: may_share.value,
		may_edit: may_edit.value,
		may_use_mcp: may_use_mcp.value,
		upload_trust_level: upload_trust_level.value,
		has_quota: is_se_enabled ? has_quota.value : undefined,
		quota_kb: is_se_enabled ? parseInt(quota_kb.value) : undefined,
		note: is_se_enabled ? note.value : undefined,
		server_path: serverPathPayload(),
	})
		.then(() => {
			visible.value = false;
			password.value = undefined;
			may_upload.value = false;
			may_share.value = false;
			may_edit.value = false;
			may_use_mcp.value = false;
			may_administrate.value = false;
			may_edit_own_settings.value = false;
			username.value = undefined;
			has_quota.value = false;
			quota_kb.value = "0";
			upload_trust_level.value = "trusted";
			server_path.value = "";
			serverPathError.value = undefined;
			toast.add({ severity: "success", summary: trans("toasts.success"), detail: trans("users.user_created"), life: 3000 });
			emits("refresh");

			// Clear user count as it is cachable.
			UsersService.clearCount();
		})
		.catch(onSaveError);
}

function editUser() {
	if (username.value === undefined || id.value === undefined) {
		return;
	}

	UserManagementService.edit({
		id: id.value,
		username: username.value,
		password: password.value,
		may_edit_own_settings: may_edit_own_settings.value,
		may_administrate: may_administrate.value,
		may_upload: may_upload.value,
		may_share: may_share.value,
		may_edit: may_edit.value,
		may_use_mcp: may_use_mcp.value,
		upload_trust_level: upload_trust_level.value,
		has_quota: is_se_enabled ? has_quota.value : undefined,
		quota_kb: is_se_enabled ? parseInt(quota_kb.value) : undefined,
		note: is_se_enabled ? note.value : undefined,
		server_path: serverPathPayload(),
	})
		.then(() => {
			visible.value = false;
			password.value = undefined;
			may_upload.value = false;
			may_share.value = false;
			may_edit.value = false;
			may_use_mcp.value = false;
			may_administrate.value = false;
			may_edit_own_settings.value = false;
			username.value = undefined;
			has_quota.value = false;
			quota_kb.value = "0";
			upload_trust_level.value = "trusted";
			server_path.value = "";
			serverPathError.value = undefined;
			toast.add({ severity: "success", summary: trans("users.change_saved"), detail: trans("users.user_updated"), life: 3000 });
			emits("refresh");
		})
		.catch(onSaveError);
}

watch(
	() => props.user,
	(newUser: App.Http.Resources.Models.UserManagementResource | undefined, _oldUser) => {
		id.value = newUser?.id;
		username.value = newUser?.username;
		may_edit_own_settings.value = newUser?.may_edit_own_settings ?? false;
		may_administrate.value = newUser?.may_administrate ?? false;
		may_upload.value = newUser?.may_upload ?? false;
		may_share.value = newUser?.may_share ?? false;
		may_edit.value = newUser?.may_edit ?? false;
		may_use_mcp.value = newUser?.may_use_mcp ?? false;
		has_quota.value = newUser?.quota_kb !== undefined && newUser?.quota_kb !== null;
		quota_kb.value = newUser?.quota_kb?.toString() ?? "0";
		upload_trust_level.value = newUser?.upload_trust_level ?? "trusted";
		server_path.value = newUser?.server_path ?? "";
		serverPathError.value = undefined;
	},
);
</script>
