<template>
	<UModal v-model:open="visible" :dismissible="true">
		<template #body>
			<div class="w-full flex flex-col gap-2 justify-center">
				<UFormField :label="$t('users.username')">
					<UInput id="username" v-model="username" class="w-full" :aria-label="$t('users.username')" :autofocus="true" />
				</UFormField>
				<UFormField :label="$t('users.password')">
					<InputPassword id="password" v-model="password" :aria-label="$t('users.password')" has-check />
				</UFormField>
				<UCheckbox v-model="may_upload" class="w-full" :label="$t('users.create_edit.upload_rights')" :ui="{ label: 'text-muted' }" />
				<UCheckbox
					v-model="shareRights"
					:disabled="may_upload"
					class="w-full"
					:label="$t('users.create_edit.share_rights')"
					:ui="{ label: 'text-muted' }"
				/>
				<UCheckbox
					v-model="contentRights"
					:disabled="may_upload"
					class="w-full"
					:label="$t('users.create_edit.content_rights')"
					:ui="{ label: 'text-muted' }"
				/>
				<UCheckbox v-model="may_use_mcp" class="w-full" :label="$t('users.create_edit.mcp_rights')" :ui="{ label: 'text-muted' }" />
				<UCheckbox
					v-model="may_edit_own_settings"
					class="w-full"
					:label="$t('users.create_edit.edit_rights')"
					:ui="{ label: 'text-muted' }"
				/>
				<UCheckbox
					v-if="is_se_enabled || is_se_preview_enabled"
					v-model="may_administrate"
					class="w-full"
					color="warning"
					:ui="{ label: 'text-muted' }"
				>
					<template #label> {{ $t("users.create_edit.admin_rights") }} <SETag /> </template>
				</UCheckbox>
				<div class="w-full flex items-center text-muted gap-2 pt-1">
					<label class="shrink-0">{{ $t("users.create_edit.upload_trust_level") }}</label>
					<USelectMenu v-model="uploadTrustLevelOption" :items="trustLevelOptions" label-key="label" class="w-full">
						<template #item-label="{ item }">{{ item.label }}</template>
					</USelectMenu>
				</div>
				<UCheckbox v-if="is_se_enabled || is_se_preview_enabled" v-model="has_quota" class="w-full" :ui="{ label: 'text-muted' }">
					<template #label>{{ $t("users.create_edit.quota") }} <SETag /></template>
				</UCheckbox>
				<div v-if="has_quota === true" class="w-full flex items-center gap-2 text-muted">
					<UInput id="quotaKb" v-model="quota_kb" class="w-1/2" :aria-label="$t('users.create_edit.quota_kb')" />
					<label class="pl-4 w-1/2" for="quotaKb">{{ $t("users.create_edit.quota_kb") }}</label>
				</div>
				<UFormField
					v-if="canEditServerPath"
					:label="$t('users.create_edit.server_path')"
					:help="$t('users.create_edit.server_path_hint')"
					:error="serverPathError"
					class="pt-2"
				>
					<UInput
						id="serverPath"
						v-model="server_path"
						class="w-full font-mono"
						placeholder="/srv/import/username"
						:aria-label="$t('users.create_edit.server_path')"
					/>
				</UFormField>
				<UFormField v-if="is_se_enabled" :label="$t('users.create_edit.note')" class="pt-2">
					<UTextarea id="note" v-model="noteForInput" class="w-full h-18" :rows="2" />
				</UFormField>
			</div>
		</template>
		<template #footer>
			<div class="flex w-full gap-2">
				<UButton
					color="neutral"
					variant="soft"
					class="flex-1 justify-center font-bold"
					@click="
						() => {
							visible = false;
						}
					"
				>
					{{ $t("dialogs.button.cancel") }}
				</UButton>
				<UButton
					v-if="!props.isEdit"
					color="success"
					variant="solid"
					class="flex-1 justify-center font-bold"
					:disabled="username === undefined || password === undefined || username === '' || password === ''"
					@click="createUser"
				>
					<UIcon name="lucide:user-plus" /><span class="hidden md:inline">{{ $t("users.create_edit.create") }}</span>
				</UButton>
				<UButton
					v-else
					color="neutral"
					variant="solid"
					class="flex-1 justify-center font-bold"
					:disabled="username === undefined || username === ''"
					@click="editUser"
				>
					<UIcon name="lucide:user-pen" /><span class="hidden md:inline">{{ $t("users.create_edit.edit") }}</span>
				</UButton>
			</div>
		</template>
	</UModal>
</template>
<script setup lang="ts">
import { computed, Ref, ref, watch } from "vue";
import { useAppToast } from "@/v8/composables/useAppToast";
import InputPassword from "@/v8/components/forms/basic/InputPassword.vue";
import UserManagementService from "@/services/user-management-service";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { storeToRefs } from "pinia";
import SETag from "@/v8/components/icons/SETag.vue";
import UsersService from "@/services/users-service";
import { useGlobalRights } from "@/composables/useGlobalRights";
import { trans } from "laravel-vue-i18n";

const lycheeStore = useLycheeStateStore();
const { is_se_preview_enabled, is_se_enabled } = storeToRefs(lycheeStore);

type TrustLevelOption = { value: App.Enum.UserUploadTrustLevel; label: string };

const trustLevelOptions = computed<TrustLevelOption[]>(() => {
	if (is_se_enabled.value || is_se_preview_enabled.value) {
		return [
			{ value: "trusted", label: trans("users.create_edit.trust_level_options.trusted") },
			{ value: "trust_but_verify", label: trans("users.create_edit.trust_level_options.trust_but_verify") },
			{ value: "monitor", label: trans("users.create_edit.trust_level_options.monitor") },
			{ value: "check", label: trans("users.create_edit.trust_level_options.check") },
		];
	} else {
		return [
			{ value: "trusted", label: trans("users.create_edit.trust_level_options.trusted") },
			{ value: "check", label: trans("users.create_edit.trust_level_options.check") },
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

const uploadTrustLevelOption = computed<TrustLevelOption | undefined>({
	get: () => trustLevelOptions.value.find((o) => o.value === upload_trust_level.value),
	set: (v) => {
		if (v) upload_trust_level.value = v.value;
	},
});

// UTextarea's v-model requires `string | undefined` (no null).
const noteForInput = computed<string | undefined>({
	get: () => note.value ?? undefined,
	set: (v) => {
		note.value = v;
	},
});

const toast = useAppToast();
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
