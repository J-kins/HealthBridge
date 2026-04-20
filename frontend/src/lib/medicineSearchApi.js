import { apiClient } from "../services/api/apiClient.js";

export function debounce(fn, ms) {
  let t;
  return (...args) => {
    clearTimeout(t);
    t = setTimeout(() => fn(...args), ms);
  };
}

/**
 * Autosuggest master medicines (public GET /api/medicines?q=).
 */
export async function fetchMedicineSuggestions(query) {
  const q = query.trim();
  if (q.length < 2) {
    return [];
  }
  const res = await apiClient.get(`/medicines?q=${encodeURIComponent(q)}&limit=12`);
  return res?.data?.items ?? [];
}

/**
 * Patient geolocation for /api/search/nearby (optional).
 */
export function getGeoPosition() {
  return new Promise((resolve) => {
    if (typeof navigator === "undefined" || !navigator.geolocation) {
      resolve(null);
      return;
    }
    navigator.geolocation.getCurrentPosition(
      (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
      () => resolve(null),
      { timeout: 10000, maximumAge: 300000, enableHighAccuracy: false },
    );
  });
}

/**
 * Search clinics stocking a medicine (public GET /api/search or /api/search/nearby).
 */
export async function searchClinicsForMedicine({ medicineId, medicineName, lat, lng }) {
  const params = new URLSearchParams();
  params.set("limit", "25");
  if (medicineId) {
    params.set("medicine_id", String(medicineId));
  } else if (medicineName) {
    params.set("medicine", medicineName.trim());
  } else {
    throw new Error("medicineId or medicineName required");
  }

  const hasCoords =
    typeof lat === "number" &&
    typeof lng === "number" &&
    !Number.isNaN(lat) &&
    !Number.isNaN(lng);

  if (hasCoords) {
    params.set("lat", String(lat));
    params.set("lng", String(lng));
    return apiClient.get(`/search/nearby?${params.toString()}`);
  }

  return apiClient.get(`/search?${params.toString()}`);
}

/**
 * Autosuggest active clinics by name / district / address (GET /api/search/clinics?q=).
 */
export async function fetchClinicSuggestions(query) {
  const q = query.trim();
  if (q.length < 2) {
    return [];
  }
  const res = await apiClient.get(`/search/clinics?q=${encodeURIComponent(q)}&limit=10`);
  return res?.data?.clinics ?? [];
}

/**
 * Patient clinic search by name and/or device location (GET /api/search/clinics).
 */
export async function searchClinicsByNameLocation({ q, lat, lng }) {
  const params = new URLSearchParams();
  params.set("limit", "25");
  const trimmed = (q || "").trim();
  if (trimmed) {
    params.set("q", trimmed);
  }
  if (typeof lat === "number" && typeof lng === "number" && !Number.isNaN(lat) && !Number.isNaN(lng)) {
    params.set("lat", String(lat));
    params.set("lng", String(lng));
  }
  return apiClient.get(`/search/clinics?${params.toString()}`);
}
