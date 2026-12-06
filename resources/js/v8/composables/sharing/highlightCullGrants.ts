import { useHeldGrants } from "@/composables/useHeldGrants";
import { useLycheeStateStore } from "@/stores/LycheeState";
import { computed, ref, type Ref } from "vue";

export type HighlightCullPayload = { grants_highlight: boolean; grants_cull?: boolean };

/**
 * Feature 129, FR-129-07, UI-129-06: the highlight and cull grants of one
 * sharing row. Edit implies both: while Edit is ticked they show ticked and
 * disabled, the stored values stay as they are. Giving either needs the
 * sharer's edit right, like Edit. Cull is offered and sent on Pro only; an
 * omitted value keeps the stored one (FR-129-15).
 */
export function useHighlightCullGrants(grantsEdit: Ref<boolean>) {
	const lycheeStore = useLycheeStateStore();
	const { lockEdit } = useHeldGrants();

	const grantsHighlight = ref(false);
	const grantsCull = ref(false);
	const isCullOffered = computed(() => lycheeStore.is_pro_enabled);

	const highlightShown = computed({
		get: () => grantsEdit.value || grantsHighlight.value,
		set: (value: boolean) => {
			grantsHighlight.value = value;
		},
	});
	const cullShown = computed({
		get: () => grantsEdit.value || grantsCull.value,
		set: (value: boolean) => {
			grantsCull.value = value;
		},
	});
	const isHighlightLocked = computed(() => grantsEdit.value || lockEdit(grantsHighlight.value));
	const isCullLocked = computed(() => grantsEdit.value || lockEdit(grantsCull.value));

	function load(perm: { grants_highlight: boolean; grants_cull: boolean }) {
		grantsHighlight.value = perm.grants_highlight;
		grantsCull.value = perm.grants_cull;
	}

	function reset() {
		load({ grants_highlight: false, grants_cull: false });
	}

	function payload(): HighlightCullPayload {
		return isCullOffered.value
			? { grants_highlight: grantsHighlight.value, grants_cull: grantsCull.value }
			: { grants_highlight: grantsHighlight.value };
	}

	return { grantsHighlight, grantsCull, highlightShown, cullShown, isHighlightLocked, isCullLocked, isCullOffered, load, reset, payload };
}
