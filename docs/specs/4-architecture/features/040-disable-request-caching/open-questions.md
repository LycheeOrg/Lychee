# Open Questions – Feature 040

Open questions for [Feature 040](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-040-01~~ | 040 – Disable Request Caching | Medium | Analysis Gate never formally signed off: plan.md gate checklist has unchecked boxes yet I1–I4 tasks are marked complete; gate must be ticked before implementation is considered verified | Resolved (closed 2026-11-30: shipped in #4362, gate not run before implementation; recorded in plan.md) | 2026-05-31 | 2026-11-30 |

## Question Details

### ~~Q-040-01~~: Analysis Gate never signed off

**Feature:** 040 – Disable Request Caching  
**Priority:** Medium  
**Status:** Resolved (closed 2026-11-30: shipped in #4362, gate not run before implementation; recorded in plan.md)  
**Opened:** 2026-05-31  
**Updated:** 2026-11-30  

**Context:** The plan's Analysis Gate checklist was left unticked although tasks T-040-01 … T-040-07 were marked complete.

**Resolution:** The gate was never run before implementation. The feature shipped in [PR #4362](https://github.com/LycheeOrg/Lychee/pull/4362) on 2026-05-19, so running the gate now would not be the pre-implementation check it is meant to be. The checklist stays unticked and plan.md states that it was not run; no behaviour change follows.
