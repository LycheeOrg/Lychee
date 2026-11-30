import init, { zxcvbn, ZxcvbnResult } from "@lychee-org/zxcvbn-wasm";
import { computed, ref, Ref } from "vue";
import { trans } from "laravel-vue-i18n";

let readyPromise: Promise<unknown> | undefined;
const ready = ref(false);

export function initZxcvbn(): Promise<unknown> {
	readyPromise ??= init().then(() => {
		ready.value = true;
	});
	return readyPromise;
}

export function usePasswordStrength(modelValue: Ref<string | null | undefined>) {
	initZxcvbn();

	const text = computed(() => {
		if (!result.value) return trans("profile.password_input.empty");
		if (result.value.score === 0) return trans("profile.password_input.empty");
		if (result.value.score <= 2) return trans("profile.password_input.weak");
		if (result.value.score === 3) return trans("profile.password_input.medium");
		return trans("profile.password_input.strong");
	});

	const result = computed<ZxcvbnResult | undefined>(() => (ready.value && modelValue.value ? zxcvbn(modelValue.value) : undefined));

	const color = computed(() => {
		if (!result.value) return "neutral";
		if (result.value.score <= 1) return "error";
		if (result.value.score <= 2) return "warning";
		if (result.value.score === 3) return "warning";
		return "success";
	});
	const strength = computed(() => (result.value ? result.value.score + 1 : 0));

	return { color, text, strength, result, initZxcvbn };
}
