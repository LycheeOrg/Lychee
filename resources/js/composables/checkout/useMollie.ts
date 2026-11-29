import { ToastLike } from "@/composables/toast-contract";
import { Ref, ref } from "vue";
import { trans } from "laravel-vue-i18n";
import WebshopService from "@/services/webshop-service";
import { AxiosError, AxiosResponse } from "axios";

// oxlint-disable-next-line @typescript-eslint/no-explicit-any
const mollie = ref<any | undefined>(undefined);
// oxlint-disable-next-line @typescript-eslint/no-explicit-any
const mollieComponent = ref<any | undefined>(undefined);

/**
 * Literal colours for the Mollie card fields. They render inside Mollie's own
 * cross-origin iframe, which cannot see this app's stylesheets or CSS custom
 * properties, so each frontend resolves its theme to concrete values itself
 * (v7 from its PrimeVue tokens, v8 from the rendered Nuxt UI colours).
 */
export type MollieColors = {
	backgroundColor: string;
	color: string;
};

export type MollieColorResolver = (container: HTMLElement) => MollieColors;

async function waitForElement(id: string, timeoutMs: number = 5000): Promise<HTMLElement> {
	return new Promise((resolve, reject) => {
		const startTime = Date.now();
		const interval = setInterval(() => {
			const element = document.getElementById(id);
			if (element) {
				clearInterval(interval);
				resolve(element);
			} else if (Date.now() - startTime > timeoutMs) {
				clearInterval(interval);
				reject(new Error(`Element with id "${id}" not found within ${timeoutMs}ms`));
			}
		}, 100);
	});
}

export function useMollie(toast: ToastLike) {
	async function mountMollie(options: Ref<undefined | App.Http.Resources.Shop.CheckoutOptionResource>, resolveColors: MollieColorResolver) {
		if (options.value?.mollie_profile_id === undefined || options.value?.mollie_profile_id === null || options.value?.mollie_profile_id === "") {
			toast.add({
				severity: "error",
				summary: trans("webshop.useMollie.error"),
				detail: trans("webshop.useMollie.profileNotConfigured"),
				life: 3000,
			});
			return;
		}

		const container = await waitForElement("checkout");

		// @ts-expect-error - Mollie is loaded from CDN
		mollie.value = Mollie(options.value.mollie_profile_id, { testmode: options.value.is_test_mode });
		const optionsStyle = {
			styles: {
				base: {
					...resolveColors(container),
					fontSize: "16px",
					"::placeholder": {
						color: "transparent",
					},
				},
				valid: {
					color: "#090",
				},
			},
		};
		mollieComponent.value = mollie.value.createComponent("card", optionsStyle);
		mollieComponent.value.mount("#checkout");
	}

	async function processMolliePayment(
		handleSuccess: (response: AxiosResponse<App.Http.Resources.Shop.CheckoutResource>) => void,
		handleError: (error: AxiosError) => void,
	) {
		const { token, error } = await mollie.value.createToken();
		if (error) {
			// Something wrong happened while creating the token. Handle this situation gracefully.
			toast.add({
				severity: "error",
				summary: trans("toasts.error"),
				detail: trans("webshop.useMollie.somethingWentWrong"),
				life: 5000,
			});
			return;
		}

		WebshopService.Checkout.processCheckout({
			additional_data: {
				cardToken: token,
			},
		})
			.then(handleSuccess)
			.catch(handleError);
	}

	return {
		mollie,
		mountMollie,
		mollieComponent,
		processMolliePayment,
	};
}
