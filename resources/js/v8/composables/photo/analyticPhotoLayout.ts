import { toRaw } from "vue";
import { justified, masonry, grid, square } from "@/v8/layouts/wasmLayouts";
import { HEADER_ROW_HEIGHT, LIST_ROW_HEIGHT } from "@/v8/composables/album/virtualAlbumRows";
import { filterBucketedTiles, type AlbumBucketBoundary, type TimelineBucketBoundary } from "@/v8/utils/albumBucketBoundaries";

export type PhotoLayoutMode = "justified" | "square" | "masonry" | "grid" | "list";

export type PhotoBox = { top: number; left: number; width: number; height: number };

/**
 * Every one of the four WASM layout primitives shares this exact
 * `(ratios: Float64Array, containerWidth, target, gap) => {containerHeight, boxes}`
 * signature (confirmed directly against `useJustify.ts`/`useSquare.ts`/
 * `useMasonry.ts`/`useGrid.ts`) — no DOM dependency in any of the four,
 * the DOM-reading/writing is entirely each `useX.ts` wrapper's own choice.
 * `list` needs no WASM call at all (Decision Card Q-065-01/Q-065-04).
 */
export function computeBucketLayout(
	mode: PhotoLayoutMode,
	ratios: number[],
	containerWidth: number,
	target: number,
	gap: number,
): { boxes: PhotoBox[]; containerHeight: number } {
	if (ratios.length === 0) {
		return { boxes: [], containerHeight: 0 };
	}

	if (mode === "list") {
		const boxes = ratios.map((_, i) => ({ top: i * (LIST_ROW_HEIGHT + gap), left: 0, width: containerWidth, height: LIST_ROW_HEIGHT }));
		return { boxes, containerHeight: ratios.length * (LIST_ROW_HEIGHT + gap) - gap };
	}

	const fn = { justified, square, masonry, grid }[mode];
	const result = fn(Float64Array.from(ratios), containerWidth, target, gap);
	return { boxes: result.boxes, containerHeight: result.containerHeight };
}

export type PhotoHeaderTop = { top: number; label: string; bucketId: string };

export type PhotoLayoutResult = {
	/** Index-aligned with the flat tile/ratios array, mounted or not. */
	boxes: PhotoBox[];
	totalHeight: number;
	headerTops: PhotoHeaderTop[];
};

/**
 * Computes every tile's exact box up front, for a whole album, by calling
 * `computeBucketLayout()` once per bucket run and concatenating the results
 * top-to-bottom (FR-065-07/08) — a header pseudo-box (`HEADER_ROW_HEIGHT`
 * tall) precedes each bucket's own boxes when `showHeaders` is true. Never
 * reads or writes a live DOM node.
 */
export function computePhotoLayout(
	mode: PhotoLayoutMode,
	ratios: number[],
	buckets: AlbumBucketBoundary[],
	showHeaders: boolean,
	containerWidth: number,
	target: number,
	gap: number,
): PhotoLayoutResult {
	const boxes: PhotoBox[] = new Array(ratios.length);
	const headerTops: PhotoHeaderTop[] = [];
	let runningTop = 0;

	for (const bucket of buckets) {
		if (showHeaders) {
			headerTops.push({ top: runningTop, label: bucket.label, bucketId: bucket.bucketId });
			runningTop += HEADER_ROW_HEIGHT + gap;
		}

		const bucketRatios = ratios.slice(bucket.startIndex, bucket.startIndex + bucket.count);
		const { boxes: bucketBoxes, containerHeight } = computeBucketLayout(mode, bucketRatios, containerWidth, target, gap);
		for (let i = 0; i < bucketBoxes.length; i++) {
			const b = bucketBoxes[i];
			boxes[bucket.startIndex + i] = { top: b.top + runningTop, left: b.left, width: b.width, height: b.height };
		}
		runningTop += containerHeight + gap;
	}

	const totalHeight = buckets.length > 0 ? Math.max(0, runningTop - gap) : 0;
	return { boxes, totalHeight, headerTops };
}

export type PhotoChunk = {
	key: string;
	/** Absolute top, in the same coordinate space as `PhotoLayoutResult.boxes`. */
	top: number;
	/** Virtualizer row size — exactly the stride to the next chunk's top (or down to `reach` for the last one). A pure virtualization bookkeeping value, not a layout concept. */
	size: number;
	/**
	 * Lowest absolute bottom of any tile in this chunk or an earlier one. A
	 * masonry tile is taller than its chunk's stride and hangs into the chunks
	 * after it, so a chunk scrolled above the viewport can still show a tile in
	 * it (`overhangRange()`). In row layouts nothing hangs over: this is just
	 * the chunk's own bottom.
	 */
	reach: number;
	tileStart: number;
	tileCount: number;
	header: { label: string; bucketId: string } | null;
};

/**
 * Splits a bucket's tiles into consecutive runs that share the same `top` —
 * one real visual row for row-uniform layouts (justified/square/grid/list),
 * one column-fill "step" for masonry's column-packed geometry — read
 * directly off the already-computed boxes. A justified/masonry row's tile
 * count depends on each tile's own aspect ratio, so it varies row to row; a
 * fixed-size window (e.g. "row 1's count, applied to every row") would cut
 * a differently-sized row's tail into the next chunk, which isn't
 * necessarily mounted yet — visually truncating that row (missing tiles,
 * unfilled row width) until the user scrolls further. Grouping by the
 * boxes' own `top` transitions can't split a row, by construction.
 */
export function splitIntoRows(boxes: (PhotoBox | undefined)[], startIndex: number, count: number): { start: number; count: number }[] {
	if (count === 0) {
		return [];
	}
	const rows: { start: number; count: number }[] = [];
	let rowStart = startIndex;
	let rowTop = boxes[startIndex]?.top ?? 0;
	for (let i = startIndex + 1; i < startIndex + count; i++) {
		const top = boxes[i]?.top ?? 0;
		if (Math.abs(top - rowTop) > 0.5) {
			rows.push({ start: rowStart, count: i - rowStart });
			rowStart = i;
			rowTop = top;
		}
	}
	rows.push({ start: rowStart, count: startIndex + count - rowStart });
	return rows;
}

/**
 * Groups the already-known, already-positioned box list into one virtualizer
 * chunk per real visual row (FR-065-08, `splitIntoRows()`) — a pure
 * virtualization bookkeeping unit, unrelated to any layout concept, which is
 * what lets a row-indexed virtualizer (`useWindowVirtualizer`) drive
 * `masonry`/`grid`'s genuinely non-row-uniform geometry (Decision Card
 * Q-065-04). Never splits a bucket's header away from at least its first
 * tile.
 */
export function buildPhotoChunks(
	boxes: PhotoBox[],
	buckets: AlbumBucketBoundary[],
	showHeaders: boolean,
	headerTops: PhotoHeaderTop[],
): PhotoChunk[] {
	const chunks: PhotoChunk[] = [];

	buckets.forEach((bucket, bucketIdx) => {
		const headerInfo = showHeaders ? headerTops[bucketIdx] : undefined;

		if (bucket.count === 0) {
			if (headerInfo !== undefined) {
				chunks.push({
					key: `chunk-${bucket.bucketId}-header-only`,
					top: headerInfo.top,
					size: HEADER_ROW_HEIGHT,
					reach: 0,
					tileStart: bucket.startIndex,
					tileCount: 0,
					header: { label: headerInfo.label, bucketId: headerInfo.bucketId },
				});
			}
			return;
		}

		const rows = splitIntoRows(boxes, bucket.startIndex, bucket.count);
		rows.forEach((row, rowIdx) => {
			const isFirstRowOfBucket = rowIdx === 0;
			const firstBox = boxes[row.start];
			const chunkTop = isFirstRowOfBucket && headerInfo !== undefined ? headerInfo.top : (firstBox?.top ?? 0);

			chunks.push({
				key: `chunk-${bucket.bucketId}-${row.start}`,
				top: chunkTop,
				size: rowBottom(boxes, row.start, row.count, chunkTop) - chunkTop,
				reach: 0,
				tileStart: row.start,
				tileCount: row.count,
				header: isFirstRowOfBucket && headerInfo !== undefined ? { label: headerInfo.label, bucketId: headerInfo.bucketId } : null,
			});
		});
	});

	return foldStrides(chunks);
}

/** Lowest bottom among `count` boxes from `start` — not just the last one's: a masonry chunk's first row holds one tile per column, each its own height. */
function rowBottom(boxes: (PhotoBox | undefined)[], start: number, count: number, fallback: number): number {
	let bottom = fallback;
	for (let i = start; i < start + count; i++) {
		const box = boxes[i];
		if (box !== undefined) {
			bottom = Math.max(bottom, box.top + box.height);
		}
	}
	return bottom;
}

/**
 * Takes chunks whose `size` is their own content height and turns each
 * `size` into the stride to the next chunk's top (folding the inter-bucket
 * gap in), recording in `reach` how far down the tiles really go.
 *
 * The virtualizer places a chunk at the sum of the sizes before it, never at
 * its `top`, so the size must be the stride exactly: any more pushes every
 * later chunk down. A row is shorter than its stride by the gap, so row
 * layouts never notice; a masonry chunk is one column step, much shorter
 * than its tiles, and sizing it by content drew a masonry album several
 * times its real height. Tiles that hang past their chunk are kept mounted
 * by `overhangRange()` instead.
 */
function foldStrides<T extends PhotoChunk>(chunks: T[]): T[] {
	let reach = 0;
	for (let i = 0; i < chunks.length; i++) {
		const chunk = chunks[i];
		reach = Math.max(reach, chunk.top + chunk.size);
		chunk.reach = reach;
		const next = chunks[i + 1];
		chunk.size = next !== undefined ? next.top - chunk.top : reach - chunk.top;
	}
	return chunks;
}

/**
 * Virtualizer `rangeExtractor` step: widens the virtualizer's own range
 * (`indexes`, overscan included) upwards to every chunk whose tiles still
 * reach the chunk at the viewport top (`startIndex`). Without it a tall
 * masonry tile unmounts once its chunk scrolls past the overscan while its
 * lower part is still on screen. Row layouts get `indexes` back unchanged.
 */
export function overhangRange(indexes: number[], startIndex: number, chunks: readonly PhotoChunk[]): number[] {
	const first = indexes[0];
	const viewTop = chunks[startIndex]?.top;
	if (first === undefined || viewTop === undefined) {
		return indexes;
	}
	// `reach` never decreases, so the chunks reaching below `viewTop` are a suffix of [0, first).
	let lo = 0;
	let hi = first;
	while (lo < hi) {
		const mid = (lo + hi) >> 1;
		if (chunks[mid].reach > viewTop) {
			hi = mid;
		} else {
			lo = mid + 1;
		}
	}
	if (lo === first) {
		return indexes;
	}
	return [...Array.from({ length: first - lo }, (_, i) => lo + i), ...indexes];
}

/** `index` is the tile's position in the photo array the layout was computed from. */
export type PositionedPhoto = { index: number; box: PhotoBox };

/**
 * Shared by `PhotoGridVirtual.vue` (rendering) and `dragAndSelect.ts`'s
 * `getPhotoBoxesV3()` (hit-testing) so the rating-filter-aware boundary
 * recompute (FR-065-19 — discovered necessity, no Feature 063 precedent)
 * exists in exactly one place. Reuses the already-generic
 * `filterBucketedTiles()` over `{id, index, ratio}` pairs so the photo array
 * and its parallel ratio array are filtered/re-chunked in lockstep, never
 * separately (which could desync). Reads both arrays raw: no reactive proxy
 * or dependency per photo, callers read the photo of each `index` from their
 * store (FR-103-05).
 */
export function computeVisiblePhotoLayout(
	mode: PhotoLayoutMode,
	photos: App.Http.Resources.Models.PhotoResource[],
	ratios: number[],
	boundaries: AlbumBucketBoundary[] | null,
	bucketable: boolean,
	ratingFilterActive: boolean,
	filteredPhotoIds: Set<string> | null,
	containerWidth: number,
	target: number,
	gap: number,
): { positioned: PositionedPhoto[]; totalHeight: number; headerTops: PhotoHeaderTop[]; boundaries: AlbumBucketBoundary[] } {
	const rawPhotos = toRaw(photos);
	const rawRatios = toRaw(ratios);
	const effectiveBoundaries: AlbumBucketBoundary[] = bucketable
		? (boundaries ?? [])
		: [{ bucketId: "all", label: "", startIndex: 0, count: rawPhotos.length }];
	const pairs = rawPhotos.map((photo, index) => ({ id: photo.id, index, ratio: rawRatios[index] ?? 1 }));

	// Headers still render when a rating filter is active (FR-065-19) — only
	// the per-bucket *counts* change, re-scanned from the filtered array's
	// own sequence via `filterBucketedTiles()` rather than reusing the
	// original (pre-filter) counts; a bucket filtered down to zero photos is
	// dropped entirely (that function's own existing behavior, matching
	// S-065-15).
	const showHeaders = bucketable;
	const { tiles: visiblePairs, boundaries: visibleBoundaries } =
		ratingFilterActive && filteredPhotoIds !== null
			? filterBucketedTiles(pairs, effectiveBoundaries, (pair) => filteredPhotoIds.has(pair.id))
			: { tiles: pairs, boundaries: effectiveBoundaries };

	const layout = computePhotoLayout(
		mode,
		visiblePairs.map((p) => p.ratio),
		visibleBoundaries,
		showHeaders,
		containerWidth,
		target,
		gap,
	);

	const positioned: PositionedPhoto[] = visiblePairs.map((p, i) => ({ index: p.index, box: layout.boxes[i] }));
	return { positioned, totalHeight: layout.totalHeight, headerTops: layout.headerTops, boundaries: visibleBoundaries };
}

// ---------------------------------------------------------------------------
// Timeline (Feature 066) — incremental, bucket-windowed layout.
//
// `computePhotoLayout()`/`computeVisiblePhotoLayout()` above both assume the
// WHOLE scope's `ratios` are already loaded (one dense, index-aligned array).
// Timeline's `tiles`/`ratios` (`TimelineState.ts`) are append-only into a
// flat array PRE-SIZED from the `buckets` tier's own known per-bucket counts
// (FR-066-11) — a bucket whose window hasn't resolved yet leaves a hole
// (`undefined`) at its reserved slots, not a shorter array. The functions
// below are the mid-load-safe counterparts: a not-yet-loaded bucket gets a
// placeholder height from the SAME WASM primitive fed uniform `1.0`-ratio
// input (NFR-066-05, layout-mode-correct — justified/masonry/square/grid all
// pack `1.0`-ratio input consistently, so this is never an arbitrary guess),
// and only the one bucket whose ratio source actually changed
// (placeholder→real) is ever recomputed (T-066-24) — every other bucket's
// cache entry is reused untouched.
// ---------------------------------------------------------------------------

/** One cached per-bucket layout result, keyed by a signature over everything that could invalidate it (mode/width/target/gap/loaded-state/count) — a signature mismatch is what triggers recomputation for exactly that one bucket (T-066-24). */
export type TimelineLayoutCacheEntry = {
	/** `null` for a not-yet-loaded bucket — nothing to render yet, only `containerHeight` (the placeholder height) matters. */
	boxes: PhotoBox[] | null;
	containerHeight: number;
	signature: string;
};

export type TimelineBucketPixelLayout = {
	bucketId: string;
	label: string;
	startIndex: number;
	count: number;
	loaded: boolean;
	/** Absolute top, same coordinate space as the returned `boxes` — includes this bucket's own header row when `showHeaders` is true. */
	top: number;
	/** This bucket's own stride (header + content), NOT including the inter-bucket gap already folded into `top`'s running total. */
	height: number;
};

/**
 * Timeline's counterpart to `computePhotoLayout()` (DO-066-06,
 * `computeTimelineBucketLayout()`'s sibling in `albumBucketBoundaries.ts`
 * handles the count-only boundary math; this one adds real pixel geometry).
 * A cheap O(#buckets) prefix-sum pass over `boundaries` — each bucket's own
 * `{boxes, containerHeight}` comes from `cache` when its signature still
 * matches (T-066-24), or is computed fresh (real layout for a loaded bucket,
 * uniform-`1.0`-ratio placeholder layout for one that isn't, T-066-25) and
 * written back into `cache` otherwise. Never re-runs the WASM primitive for
 * a bucket whose own inputs haven't changed.
 */
export function computeTimelinePhotoLayout(
	mode: PhotoLayoutMode,
	boundaries: TimelineBucketBoundary[],
	ratios: (number | undefined)[],
	loadedBucketIds: ReadonlySet<string>,
	cache: Map<string, TimelineLayoutCacheEntry>,
	showHeaders: boolean,
	containerWidth: number,
	target: number,
	gap: number,
): { boxes: (PhotoBox | undefined)[]; totalHeight: number; headerTops: PhotoHeaderTop[]; buckets: TimelineBucketPixelLayout[] } {
	const boxes: (PhotoBox | undefined)[] = new Array(ratios.length);
	const headerTops: PhotoHeaderTop[] = [];
	const bucketLayouts: TimelineBucketPixelLayout[] = [];
	const placeholderHeights = new Map<number, number>();
	let runningTop = 0;

	for (const bucket of boundaries) {
		const bucketTop = runningTop;
		const loaded = loadedBucketIds.has(bucket.bucketId);

		if (showHeaders) {
			headerTops.push({ top: runningTop, label: bucket.label, bucketId: bucket.bucketId });
			runningTop += HEADER_ROW_HEIGHT + gap;
		}

		const signature = `${mode}|${containerWidth}|${target}|${gap}|${loaded ? "real" : "placeholder"}|${bucket.count}`;
		let cached = cache.get(bucket.bucketId);
		if (cached === undefined || cached.signature !== signature) {
			if (loaded) {
				const bucketRatios: number[] = [];
				for (let i = bucket.startIndex; i < bucket.startIndex + bucket.count; i++) {
					bucketRatios.push(ratios[i] ?? 1);
				}
				const { boxes: bucketBoxes, containerHeight } = computeBucketLayout(mode, bucketRatios, containerWidth, target, gap);
				cached = { boxes: bucketBoxes, containerHeight, signature };
			} else {
				// A placeholder's height depends only on its tile count here
				// (mode/width/target/gap are fixed for the call): one layout
				// per distinct count, not per bucket (FR-103-10).
				let containerHeight = placeholderHeights.get(bucket.count);
				if (containerHeight === undefined) {
					const placeholderRatios: number[] = new Array(bucket.count).fill(1);
					containerHeight = computeBucketLayout(mode, placeholderRatios, containerWidth, target, gap).containerHeight;
					placeholderHeights.set(bucket.count, containerHeight);
				}
				cached = { boxes: null, containerHeight, signature };
			}
			cache.set(bucket.bucketId, cached);
		}

		if (cached.boxes !== null) {
			for (let i = 0; i < cached.boxes.length; i++) {
				const b = cached.boxes[i];
				boxes[bucket.startIndex + i] = { top: b.top + runningTop, left: b.left, width: b.width, height: b.height };
			}
		}
		runningTop += cached.containerHeight + gap;

		bucketLayouts.push({
			bucketId: bucket.bucketId,
			label: bucket.label,
			startIndex: bucket.startIndex,
			count: bucket.count,
			loaded,
			top: bucketTop,
			height: runningTop - gap - bucketTop,
		});
	}

	const totalHeight = boundaries.length > 0 ? Math.max(0, runningTop - gap) : 0;
	return { boxes, totalHeight, headerTops, buckets: bucketLayouts };
}

export type TimelineChunk = PhotoChunk & {
	/** `true` for a not-yet-loaded bucket's single placeholder chunk — `tileCount` is always `0` in that case, nothing to mount. */
	placeholder: boolean;
	bucketId: string;
};

/**
 * Timeline's counterpart to `buildPhotoChunks()`. A loaded bucket is chunked
 * identically (one virtualizer row per real visual row, `splitIntoRows()`).
 * A not-yet-loaded bucket collapses to exactly ONE chunk spanning its own
 * placeholder height (header included, when shown) — `tileCount: 0`, so the
 * virtualizer never tries to mount tiles for a slot `tiles`/`ratios` hasn't
 * resolved yet; it reflows into the real per-row chunks the moment
 * `computeTimelinePhotoLayout()` reports that bucket as `loaded`.
 */
export function buildTimelineChunks(boxes: (PhotoBox | undefined)[], buckets: TimelineBucketPixelLayout[], showHeaders: boolean): TimelineChunk[] {
	const chunks: TimelineChunk[] = [];

	buckets.forEach((bucket) => {
		if (!bucket.loaded || bucket.count === 0) {
			chunks.push({
				key: `chunk-${bucket.bucketId}-placeholder`,
				top: bucket.top,
				size: bucket.height,
				reach: 0,
				tileStart: bucket.startIndex,
				tileCount: 0,
				header: showHeaders ? { label: bucket.label, bucketId: bucket.bucketId } : null,
				placeholder: true,
				bucketId: bucket.bucketId,
			});
			return;
		}

		const rows = splitIntoRows(boxes, bucket.startIndex, bucket.count);
		rows.forEach((row, rowIdx) => {
			const isFirstRowOfBucket = rowIdx === 0;
			const firstBox = boxes[row.start];
			const chunkTop = isFirstRowOfBucket && showHeaders ? bucket.top : (firstBox?.top ?? 0);

			chunks.push({
				key: `chunk-${bucket.bucketId}-${row.start}`,
				top: chunkTop,
				size: rowBottom(boxes, row.start, row.count, chunkTop) - chunkTop,
				reach: 0,
				tileStart: row.start,
				tileCount: row.count,
				header: isFirstRowOfBucket && showHeaders ? { label: bucket.label, bucketId: bucket.bucketId } : null,
				placeholder: false,
				bucketId: bucket.bucketId,
			});
		});
	});

	return foldStrides(chunks);
}
