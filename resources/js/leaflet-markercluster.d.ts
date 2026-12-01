/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

// Types for `import { MarkerClusterGroup } from "leaflet.markercluster"`,
// wired in through `paths` in tsconfig.json (type-checking only, Vite does
// not read it).
//
// leaflet.markercluster@2 ships its own declarations, but they are written
// against Leaflet 2.0 and do not resolve against @types/leaflet 1.9 (e.g.
// `options` disappears from MarkerClusterGroup). Its README says to keep using
// @types/leaflet.markercluster on Leaflet 1.9: that package only augments the
// `L` namespace, so this re-exports its classes under the module's own names.
import * as L from "leaflet";

export declare const MarkerClusterGroup: typeof L.MarkerClusterGroup;
export type MarkerClusterGroup = L.MarkerClusterGroup;

export declare const MarkerCluster: typeof L.MarkerCluster;
export type MarkerCluster = L.MarkerCluster;
