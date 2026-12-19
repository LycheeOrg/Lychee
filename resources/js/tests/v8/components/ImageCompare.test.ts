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

/** How much of the top image is cut away at its bottom, in percent (an `inset(0 0 N% 0)` clip path, maybe shortened). */
function cutAwayBelow(compare: VueWrapper): number | undefined {
	const match = /^inset\(0(?:px)? 0(?:px)? ([\d.]+)%(?: 0(?:px)?)?\)$/.exec((leftSide(compare).element as HTMLElement).style.clipPath);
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

	it("moves the handle with the wheel, down or right to the right, by the distance scrolled", async () => {
		const compare = mountCompare();
		placeAt(compare);
		const wheel = (init: WheelEventInit) => {
			const event = new WheelEvent("wheel", { cancelable: true, ...init });
			compare.element.dispatchEvent(event);
			return event;
		};

		const down = wheel({ deltaY: 20 });
		await compare.vm.$nextTick();
		expect(cutAway(compare)).toBe(40);
		expect(down.defaultPrevented).toBe(true);

		wheel({ deltaX: -40, deltaY: 5 });
		await compare.vm.$nextTick();
		expect(cutAway(compare)).toBe(60);

		wheel({ deltaY: 1, deltaMode: WheelEvent.DOM_DELTA_LINE });
		await compare.vm.$nextTick();
		expect(cutAway(compare)).toBe(52);

		wheel({ deltaY: -1, deltaMode: WheelEvent.DOM_DELTA_PAGE });
		await compare.vm.$nextTick();
		expect(cutAway(compare)).toBe(100);
	});

	it("tells which side is under the pointer when it changes, and when the pointer leaves", async () => {
		const compare = mountCompare();
		placeAt(compare);

		await compare.trigger("pointermove", { clientX: 150, pointerId: 1 });
		await compare.trigger("pointermove", { clientX: 160, pointerId: 1 });
		await compare.trigger("pointermove", { clientX: 260, pointerId: 1 });
		await compare.trigger("pointerleave", { pointerId: 1 });

		expect(compare.emitted("hover")).toEqual([["left"], ["right"], [undefined]]);
	});

	it("tells the new side when the handle passes under a pointer that does not move, by wheel or keys", async () => {
		const compare = mountCompare();
		placeAt(compare);

		await compare.trigger("pointermove", { clientX: 260, pointerId: 1 });
		compare.element.dispatchEvent(new WheelEvent("wheel", { cancelable: true, deltaY: 80 }));
		await compare.vm.$nextTick();
		await compare.find('input[type="range"]').setValue(70);
		await compare.trigger("pointerleave", { pointerId: 1 });
		await compare.find('input[type="range"]').setValue(90);

		expect(compare.emitted("hover")).toEqual([["right"], ["left"], ["right"], [undefined]]);
	});

	it("takes the pointer from where a drag ends, so the wheel after it tells the right side", async () => {
		const compare = mountCompare();
		placeAt(compare);

		await compare.trigger("pointermove", { clientX: 280, pointerId: 1 });
		await compare.trigger("pointerdown", { clientX: 150, pointerId: 1 });
		await compare.trigger("pointerup", { clientX: 150, pointerId: 1 });
		compare.element.dispatchEvent(new WheelEvent("wheel", { cancelable: true, deltaY: 20 }));
		await compare.vm.$nextTick();

		expect(compare.emitted("hover")).toEqual([["right"], ["left"]]);
	});

	it("draws its bar and knob dark in dark mode, white only in light mode", () => {
		const compare = mountCompare();
		const bar = handle(compare);
		const knob = bar.find("div");

		for (const part of [bar, knob]) {
			const classes = part.classes();
			expect(classes).toContain("dark:bg-neutral-800");
			expect(classes.filter((name) => name.startsWith("bg-white"))).toHaveLength(1);
			expect(classes.some((name) => name.startsWith("dark:bg-white"))).toBe(false);
		}
		expect(knob.classes()).toContain("dark:text-neutral-100");
	});
});

describe("ImageCompare with a horizontal separator (owner 2026-12-19)", () => {
	it("puts the left image on top, cut at a handle lying across", () => {
		const compare = mountCompare({ separator: "horizontal" });

		expect(cutAwayBelow(compare)).toBe(50);
		expect(handle(compare).attributes("style")).toContain("top: 50%");
		expect(handle(compare).find('[name="lucide:chevrons-up-down"]').exists()).toBe(true);
		expect(compare.classes()).toContain("cursor-ns-resize");
	});

	it("moves the handle where the image is pressed and down with the wheel, by the height", async () => {
		const compare = mountCompare({ separator: "horizontal" });
		placeAt(compare);

		await compare.trigger("pointerdown", { clientY: 25, pointerId: 1 });
		expect(handle(compare).attributes("style")).toContain("top: 25%");

		compare.element.dispatchEvent(new WheelEvent("wheel", { cancelable: true, deltaY: 10 }));
		await compare.vm.$nextTick();
		expect(handle(compare).attributes("style")).toContain("top: 35%");
		expect(cutAwayBelow(compare)).toBe(65);
	});

	it("is a vertical range counted from the bottom, so the up key moves the handle up", async () => {
		const compare = mountCompare({ separator: "horizontal" });
		const range = compare.find('input[type="range"]');

		expect(range.attributes("aria-orientation")).toBe("vertical");
		await range.setValue(70);

		expect(handle(compare).attributes("style")).toContain("top: 30%");
		expect(compare.emitted("update:modelValue")?.at(-1)).toEqual([30]);
	});

	it("tells the top image from the bottom one under the pointer", async () => {
		const compare = mountCompare({ separator: "horizontal" });
		placeAt(compare);

		await compare.trigger("pointermove", { clientY: 20, pointerId: 1 });
		await compare.trigger("pointermove", { clientY: 70, pointerId: 1 });

		expect(compare.emitted("hover")).toEqual([["left"], ["right"]]);
	});

	it("goes back to a vertical separator, the handle where it was", async () => {
		const compare = mountCompare({ separator: "horizontal", modelValue: 20 });

		await compare.setProps({ separator: "vertical" });

		expect(handle(compare).attributes("style")).toContain("left: 20%");
		expect(cutAway(compare)).toBe(80);
		expect(compare.find('input[type="range"]').attributes("aria-orientation")).toBe("horizontal");
	});
});
