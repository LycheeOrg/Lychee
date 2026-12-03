<template>
	<div class="w-full flex flex-wrap md:flex-nowrap items-center">
		<div class="w-9/12 lg:w-8/12 flex flex-wrap">
			<div class="w-2/3">
				{{ props.user.username }}
				<i
					v-if="props.user.may_administrate && props.user.is_owner"
					v-tooltip.top="$t('users.line.owner')"
					class="pi pi-crown text-red-600"
				></i>
				<i v-else-if="props.user.may_administrate" v-tooltip.top="$t('users.line.admin')" class="pi pi-crown text-orange-400"></i>
			</div>
			<div class="w-1/3 flex items-center justify-evenly">
				<div class="w-full text-center">
					<i v-if="props.user.may_upload" class="pi pi-check text-create-600"></i>
					<i v-else class="pi pi-times text-muted-color opacity-30"></i>
				</div>
				<div class="w-full text-center">
					<i v-if="props.user.may_share" class="pi pi-check text-create-600"></i>
					<i v-else class="pi pi-times text-muted-color opacity-30"></i>
				</div>
				<div class="w-full text-center">
					<i v-if="props.user.may_edit" class="pi pi-check text-create-600"></i>
					<i v-else class="pi pi-times text-muted-color opacity-30"></i>
				</div>
				<div class="w-full text-center">
					<i v-if="props.user.may_use_mcp" class="pi pi-check text-create-600"></i>
					<i v-else class="pi pi-times text-muted-color opacity-30"></i>
				</div>
				<div class="w-full text-center">
					<i v-if="props.user.may_edit_own_settings" class="pi pi-check text-create-600"></i>
					<i v-else class="pi pi-times text-muted-color opacity-30"></i>
				</div>
				<div class="w-full text-center">
					<i
						v-if="props.user.upload_trust_level === 'trusted'"
						v-tooltip.top="$t('users.create_edit.upload_trust_level_trusted')"
						class="pi pi-shield text-create-600"
					></i>
					<i
						v-else-if="props.user.upload_trust_level === 'trust_but_verify'"
						v-tooltip.top="$t('users.create_edit.upload_trust_level_trust_but_verify')"
						class="pi pi-shield text-blue-500"
					></i>
					<i
						v-else-if="props.user.upload_trust_level === 'monitor'"
						v-tooltip.top="$t('users.create_edit.upload_trust_level_monitor')"
						class="pi pi-shield text-yellow-500"
					></i>
					<i v-else v-tooltip.top="$t('users.create_edit.upload_trust_level_check')" class="pi pi-shield text-danger-600"></i>
				</div>
				<div v-if="isQuotaEnabled" class="w-full text-center">
					<i v-if="props.user.quota_kb !== null" v-tooltip.right="formattedQuota" class="pi pi-chart-pie text-muted-color"></i>
				</div>
			</div>
			<template v-if="showMetterBar">
				<ProgressBar
					v-if="value > 0"
					v-tooltip.bottom="formattedSpace"
					:value="value"
					:show-value="false"
					class="w-full mt-1.5 mb-3.5"
					:pt:value:class="colorMetterBar"
				/>
			</template>
		</div>
		<Button severity="contrast" class="border-none w-1/12 lg:w-2/12" :disabled="props.user.is_owner" @click="editUser">
			<i class="pi pi-user-edit" /><span class="hidden md:inline">{{ $t("users.line.edit") }}</span>
		</Button>
		<Button
			class="border-none bg-transparent text-danger-600 hover:bg-danger-700 hover:text-white w-1/12 lg:w-2/12"
			:disabled="props.user.is_owner"
			@click="deleteUser"
		>
			<i class="pi pi-user-minus" /><span class="hidden md:inline">{{ $t("users.line.delete") }}</span>
		</Button>
	</div>
</template>
<script setup lang="ts">
import { computed, ref, watch } from "vue";
import Button from "primevue/button";
import ProgressBar from "primevue/progressbar";
import { sizeToUnit } from "@/utils/StatsSizeVariantToColours";

const props = defineProps<{
	user: App.Http.Resources.Models.UserManagementResource;
	totalUsedSpace: number;
	isQuotaEnabled: boolean;
}>();

const value = computed(() => {
	if (props.user.quota_kb !== null) {
		return ((props.user.space ?? 0) * 100) / (props.user.quota_kb * 1024);
	}
	return ((props.user.space ?? 0) * 100) / (props.totalUsedSpace ?? 1);
});

const formattedQuota = computed(() => {
	if (props.user.quota_kb !== null) {
		return `${sizeToUnit(props.user.quota_kb * 1024)}`;
	}
	return "";
});

const formattedSpace = computed(() => {
	if (props.user.quota_kb !== null) {
		return `${sizeToUnit(props.user.space ?? 0)} / ${sizeToUnit(props.user.quota_kb * 1024)}`;
	}
	return props.user.space !== null ? sizeToUnit(props.user.space) : "";
});

const colorMetterBar = computed(() => {
	if (props.user.quota_kb !== null && value.value > 100) {
		return "bg-danger-600";
	}
	if (props.user.quota_kb !== null && value.value > 80) {
		return "bg-orange-500";
	}
	if (props.user.quota_kb !== null && value.value > 60) {
		return "bg-yellow-500";
	}
	if (props.user.quota_kb !== null) {
		return "bg-create-600";
	}
	return value.value > 100 ? "bg-danger-600" : "bg-info";
});

const showMetterBar = computed(() => {
	return props.user.space !== null;
});

const id = ref(props.user.id);

const emits = defineEmits<{
	deleteUser: [id: number];
	editUser: [id: number];
}>();

function deleteUser() {
	emits("deleteUser", id.value);
}

function editUser() {
	emits("editUser", id.value);
}

watch(
	() => props.user,
	(newUser: App.Http.Resources.Models.UserManagementResource, _oldUser) => {
		id.value = newUser.id;
	},
);
</script>
