/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import Users from "@/v8/views/admin/Users.vue";
import UserManagementService from "@/services/user-management-service";

const confirm = vi.fn();
vi.mock("@/v8/composables/useConfirmDialog", () => ({ useConfirmDialog: () => ({ confirm }) }));
vi.mock("@/services/user-management-service", () => ({
	default: {
		get: vi.fn(() => Promise.resolve({ data: [{ id: 7, username: "alice", is_owner: false, space: null, quota_kb: null }] })),
		delete: vi.fn(() => Promise.resolve()),
	},
}));
vi.mock("@/services/users-service", () => ({ default: { clearCount: vi.fn() } }));
vi.mock("@/services/init-service", () => ({ default: { fetchInitData: vi.fn(() => new Promise(() => {})) } }));
vi.mock("@/v8/composables/useAppToast", () => ({ useAppToast: () => ({ add: vi.fn() }) }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string, replacements?: Record<string, string>) => `${key}${JSON.stringify(replacements ?? {})}` }));

// Renders the row actions of every user, the only cells this test needs.
const table = {
	props: ["data"],
	template: '<div><div v-for="row in data" :key="row.id"><slot name="actions-cell" :row="{ original: row }" /></div></div>',
};
const button = { props: ["label"], emits: ["click"], template: "<button @click=\"$emit('click')\">{{ label }}</button>" };

function mountUsers() {
	return shallowMount(Users, {
		global: {
			stubs: { UTable: table, Table: table, UButton: button, Button: button },
			mocks: { $t: (key: string) => key },
		},
	});
}

async function clickDelete(wrapper: ReturnType<typeof mountUsers>) {
	const deleteButton = wrapper.findAll("button").find((b) => b.text() === "users.line.delete");
	await deleteButton!.trigger("click");
	await flushPromises();
}

describe("v8 Users", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("asks before deleting a user, naming them and where their content goes", async () => {
		confirm.mockResolvedValue(false);
		const wrapper = mountUsers();
		await flushPromises();

		await clickDelete(wrapper);

		expect(confirm).toHaveBeenCalledWith(
			expect.objectContaining({ message: 'users.confirm_delete.message{"username":"alice"}', severity: "danger" }),
		);
		expect(UserManagementService.delete).not.toHaveBeenCalled();
	});

	it("deletes the user once confirmed", async () => {
		confirm.mockResolvedValue(true);
		const wrapper = mountUsers();
		await flushPromises();

		await clickDelete(wrapper);

		expect(UserManagementService.delete).toHaveBeenCalledWith({ id: 7 });
	});
});
