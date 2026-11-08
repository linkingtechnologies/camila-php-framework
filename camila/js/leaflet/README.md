# Leaflet 1.9.4

Local copy of Leaflet (BSD-2-Clause, see LICENSE), so the maps of the plugins do not load the
library from a CDN. Only the library is local: the map TILES (OpenStreetMap, Esri) and the
Nominatim address search still come from the internet.

Source: the npm package `leaflet@1.9.4` (https://registry.npmjs.org/leaflet/-/leaflet-1.9.4.tgz,
sha512 verified against the registry), files `dist/leaflet.js`, `dist/leaflet.css`,
`dist/images/*` and `LICENSE`, unchanged.

SRI (sha256) published by the Leaflet project for this version:
- leaflet.js  sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=
- leaflet.css sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=

To update: replace the files with those of the new version, change the number here and keep
the images next to the CSS (Leaflet finds its marker icons relative to leaflet.css).
