/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// @vitest-environment jsdom
import { describe, expect, it } from "vite-plus/test";
import { mount } from "@vue/test-utils";
import C2paPanel from "@/v8/components/gallery/photoModule/C2paPanel.vue";

/** Feature 138, FR-138-14, FR-138-15 (UI-138-02): the summary of a photo's Content Credentials. */

type Verdict = App.Http.Resources.C2pa.C2paResource;

function verdict(overrides: Partial<Verdict> = {}): Verdict {
	return {
		state: "trusted",
		trust_list: "official",
		is_upload_check: true,
		is_file_modified: false,
		checked_at: "2026-12-22T10:00:00+00:00",
		signer: "Example Camera Co.",
		issuer: "Example CA",
		signed_at: "2026-11-03T14:12:00+00:00",
		generator: "Example X1 2.0",
		source_type: "digitalCapture",
		is_ai_generated: false,
		actions: ["c2pa.created", "com.example.sharpened"],
		ingredients_count: 2,
		failure_codes: [],
		...overrides,
	};
}

function mountPanel(props: { verdict?: Verdict | null; loading?: boolean; failed?: boolean }) {
	return mount(C2paPanel, {
		props: { verdict: null, loading: false, failed: false, ...props },
		global: {
			mocks: { $t: (key: string) => key },
			stubs: {
				UIcon: { props: ["name"], template: '<i :data-icon="name" />' },
				LycheeLoadingIcon: { template: '<span data-part="loading" />' },
			},
		},
	});
}

describe("C2paPanel", () => {
	it("shows the state, its sentence and the fields of the manifest", () => {
		const wrapper = mountPanel({ verdict: verdict() });

		expect(wrapper.get("[data-part=state]").text()).toContain("gallery.c2pa.states.trusted");
		expect(wrapper.get("[data-part=state]").attributes("data-tone")).toBe("trusted");
		expect(wrapper.text()).toContain("gallery.c2pa.sentences.trusted");
		expect(wrapper.get("[data-field=signer]").text()).toContain("Example Camera Co.");
		expect(wrapper.get("[data-field=issuer]").text()).toContain("Example CA");
		expect(wrapper.get("[data-field=generator]").text()).toContain("Example X1 2.0");
		expect(wrapper.get("[data-field=source]").text()).toContain("gallery.c2pa.sources.digitalCapture");
		expect(wrapper.get("[data-field=ingredients]").text()).toContain("2");
		expect(wrapper.get("[data-field=signed_at]").text()).not.toBe("");
		expect(wrapper.find("[data-part=notice]").exists()).toBe(false);
	});

	it("names the actions it knows and leaves the others as their label", () => {
		const wrapper = mountPanel({ verdict: verdict() });

		const actions = wrapper.get("[data-field=actions]").text();
		expect(actions).toContain("gallery.c2pa.actions.created");
		expect(actions).toContain("com.example.sharpened");
	});

	it("leaves out the fields the manifest lacks", () => {
		const wrapper = mountPanel({
			verdict: verdict({ signer: null, issuer: null, signed_at: null, generator: null, source_type: null, actions: [], ingredients_count: 0 }),
		});

		for (const field of ["signer", "issuer", "signed_at", "generator", "source", "actions"]) {
			expect(wrapper.find(`[data-field=${field}]`).exists()).toBe(false);
		}
		// Zero ingredients is information: the file was not made from others.
		expect(wrapper.get("[data-field=ingredients]").text()).toContain("0");
	});

	it("spells out generative AI", () => {
		const wrapper = mountPanel({ verdict: verdict({ source_type: "trainedAlgorithmicMedia", is_ai_generated: true }) });

		expect(wrapper.get("[data-part=ai]").text()).toContain("gallery.c2pa.ai_generated");
	});

	it("does not flag a camera capture as AI", () => {
		expect(mountPanel({ verdict: verdict() }).find("[data-part=ai]").exists()).toBe(false);
	});

	it("shows an unknown source type as it is written", () => {
		const wrapper = mountPanel({ verdict: verdict({ source_type: "somethingNew" }) });

		expect(wrapper.get("[data-field=source]").text()).toContain("somethingNew");
	});

	it("lists the problems of invalid credentials", () => {
		const wrapper = mountPanel({ verdict: verdict({ state: "invalid", trust_list: null, failure_codes: ["assertion.dataHash.mismatch"] }) });

		expect(wrapper.get("[data-part=state]").attributes("data-tone")).toBe("invalid");
		expect(wrapper.text()).toContain("gallery.c2pa.sentences.invalid");
		expect(wrapper.get("[data-field=problems]").text()).toContain("assertion.dataHash.mismatch");
	});

	it("does not list an unknown signer as a problem of valid credentials", () => {
		// The state already says it.
		const wrapper = mountPanel({ verdict: verdict({ state: "valid", trust_list: null, failure_codes: ["signingCredential.untrusted"] }) });

		expect(wrapper.find("[data-field=problems]").exists()).toBe(false);
	});

	it("tells the legacy list apart", () => {
		const wrapper = mountPanel({ verdict: verdict({ trust_list: "legacy" }) });

		expect(wrapper.get("[data-part=state]").text()).toContain("gallery.c2pa.states.trusted_legacy");
		expect(wrapper.get("[data-part=state]").attributes("data-tone")).toBe("legacy");
	});

	it("warns when Lychee rewrote the file and when the stored file was checked", () => {
		const wrapper = mountPanel({ verdict: verdict({ state: "invalid", trust_list: null, is_upload_check: false, is_file_modified: true }) });

		const notices = wrapper.findAll("[data-part=notice]").map((notice) => notice.text());
		expect(notices).toEqual(["gallery.c2pa.notices.stored_check", "gallery.c2pa.notices.stored_invalid"]);
	});

	it("warns that the download no longer verifies", () => {
		const wrapper = mountPanel({ verdict: verdict({ is_file_modified: true }) });

		expect(wrapper.findAll("[data-part=notice]").map((notice) => notice.text())).toEqual(["gallery.c2pa.notices.modified"]);
	});

	it("shows text of the manifest as text, never as markup", () => {
		// NFR-138-07: the manifest is written by whoever made the file.
		const wrapper = mountPanel({ verdict: verdict({ signer: '<img src=x onerror="alert(1)">', generator: "<b>bold</b>" }) });

		expect(wrapper.find("img").exists()).toBe(false);
		expect(wrapper.find("b").exists()).toBe(false);
		expect(wrapper.get("[data-field=signer]").text()).toContain("<img src=x");
	});

	it("shows a loading line, then an error line, never a toast", () => {
		expect(mountPanel({ loading: true }).find("[data-part=loading]").exists()).toBe(true);

		const failed = mountPanel({ failed: true });
		expect(failed.get("[data-part=error]").text()).toContain("gallery.c2pa.error");
		expect(failed.find("[data-part=state]").exists()).toBe(false);
	});

	it("shows nothing while there is nothing to show", () => {
		const wrapper = mountPanel({});

		expect(wrapper.find("[data-part=state]").exists()).toBe(false);
		expect(wrapper.find("[data-part=error]").exists()).toBe(false);
	});
});
