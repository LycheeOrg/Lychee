/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, describe, expect, it } from "vite-plus/test";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { defineComponent, h, ref, type Ref } from "vue";
import UModal from "@nuxt/ui/components/Modal.vue";
import ConfirmModalHost from "@/v8/components/modals/ConfirmModalHost.vue";
import { settleConfirmDialog, useConfirmDialog } from "@/v8/composables/useConfirmDialog";

/**
 * The confirmation is asked from views that are dialogs themselves: the photo
 * view is a full-screen one. Dialogs have no z-index, the last one in the
 * page is the one on top, so the confirmation must come after every dialog
 * that is open when it is asked. The real modal is mounted here: the order of
 * the dialogs in the page is what is tested.
 */
const PHOTO_VIEW = "photo view";
const QUESTION = "Make version 1 current?";

let wrapper: VueWrapper | undefined;
let isPhotoOpen: Ref<boolean>;

/** The application: the host, mounted once, then a full-screen dialog opened later, as the photo view is. */
function mountApp() {
	isPhotoOpen = ref(false);
	const app = defineComponent({
		setup() {
			return () => [
				h(ConfirmModalHost),
				isPhotoOpen.value
					? h(UModal, { open: true, fullscreen: true, dismissible: false, close: false }, { content: () => h("p", PHOTO_VIEW) })
					: null,
			];
		},
	});
	wrapper = mount(app, { attachTo: document.body, global: { mocks: { $t: (key: string) => key } } });
}

function dialogWith(text: string): Element {
	const found = [...document.body.querySelectorAll('[role="dialog"]')].find((dialog) => dialog.textContent?.includes(text));
	if (found === undefined) {
		throw new Error(`No dialog with "${text}"`);
	}
	return found;
}

function isAfter(later: Element, earlier: Element): boolean {
	return (earlier.compareDocumentPosition(later) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;
}

/** Asks, and waits for the dialog to be there; the answer is still to come. */
async function ask(): Promise<{ answer: Promise<boolean> }> {
	const answer = useConfirmDialog().confirm({ title: QUESTION, message: "The current image becomes version 1." });
	await flushPromises();
	return { answer };
}

afterEach(async () => {
	settleConfirmDialog(false);
	await flushPromises();
	wrapper?.unmount();
	wrapper = undefined;
	document.body.innerHTML = "";
});

describe("ConfirmModalHost", () => {
	it("shows the confirmation above a dialog opened after the host was mounted", async () => {
		mountApp();
		await flushPromises();
		isPhotoOpen.value = true;
		await flushPromises();

		await ask();

		expect(isAfter(dialogWith(QUESTION), dialogWith(PHOTO_VIEW))).toBe(true);
	});

	it("shows it above that dialog again when asked a second time", async () => {
		mountApp();
		await flushPromises();
		const first = await ask();
		settleConfirmDialog(false);
		expect(await first.answer).toBe(false);
		await flushPromises();
		isPhotoOpen.value = true;
		await flushPromises();

		await ask();

		expect(isAfter(dialogWith(QUESTION), dialogWith(PHOTO_VIEW))).toBe(true);
	});

	it("answers what is chosen", async () => {
		mountApp();
		await flushPromises();

		const asked = await ask();
		const buttons = dialogWith(QUESTION).querySelectorAll("button");
		buttons[buttons.length - 1].dispatchEvent(new MouseEvent("click", { bubbles: true }));

		expect(await asked.answer).toBe(true);
	});
});
