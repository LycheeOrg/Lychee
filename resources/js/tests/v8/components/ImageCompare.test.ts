/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vite-plus/test";
import { mount, type VueWrapper } from "@vue/test-utils";
import ImageCompare from "@/v8/components/ImageCompare.vue";

/**
 * Feature 134 (FR-134-19, NFR-134-08, S-134-34): a before/after slider, the
 * behaviour of OpenVue's (PrimeVue's) ImageCompare rebuilt for v8. The left
 * image lies over the right one, cut at the handle.
 */
let wrapper: VueWrapper | undefined;

function mountCompare(props: Record<string, unknown> = {}) {
	wrapper = mount(ImageCompare, {
		props: { label: "Compare", ...props },
		slots: {
			left: '<img data-image="left" src="left.jpg" />',
			right: '<img data-image="right" src="right.jpg" />',
		},
		attachTo: document.body,
		global: { stubs: { UIcon: true, Icon: true } },
	});
	return wrapper;
}

function leftSide(compare: VueWrapper) {
	return compare.find('[data-side="left"]');
}

/** How much of the left image is cut away on its right, in percent (an `inset(0 N% 0 0)` clip path). */
function cutAway(compare: VueWrapper): number | undefined {
	const match = /^inset\(0(?:px)? ([\d.]+)% 0(?:px)? 0(?:px)?\)$/.exec((leftSide(compare).element as HTMLElement).style.clipPath);
	return match === null ? undefined : Number(match[1]);
}

function handle(compare: VueWrapper) {
	return compare.find("[data-handle]");
}

/** Gives the slider a box 200 px wide starting 100 px from the left. */
function placeAt(compare: VueWrapper) {
	vi.spyOn(compare.element, "getBoundingClientRect").mockReturnValue({ left: 100, width: 200, top: 0, height: 100 } as DOMRect);
}

afterEach(() => {
	wrapper?.unmount();
	wrapper = undefined;
	vi.restoreAllMocks();
});

describe("ImageCompare", () => {
	it("shows both images, the left one cut at the handle, which starts in the middle", () => {
		const compare = mountCompare();

		expect(compare.find('[data-side="right"] [data-image="right"]').exists()).toBe(true);
		expect(leftSide(compare).find('[data-image="left"]').exists()).toBe(true);
		expect(cutAway(compare)).toBe(50);
		expect(handle(compare).attributes("style")).toContain("left: 50%");
	});

	it("moves the cut and the handle with the range, and reports the value", async () => {
		const compare = mountCompare();

		await compare.find('input[type="range"]').setValue(30);

		expect(cutAway(compare)).toBe(70);
		expect(handle(compare).attributes("style")).toContain("left: 30%");
		expect(compare.emitted("update:modelValue")?.at(-1)).toEqual([30]);
	});

	it("follows the value it is given", async () => {
		const compare = mountCompare({ modelValue: 80 });
		expect(handle(compare).attributes("style")).toContain("left: 80%");

		await compare.setProps({ modelValue: 10 });
		expect(cutAway(compare)).toBe(90);
	});

	it("puts the handle where the image is pressed and follows the drag until released", async () => {
		const compare = mountCompare();
		placeAt(compare);

		await compare.trigger("pointerdown", { clientX: 150, pointerId: 1 });
		expect(handle(compare).attributes("style")).toContain("left: 25%");

		await compare.trigger("pointermove", { clientX: 250, pointerId: 1 });
		expect(handle(compare).attributes("style")).toContain("left: 75%");

		await compare.trigger("pointermove", { clientX: 900, pointerId: 1 });
		expect(handle(compare).attributes("style")).toContain("left: 100%");

		await compare.trigger("pointerup", { clientX: 900, pointerId: 1 });
		await compare.trigger("pointermove", { clientX: 150, pointerId: 1 });
		expect(handle(compare).attributes("style")).toContain("left: 100%");
	});

	it("ignores a pointer moving without a press", async () => {
		const compare = mountCompare();
		placeAt(compare);

		await compare.trigger("pointermove", { clientX: 120, pointerId: 1 });

		expect(handle(compare).attributes("style")).toContain("left: 50%");
	});

	it("gives the keys to the range a press focuses", async () => {
		const compare = mountCompare();
		placeAt(compare);

		await compare.trigger("pointerdown", { clientX: 150, pointerId: 1 });

		expect(document.activeElement).toBe(compare.find('input[type="range"]').element);
	});

	it("is a labelled range from 0 to 100, laid out left to right in every locale", () => {
		const compare = mountCompare({ label: "Compare version 1 with the current version" });
		const range = compare.find('input[type="range"]');

		expect(range.attributes("min")).toBe("0");
		expect(range.attributes("max")).toBe("100");
		expect(range.attributes("aria-label")).toBe("Compare version 1 with the current version");
		expect(compare.attributes("dir")).toBe("ltr");
	});

	it("focuses its range on request", () => {
		const compare = mountCompare();

		(compare.vm as unknown as { focus: () => void }).focus();

		expect(document.activeElement).toBe(compare.find('input[type="range"]').element);
	});
});
