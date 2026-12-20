/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vite-plus/test";
import { flushPromises, shallowMount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import Users from "@/v7/views/admin/Users.vue";
import ListUser from "@/v7/components/forms/users/ListUser.vue";
import UserManagementService from "@/services/user-management-service";

const confirm_require = vi.fn();
vi.mock("primevue/useconfirm", () => ({ useConfirm: () => ({ require: confirm_require, close: vi.fn() }) }));
vi.mock("primevue/usetoast", () => ({ useToast: () => ({ add: vi.fn() }) }));
vi.mock("@/services/user-management-service", () => ({
	default: {
		get: vi.fn(() => Promise.resolve({ data: [{ id: 7, username: "alice", is_owner: false, space: null, quota_kb: null }] })),
		delete: vi.fn(() => Promise.resolve()),
	},
}));
vi.mock("@/services/users-service", () => ({ default: { clearCount: vi.fn() } }));
vi.mock("@/services/init-service", () => ({ default: { fetchInitData: vi.fn(() => new Promise(() => {})) } }));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string, replacements?: Record<string, string>) => `${key}${JSON.stringify(replacements ?? {})}` }));

async function requestDelete() {
	const wrapper = shallowMount(Users, { global: { mocks: { $t: (key: string) => key }, renderStubDefaultSlot: true } });
	await flushPromises();
	wrapper.findComponent(ListUser).vm.$emit("deleteUser", 7);
	await flushPromises();
	return wrapper;
}

describe("v7 Users", () => {
	beforeEach(() => {
		setActivePinia(createPinia());
	});

	afterEach(() => {
		vi.clearAllMocks();
	});

	it("asks before deleting a user, naming them and where their content goes", async () => {
		await requestDelete();

		expect(confirm_require).toHaveBeenCalledWith(expect.objectContaining({ message: 'users.confirm_delete.message{"username":"alice"}' }));
		expect(UserManagementService.delete).not.toHaveBeenCalled();
	});

	it("deletes the user once confirmed", async () => {
		await requestDelete();

		confirm_require.mock.calls[0][0].accept();
		await flushPromises();

		expect(UserManagementService.delete).toHaveBeenCalledWith({ id: 7 });
	});
});
