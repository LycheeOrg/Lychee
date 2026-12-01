/* oxlint-disable @typescript-eslint/no-explicit-any */
import L from "leaflet";
import { MarkerClusterGroup } from "leaflet.markercluster";

const PhotosLayer: any = L.FeatureGroup.extend({
	options: {
		icon: {
			iconSize: [40, 40],
		},
	},

	initialize: function (photos: any, options: any) {
		L.setOptions(this, options);
		// @ts-expect-error initialize does exists
		L.FeatureGroup.prototype.initialize.call(this, photos);
	},

	addLayers: function (photos: any) {
		if (photos) {
			for (let i = 0, len = photos.length; i < len; i++) {
				this.addLayer(photos[i]);
			}
		}
		return this;
	},

	addLayer: function (photo: any) {
		L.FeatureGroup.prototype.addLayer.call(this, this.createMarker(photo));
	},

	createMarker: function (photo: any) {
		const marker: L.Marker & { photo?: any } = L.marker(photo, {
			icon: L.divIcon(
				L.extend(
					{
						html: '<div style="background-image: url(' + photo.thumbnail + ');"></div>​',
						className: "leaflet-marker-photo",
					},
					photo,
					this.options.icon,
				),
			),
			title: photo.caption || "",
		});
		marker.photo = photo;
		return marker;
	},
});

const photosLayerFunc = function (photos: any, options: any) {
	return new PhotosLayer(photos, options);
};

// Called by leaflet.markercluster as `options.iconCreateFunction(cluster)`,
// so `this` is the group's options object (hence `this.icon`).
function photoClusterIcon(this: { icon: L.BaseIconOptions }, cluster: any): L.DivIcon {
	return new L.DivIcon(
		L.extend(
			{
				className: "leaflet-marker-photo",
				html:
					'<div style="background-image: url(' +
					cluster.getAllChildMarkers()[0].photo.thumbnail +
					');"></div>​<b>' +
					cluster.getChildCount() +
					"</b>",
			},
			this.icon,
		),
	);
}

class PhotoClusterGroup extends MarkerClusterGroup {
	private photos: any;

	constructor(options?: any) {
		super({
			maxClusterRadius: 100,
			showCoverageOnHover: false,
			// Clustering animations stay off, as they were on
			// leaflet.markercluster@1.5.3, whose animated add/remove path
			// crashed on leaflet@1.9.4 ("Cannot read properties of null
			// (reading '_latLngToNewLayerPoint')"). 2.x supports Leaflet 1.9,
			// so this can be turned on once the animations are checked on
			// both map views.
			animate: false,
			iconCreateFunction: photoClusterIcon,
			icon: {
				iconSize: new L.Point(40, 40),
			},
			...options,
		});
		this.photos = photosLayerFunc(null, this.options);
	}

	add(photos: any): this {
		this.addLayer(this.photos.addLayers(photos));
		return this;
	}

	clear(): void {
		this.photos.clearLayers();
		this.clearLayers();
	}

	// Real `L.Marker` instances `createMarker()` built for the photos
	// passed to `add()` - `add()`/`addLayers()` only return `this`, so a
	// caller that needs to mutate a specific marker afterwards (e.g.
	// swapping in a lazily-resolved thumbnail once it loads) has no
	// other way to get a handle back to it.
	getPhotoMarkers(): L.Marker[] {
		return this.photos.getLayers();
	}
}

// Callers type the returned layer loosely (`ref<unknown>`), so keep it `any`.
const clusterFunc = function (options?: any): any {
	return new PhotoClusterGroup(options);
};

export { photosLayerFunc, clusterFunc };
