/**
 * Leaflet + MapLibre GL with OpenStreetMap raster tiles (HealthBridge public site).
 * Loaded on demand so home/about pages stay light.
 */

const MBARARA = [-0.605, 30.654];
const DEFAULT_ZOOM = 13;

const OSM_ATTR =
  '&copy; <a href="https://www.openstreetmap.org/copyright" rel="noreferrer">OpenStreetMap</a>';

let dispose = null;

function loadCss(href) {
  if (document.querySelector(`link[data-hb-map-css="${href}"]`)) return;
  const l = document.createElement("link");
  l.rel = "stylesheet";
  l.href = href;
  l.setAttribute("data-hb-map-css", href);
  document.head.appendChild(l);
}

export async function mountPublicMaps() {
  dispose?.();
  dispose = null;

  const leafEl = document.getElementById("hb-map-leaflet");
  const mlEl = document.getElementById("hb-map-maplibre");
  if (!leafEl || !mlEl) return;

  loadCss("https://unpkg.com/leaflet@1.9.4/dist/leaflet.css");
  loadCss("https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css");

  const leafletMod = await import("https://esm.sh/leaflet@1.9.4");
  const L = leafletMod.default ?? leafletMod;
  const mlMod = await import("https://esm.sh/maplibre-gl@4.7.1");
  const maplibregl = mlMod.default ?? mlMod;

  L.Icon.Default.mergeOptions({
    iconRetinaUrl: "https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon-2x.png",
    iconUrl: "https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon.png",
    shadowUrl: "https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png",
  });

  const leafletMap = L.map(leafEl, { scrollWheelZoom: false }).setView(MBARARA, DEFAULT_ZOOM);
  L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 19,
    attribution: OSM_ATTR,
  }).addTo(leafletMap);
  L.marker(MBARARA).addTo(leafletMap).bindPopup("HealthBridge — example campus area (Mbarara).");

  const style = {
    version: 8,
    sources: {
      osm: {
        type: "raster",
        tiles: ["https://tile.openstreetmap.org/{z}/{x}/{y}.png"],
        tileSize: 256,
        attribution: OSM_ATTR,
      },
    },
    layers: [{ id: "osm", type: "raster", source: "osm" }],
  };

  const maplibreMap = new maplibregl.Map({
    container: mlEl,
    style,
    center: [MBARARA[1], MBARARA[0]],
    zoom: DEFAULT_ZOOM - 0.2,
    attributionControl: true,
  });
  maplibreMap.addControl(new maplibregl.NavigationControl({ showCompass: false }), "top-right");
  new maplibregl.Marker({ color: "#8b5cf6" }).setLngLat([MBARARA[1], MBARARA[0]]).addTo(maplibreMap);

  dispose = () => {
    try {
      leafletMap.remove();
    } catch {
      /* ignore */
    }
    try {
      maplibreMap.remove();
    } catch {
      /* ignore */
    }
  };
}

export function teardownPublicMaps() {
  dispose?.();
  dispose = null;
}
