/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import General from "@/v8/components/settings/General.vue";
import ConfigGroup from "@/v8/components/settings/ConfigGroup.vue";
import SelectOptionsField from "@/v8/components/forms/settings/SelectOptionsField.vue";
import { SelectBuilders, type SelectOption } from "@/config/constants";
import { useSettingsStore } from "@/stores/SettingsState";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key, loadLanguageAsync: vi.fn() }));

const applyGlobal = vi.fn();
vi.mock("@/v8/composables/useDarkMode", () => ({ useDarkMode: () => ({ applyGlobal }) }));

// Its colour picker imports a stylesheet that Node cannot load; this test does not need it.
vi.mock("@/v8/components/forms/settings/ColorField.vue", () => ({ default: { name: "ColorField", render: () => null } }));

const toast = { add: vi.fn() };
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => toast }));

function colorSchemeConfig(value: string): App.Http.Resources.Models.ConfigResource {
	return {
		key: "color_scheme",
		type: "light|dark|system",
		value,
		documentation: "Colour scheme of Lychee",
		details: "",
		is_expert: false,
		require_se: false,
		required_keys: [],
	} as unknown as App.Http.Resources.Models.ConfigResource;
}

const mocks = { $t: (key: string) => key };

// General reads its configs in onMounted, so the fields appear one render later.
async function mountGeneral(value: string) {
	const configs = [
		{ cat: "config", name: "config", configs: [colorSchemeConfig(value)] },
	] as unknown as App.Http.Resources.Models.ConfigCategoryResource[];
	const wrapper = shallowMount(General, { props: { hash: "a", configs }, global: { mocks, renderStubDefaultSlot: true } });
	await flushPromises();
	return wrapper;
}

type SelectProps = {
	config: App.Http.Resources.Models.ConfigResource;
	label?: string;
	options: SelectOption<string>[];
	mapper: (value: string) => SelectOption<string> | undefined;
};

// SelectOptionsField is generic, so test-utils types its props as `never`.
function selects(wrapper: VueWrapper) {
	return wrapper.findAllComponents(SelectOptionsField).map((field) => ({
		props: field.props() as unknown as SelectProps,
		emitFilled: (value: string) => field.vm.$emit("filled", "color_scheme", value),
	}));
}

function colorSchemeSelect(wrapper: VueWrapper) {
	return selects(wrapper).find((field) => field.props.config.key === "color_scheme");
}

// Feature 145 (FR-145-06, NFR-145-05, S-145-17, UI-145-01).
describe("Settings colour scheme select", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
		applyGlobal.mockReset();
		toast.add.mockReset();
	});

	it("General shows a labelled select with Light, Dark and System", async () => {
		const select = colorSchemeSelect(await mountGeneral("dark"));

		expect(select).toBeDefined();
		expect(select!.props.label).toBe("settings.system.color_scheme");
		expect(select!.props.options.map((option) => [option.value, option.label])).toEqual([
			["light", "settings.system.color_scheme_light"],
			["dark", "settings.system.color_scheme_dark"],
			["system", "settings.system.color_scheme_system"],
		]);
		expect(select!.props.mapper("system")?.value).toBe("system");
	});

	it("saves a change through the settings store and applies it once written", async () => {
		const write = vi.spyOn(useSettingsStore(), "write").mockResolvedValue(true);
		const wrapper = await mountGeneral("dark");

		colorSchemeSelect(wrapper)!.emitFilled("system");
		await flushPromises();

		expect(write).toHaveBeenCalledWith([{ key: "color_scheme", value: "system" }], expect.any(Function));
		expect(applyGlobal).toHaveBeenCalledWith("system");
		expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: "success" }));
	});

	it("applies nothing when the write is held back or fails", async () => {
		vi.spyOn(useSettingsStore(), "write").mockResolvedValueOnce(false).mockRejectedValueOnce(new Error("failed"));
		const wrapper = await mountGeneral("dark");

		colorSchemeSelect(wrapper)!.emitFilled("light");
		await flushPromises();
		colorSchemeSelect(wrapper)!.emitFilled("light");
		await flushPromises();

		expect(applyGlobal).not.toHaveBeenCalled();
		expect(toast.add).not.toHaveBeenCalled();
	});

	it("All settings renders color_scheme as the same select", () => {
		const config = colorSchemeConfig("light");
		const wrapper = shallowMount(ConfigGroup, { props: { configs: [config], allConfigs: [config], modified: [] }, global: { mocks } });
		const [select] = selects(wrapper);

		expect(select).toBeDefined();
		expect(select.props.mapper).toBe(SelectBuilders.buildColorScheme);
	});
});
