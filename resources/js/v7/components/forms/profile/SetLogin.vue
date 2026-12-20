<template>
	<Fieldset
		v-if="user && user.id !== null"
		:legend="$t('profile.login.header')"
		:toggleable="true"
		class="mb-4 hover:border-primary-500 pt-2 max-w-xl mx-auto"
	>
		<form>
			<div v-if="user.is_ldap" class="w-full p-4 text-muted-color">
				<i class="pi pi-info-circle ltr:mr-2 rtl:ml-2"></i>
				<span>{{ $t("profile.login.ldap_managed") }}</span>
				<Button severity="secondary" class="w-full font-bold border-none shrink rounded-xl mt-4" @click="isApiTokenOpen = !isApiTokenOpen">
					{{ $t("profile.login.api_token") }}
				</Button>
			</div>
			<template v-else>
				<div v-if="is_basic_auth_enabled" class="w-full mb-6">
					<div class="pb-4">
						{{ $t("profile.login.enter_current_password") }}
					</div>
					<FloatLabel variant="on">
						<InputPassword id="oldPassword" v-model="oldPassword" :invalid="!oldPassword && hasChanged" />
						<label for="oldPassword">{{ $t("profile.login.current_password") }}</label>
					</FloatLabel>
				</div>
				<div v-if="is_basic_auth_enabled" class="w-full mb-6">
					<div class="pb-4">
						{{ $t("profile.login.credentials_update") }}
					</div>
					<FloatLabel variant="on">
						<InputText id="username" v-model="username" />
						<label for="username">{{ $t("profile.login.username") }}</label>
					</FloatLabel>
					<FloatLabel class="mt-4" variant="on">
						<InputPassword id="password" v-model="password" />
						<label for="password">{{ $t("profile.login.new_password") }}</label>
					</FloatLabel>
					<FloatLabel class="mt-4" variant="on">
						<InputPassword id="password_confirmation" v-model="password_confirmation" :invalid="password !== password_confirmation" />
						<label for="password_confirmation">{{ $t("profile.login.confirm_new_password") }}</label>
					</FloatLabel>
				</div>
				<div class="w-full mb-6">
					<div class="pb-4">
						{{ $t("profile.login.display_name_instruction") }}
					</div>
					<FloatLabel variant="on">
						<InputText id="display_name" v-model="display_name" />
						<label for="display_name">{{ $t("profile.login.display_name") }}</label>
					</FloatLabel>
				</div>
				<div class="w-full">
					<div class="pb-4">
						{{ $t("profile.login.email_instruction") }}
					</div>
					<FloatLabel variant="on">
						<InputText id="email" v-model="email" />
						<label for="email">{{ $t("profile.login.email") }}</label>
					</FloatLabel>
				</div>
				<div class="flex w-full mt-4">
					<Button
						severity="contrast"
						class="w-full font-bold border-none shrink rounded-none ltr:rounded-l-xl rtl:rounded-r-xl"
						@click="save"
					>
						{{ $t("profile.login.change") }}
					</Button>
					<Button
						severity="secondary"
						class="w-full font-bold border-none shrink rounded-none ltr:rounded-r-xl rtl:rounded-l-xl"
						@click="isApiTokenOpen = !isApiTokenOpen"
					>
						{{ $t("profile.login.api_token") }}
					</Button>
				</div>
			</template>
		</form>
	</Fieldset>
	<ApiToken v-model="isApiTokenOpen" />
</template>
<script setup lang="ts">
import { computed, ref } from "vue";
import FloatLabel from "primevue/floatlabel";
import Button from "primevue/button";
import { useToast } from "primevue/usetoast";
import InputPassword from "@/v7/components/forms/basic/InputPassword.vue";
import InputText from "@/v7/components/forms/basic/InputText.vue";
import ApiToken from "@/v7/components/forms/profile/ApiToken.vue";
import ProfileService from "@/services/profile-service";
import AuthService from "@/services/auth-service";
import { trans } from "laravel-vue-i18n";
import Fieldset from "@/v7/components/forms/basic/Fieldset.vue";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { storeToRefs } from "pinia";

const isApiTokenOpen = ref(false);

const lycheeStore = useLycheeStateStore();
const { is_basic_auth_enabled } = storeToRefs(lycheeStore);

const user = ref<App.Http.Resources.Models.UserResource | undefined>(undefined);
const oldPassword = ref<string | undefined>(undefined);
const username = ref<string | undefined>(undefined);
const password = ref<string | undefined>(undefined);
const password_confirmation = ref<string | undefined>(undefined);
const email = ref<string | undefined>(undefined);
const display_name = ref<string | undefined>(undefined);

const toast = useToast();

const hasChanged = computed(() => {
	return (
		username.value !== user.value?.username ||
		(password.value ?? "") !== "" ||
		(password_confirmation.value ?? "") !== "" ||
		(email.value ?? "") !== (user.value?.email ?? "") ||
		(display_name.value ?? "") !== (user.value?.display_name ?? "")
	);
});

function load() {
	AuthService.user().then((data) => {
		user.value = data.data;
		username.value = data.data.username as string;
		email.value = data.data.email ?? undefined;
		display_name.value = data.data.display_name ?? undefined;
	});
}

function save() {
	if (hasChanged.value === true && !oldPassword.value && is_basic_auth_enabled.value) {
		toast.add({
			severity: "error",
			summary: trans("profile.login.missing_fields"),
			life: 3000,
		});
		return;
	}

	ProfileService.update({
		old_password: oldPassword.value as string,
		username: username.value as string,
		password: password.value ?? null,
		password_confirmation: password_confirmation.value ?? null,
		email: email.value ?? null,
		display_name: display_name.value ?? null,
	})
		.then((data) => {
			// The saved values are the new reference: nothing is left unsaved.
			user.value = data.data;
			oldPassword.value = undefined;
			username.value = data.data.username as string;
			password.value = undefined;
			password_confirmation.value = undefined;
			email.value = data.data.email ?? undefined;
			display_name.value = data.data.display_name ?? undefined;
			toast.add({
				severity: "success",
				summary: trans("toasts.success"),
				life: 3000,
			});
		})
		.catch((e) => {
			toast.add({
				severity: "error",
				summary: trans("toasts.error"),
				detail: e.response.data.message,
				life: 3000,
			});
		});
}

load();
</script>
