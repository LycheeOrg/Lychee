/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import { defineComponent, nextTick, ref } from "vue";
import { useFocusReturn } from "@/v8/composables/comments/useFocusReturn";

/** Feature 133, NFR-133-04: focus goes into the panel on open and back to its opener on close. */
describe("useFocusReturn", () => {
	it("focuses the panel when it opens and gives focus back when it closes", async () => {
		const shown = ref(false);
		const Host = defineComponent({
			setup() {
				const container = ref<HTMLElement | null>(null);
				useFocusReturn(shown, () => container.value);
				return { shown, container };
			},
			template: '<div><button id="opener">open</button><section v-if="shown" ref="container" tabindex="-1" id="panel">panel</section></div>',
		});
		const wrapper = mount(Host, { attachTo: document.body });

		const opener = wrapper.find("#opener").element as HTMLButtonElement;
		opener.focus();
		shown.value = true;
		await nextTick();
		await nextTick();
		expect(document.activeElement?.id).toBe("panel");

		shown.value = false;
		await nextTick();
		await nextTick();
		expect(document.activeElement).toBe(opener);

		wrapper.unmount();
	});
});
