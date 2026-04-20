import {
  debounce,
  fetchClinicSuggestions,
  fetchMedicineSuggestions,
  getGeoPosition,
  searchClinicsByNameLocation,
  searchClinicsForMedicine,
} from "../../lib/medicineSearchApi.js";
import { bookAppointment } from "../../services/api/appointmentsApi.js";

const icon = (name, label) =>
  `<img class="icon" src="./assets/icons/svg/${name}.svg" alt="${label}" loading="lazy" />`;

function escapeHtml(s) {
  if (s == null) return "";
  const d = document.createElement("div");
  d.textContent = String(s);
  return d.innerHTML;
}

export function renderDashboardView(data, user) {
  const appointments = data.appointments || [];
  const savedClinics = data.savedClinics || [];
  const nearbyClinics = data.nearbyClinics || [];
  const notifications = data.notifications || [];
  const reviewCount = data.reviews?.count ?? 0;
  const recentSearches = data.searches || [];

  const statCards = [
    { label: "Appointments", value: `${appointments.length} upcoming`, target: "appointments", iconName: "calendar" },
    { label: "Saved Clinics", value: `${savedClinics.length}`, target: "saved-clinics", iconName: "heart" },
    { label: "Reviews", value: `${reviewCount}`, target: "reviews", iconName: "star" },
    { label: "Recent Searches", value: `${recentSearches.length}`, target: "nearby-clinics", iconName: "search" },
  ];

  const app = document.getElementById("app");
  if (!app) return;

  app.innerHTML = `
    <main class="dashboard-shell">
      <header class="dash-header">
        <div class="brand">HEALTHBRIDGE</div>
        <div class="dash-search-wrap">
          <div class="dash-search-tabs" role="tablist" aria-label="Search type">
            <button type="button" class="dash-tab dash-tab--active" id="dash-tab-medicine" role="tab" aria-selected="true" data-search-mode="medicine">Medicine</button>
            <button type="button" class="dash-tab" id="dash-tab-clinic" role="tab" aria-selected="false" data-search-mode="clinic">Clinic name / location</button>
          </div>
          <div class="dash-search-row">
            <input id="dash-search" class="dash-search" type="search" placeholder="Type a medicine name…" autocomplete="off" aria-autocomplete="list" aria-controls="dash-search-suggestions" aria-expanded="false" />
            <button type="button" id="dash-search-btn" class="btn-chip dash-search-submit">Search</button>
          </div>
          <ul id="dash-search-suggestions" class="dash-search-suggestions hidden" role="listbox" aria-label="Suggestions"></ul>
        </div>
        <div class="dash-actions">
          <button id="profile-toggle" class="btn-chip">${icon("user", "profile")} Profile ▼</button>
          <button id="logout-btn" class="btn-chip">${icon("logout", "logout")} Logout</button>
        </div>
      </header>

      <section class="dash-welcome">
        <h1>Welcome back, ${user?.name || "Patient"}!</h1>
        <p>${icon("calendar", "date")} ${new Date().toDateString()}</p>
      </section>

      <section id="dash-search-results" class="dash-medicine-results hidden" aria-live="polite">
        <h2 id="dash-search-results-heading">${icon("search", "results")} Search results</h2>
        <p id="dash-search-results-msg" class="dash-medicine-results-msg"></p>
        <div id="dash-search-results-list" class="dash-medicine-results-list"></div>
      </section>

      <section class="stats-grid">
        ${statCards.map((card) => `
          <button class="stat-card" data-target="${card.target}">
            <span>${icon(card.iconName, card.label)} ${card.label}</span>
            <strong>${card.value}</strong>
          </button>
        `).join("")}
      </section>

      <section id="appointments" class="dash-section">
        <h2>${icon("calendar", "appointments")} Upcoming Appointments</h2>
        ${appointments.length
          ? appointments.map((a) => `
              <div class="list-item">
                <div><strong>${a.date} ${a.time}</strong><small>${a.clinic}</small></div>
                <div><small>${a.doctor}</small></div>
                <div class="row-actions"><button class="btn-chip">Reschedule</button><button class="btn-chip">Cancel</button></div>
              </div>
            `).join("")
          : `<p class="empty-state">No upcoming appointments. <a href="#">Find a clinic →</a></p>`}
      </section>

      <section id="saved-clinics" class="dash-section">
        <h2>${icon("heart", "saved")} Saved Clinics</h2>
        <div class="card-grid">
          ${savedClinics.length
            ? savedClinics.map((c) => `
                <article class="mini-card">
                  <h3>${c.name}</h3>
                  <p>${icon("star", "rating")} ${c.rating} · ${icon("map-pin", "distance")} ${c.distance}</p>
                  <div class="row-actions"><button type="button" class="btn-chip dash-book-btn" data-clinic-id="${escapeHtml(c.id)}" data-clinic-name="${escapeHtml(c.name)}">Book</button><button class="btn-chip">Remove</button></div>
                </article>
              `).join("")
            : `<p class="empty-state">No saved clinics yet. Heart clinics you like.</p>`}
        </div>
      </section>

      <section id="nearby-clinics" class="dash-section">
        <h2>${icon("map-pin", "nearby")} Nearby Clinics</h2>
        ${nearbyClinics.length
          ? nearbyClinics.map((c, i) => `
              <div class="list-item">
                <div><strong>${i + 1}. ${c.name}</strong><small>${c.distance}</small></div>
                <div><small>${c.status}</small></div>
                <button type="button" class="btn-chip dash-book-btn" data-clinic-id="${escapeHtml(c.id)}" data-clinic-name="${escapeHtml(c.name)}">Book</button>
              </div>
            `).join("")
          : `<p class="empty-state">No recent searches. Try searching for a clinic.</p>`}
      </section>

      <section id="reviews" class="dash-section">
        <h2>${icon("star", "reviews")} Reviews</h2>
        <p>${reviewCount ? `You have written ${reviewCount} review(s).` : "You haven't written any reviews yet."}</p>
      </section>

      <section class="dash-section">
        <h2>${icon("bell", "notifications")} Notifications</h2>
        ${notifications.length
          ? notifications.map((n) => `
              <div class="list-item">
                <div><strong>${n.title}</strong><small>${n.message}</small></div>
                <small>${n.when}</small>
              </div>
            `).join("")
          : `<p class="empty-state">No new notifications. We'll alert you here.</p>`}
      </section>

      <aside id="profile-dropdown" class="profile-dropdown hidden">
        <p><strong>${user?.name || "Patient"}</strong></p>
        <p>${user?.email || "No email"}</p>
        <p>${user?.phone || "No phone"}</p>
        <hr />
        <button class="btn-link" data-profile-action="open">My Profile</button>
        <button class="btn-link">Change Password</button>
        <button class="btn-link">Update Phone Number</button>
        <button class="btn-link">Notification Settings</button>
        <button class="btn-link">My Reviews</button>
        <button class="btn-link danger">Delete Account</button>
        <hr />
        <button class="btn-link" id="dropdown-logout">Logout</button>
      </aside>

      <section id="profile-panel" class="profile-panel hidden">
        <div class="profile-card">
          <div class="profile-head">
            <h2>My Profile</h2>
            <button id="close-profile" class="btn-chip">Close</button>
          </div>
          <p><strong>Full Name:</strong> ${user?.name || "-"}</p>
          <p><strong>Email:</strong> ${user?.email || "-"}</p>
          <p><strong>Phone:</strong> ${user?.phone || "-"}</p>
          <p><strong>Member Since:</strong> ${new Date().toDateString()}</p>
          <label><input type="checkbox" checked /> Email reminders</label>
          <label><input type="checkbox" checked /> SMS reminders</label>
          <label><input type="checkbox" checked /> Location access for nearby clinics</label>
          <label><input type="checkbox" /> Anonymous reviews by default</label>
          <button class="btn-chip danger">Delete My Account</button>
        </div>
      </section>
    </main>
  `;
}

export function bindDashboardView({ onLogout }) {
  const appEl = document.getElementById("app");

  appEl?.addEventListener("click", (e) => {
    const btn = e.target.closest(".dash-book-btn");
    if (!btn || !appEl.contains(btn)) return;
    e.preventDefault();
    const cid = btn.dataset.clinicId;
    const cname = btn.dataset.clinicName || "Clinic";
    if (!cid) return;

    let user = {};
    try {
      user = JSON.parse(sessionStorage.getItem("user") || "{}");
    } catch {
      user = {};
    }
    if (user.role && user.role !== "patient") {
      window.alert("Only patient accounts can book appointments.");
      return;
    }

    const defaultDt = new Date();
    defaultDt.setDate(defaultDt.getDate() + 1);
    defaultDt.setMinutes(0, 0, 0);
    const pad = (n) => String(n).padStart(2, "0");
    const suggestion = `${defaultDt.getFullYear()}-${pad(defaultDt.getMonth() + 1)}-${pad(defaultDt.getDate())}T${pad(defaultDt.getHours())}:${pad(defaultDt.getMinutes())}`;

    const raw = window.prompt(`Book at ${cname}\n\nStart (local), format YYYY-MM-DDTHH:MM`, suggestion);
    if (raw == null || !String(raw).trim()) return;

    (async () => {
      try {
        await bookAppointment({ clinic_id: Number(cid), starts_at: String(raw).trim() });
        window.alert(`Booked at ${cname}. Check Upcoming Appointments below.`);
      } catch (err) {
        window.alert(err?.message || "Booking failed.");
      }
    })();
  });

  document.querySelectorAll(".stat-card").forEach((card) => {
    card.addEventListener("click", () => {
      const target = document.getElementById(card.dataset.target);
      target?.scrollIntoView({ behavior: "smooth", block: "start" });
    });
  });

  const searchInput = document.getElementById("dash-search");
  const searchBtn = document.getElementById("dash-search-btn");
  const suggestBox = document.getElementById("dash-search-suggestions");
  const resultsSection = document.getElementById("dash-search-results");
  const resultsHeading = document.getElementById("dash-search-results-heading");
  const resultsMsg = document.getElementById("dash-search-results-msg");
  const resultsList = document.getElementById("dash-search-results-list");
  const tabMedicine = document.getElementById("dash-tab-medicine");
  const tabClinic = document.getElementById("dash-tab-clinic");

  let searchMode = "medicine";
  let selectedMedicineId = null;

  const placeholders = {
    medicine: "Type a medicine name…",
    clinic: "Clinic name, district, or area…",
  };

  const hideSuggestions = () => {
    suggestBox?.classList.add("hidden");
    searchInput?.setAttribute("aria-expanded", "false");
    if (suggestBox) suggestBox.innerHTML = "";
  };

  const showMedicineSuggestions = (items) => {
    if (!suggestBox || !searchInput) return;
    if (!items.length) {
      hideSuggestions();
      return;
    }
    suggestBox.innerHTML = items
      .map(
        (m, idx) =>
          `<li role="option" data-idx="${idx}"><span class="dash-suggest-name">${escapeHtml(m.name)}</span>${m.description ? `<span class="dash-suggest-desc">${escapeHtml(m.description)}</span>` : ""}</li>`,
      )
      .join("");
    suggestBox.classList.remove("hidden");
    searchInput.setAttribute("aria-expanded", "true");
    suggestBox.querySelectorAll("li[role=option]").forEach((li) => {
      li.addEventListener("mousedown", (e) => e.preventDefault());
      li.addEventListener("click", () => {
        const idx = Number(li.dataset.idx);
        const m = items[idx];
        if (!m) return;
        selectedMedicineId = m.id;
        searchInput.value = m.name;
        hideSuggestions();
      });
    });
  };

  const showClinicSuggestions = (items) => {
    if (!suggestBox || !searchInput) return;
    if (!items.length) {
      hideSuggestions();
      return;
    }
    suggestBox.innerHTML = items
      .map(
        (c, idx) =>
          `<li role="option" data-idx="${idx}"><span class="dash-suggest-name">${escapeHtml(c.name)}</span><span class="dash-suggest-desc">${escapeHtml(c.district || c.address || "Uganda")}</span></li>`,
      )
      .join("");
    suggestBox.classList.remove("hidden");
    searchInput.setAttribute("aria-expanded", "true");
    suggestBox.querySelectorAll("li[role=option]").forEach((li) => {
      li.addEventListener("mousedown", (e) => e.preventDefault());
      li.addEventListener("click", () => {
        const idx = Number(li.dataset.idx);
        const c = items[idx];
        if (!c) return;
        searchInput.value = c.name;
        hideSuggestions();
      });
    });
  };

  const debouncedMedicineSuggest = debounce(async () => {
    const q = searchInput?.value?.trim() ?? "";
    selectedMedicineId = null;
    if (q.length < 2) {
      hideSuggestions();
      return;
    }
    try {
      const items = await fetchMedicineSuggestions(q);
      showMedicineSuggestions(items);
    } catch {
      hideSuggestions();
    }
  }, 280);

  const debouncedClinicSuggest = debounce(async () => {
    const q = searchInput?.value?.trim() ?? "";
    if (q.length < 2) {
      hideSuggestions();
      return;
    }
    try {
      const clinics = await fetchClinicSuggestions(q);
      showClinicSuggestions(clinics);
    } catch {
      hideSuggestions();
    }
  }, 280);

  function setSearchMode(mode) {
    searchMode = mode === "clinic" ? "clinic" : "medicine";
    selectedMedicineId = null;
    hideSuggestions();
    if (searchInput) {
      searchInput.value = "";
      searchInput.placeholder = placeholders[searchMode];
    }
    tabMedicine?.classList.toggle("dash-tab--active", searchMode === "medicine");
    tabClinic?.classList.toggle("dash-tab--active", searchMode === "clinic");
    tabMedicine?.setAttribute("aria-selected", searchMode === "medicine" ? "true" : "false");
    tabClinic?.setAttribute("aria-selected", searchMode === "clinic" ? "true" : "false");
  }

  tabMedicine?.addEventListener("click", () => setSearchMode("medicine"));
  tabClinic?.addEventListener("click", () => setSearchMode("clinic"));

  async function runMedicineSearch() {
    if (!resultsSection || !resultsMsg || !resultsList || !resultsHeading) return;
    resultsHeading.innerHTML = `${icon("search", "results")} Clinics with this medicine`;
    const raw = searchInput?.value?.trim() ?? "";
    if (!raw && !selectedMedicineId) {
      resultsMsg.textContent = "Enter at least 2 characters or pick a medicine from the list.";
      resultsSection.classList.remove("hidden");
      resultsList.innerHTML = "";
      return;
    }

    resultsMsg.textContent = "Searching…";
    resultsSection.classList.remove("hidden");
    resultsList.innerHTML = "";

    try {
      const geo = await getGeoPosition();
      const res = await searchClinicsForMedicine({
        medicineId: selectedMedicineId || null,
        medicineName: selectedMedicineId ? null : raw,
        lat: geo?.lat,
        lng: geo?.lng,
      });
      const clinics = res?.data?.clinics ?? [];
      const medId = res?.data?.medicine_id;
      if (!geo) {
        resultsMsg.textContent =
          "Location unavailable — showing all matching clinics (enable location for distance order).";
      } else {
        resultsMsg.textContent = `Found ${clinics.length} clinic(s)${medId != null ? ` for medicine #${medId}` : ""}.`;
      }
      if (!clinics.length) {
        resultsList.innerHTML = `<p class="empty-state">No active clinics list that medicine as in stock or low stock.</p>`;
        return;
      }
      resultsList.innerHTML = clinics
        .map(
          (c) => `
        <div class="list-item dash-medicine-hit">
          <div>
            <strong>${escapeHtml(c.name)}</strong>
            <small>${escapeHtml(c.district || c.address || "")}${c.distance ? ` · ${escapeHtml(c.distance)}` : ""}</small>
          </div>
          <div>
            <small>${escapeHtml(c.medicine_name)} · ${escapeHtml(c.stock_status)}${c.medicine_quantity != null ? ` · qty ${c.medicine_quantity}` : ""}</small>
          </div>
          <div class="row-actions">
            <button type="button" class="btn-chip dash-book-btn" data-clinic-id="${c.id}" data-clinic-name="${escapeHtml(c.name)}">Book</button>
            <span class="btn-chip">${escapeHtml(String(c.rating ?? "—"))} ★</span>
          </div>
        </div>`,
        )
        .join("");
    } catch (err) {
      resultsMsg.textContent = err?.message || "Search failed.";
      resultsList.innerHTML = "";
    }

    hideSuggestions();
    resultsSection.scrollIntoView({ behavior: "smooth", block: "nearest" });
  }

  async function runClinicSearch() {
    if (!resultsSection || !resultsMsg || !resultsList || !resultsHeading) return;
    resultsHeading.innerHTML = `${icon("map-pin", "nearby")} Clinics by name or near you`;
    const raw = searchInput?.value?.trim() ?? "";
    resultsMsg.textContent = "Searching…";
    resultsSection.classList.remove("hidden");
    resultsList.innerHTML = "";

    try {
      const geo = await getGeoPosition();
      if (!raw && !geo) {
        resultsMsg.textContent =
          "Enter at least 2 letters to search by name, or allow location to list nearby clinics.";
        resultsList.innerHTML = "";
        return;
      }
      if (raw && raw.length < 2 && !geo) {
        resultsMsg.textContent = "Use at least 2 characters for name search, or allow location.";
        resultsList.innerHTML = "";
        return;
      }

      const res = await searchClinicsByNameLocation({
        q: raw,
        lat: geo?.lat,
        lng: geo?.lng,
      });
      const clinics = res?.data?.clinics ?? [];
      if (!geo) {
        resultsMsg.textContent = `Found ${clinics.length} clinic(s) (name match). Enable location to sort by distance.`;
      } else {
        resultsMsg.textContent = `Found ${clinics.length} clinic(s)${raw ? " matching your search" : " near you"}.`;
      }
      if (!clinics.length) {
        resultsList.innerHTML = `<p class="empty-state">No active clinics matched. Try another name or widen your area.</p>`;
        return;
      }
      resultsList.innerHTML = clinics
        .map(
          (c) => `
        <div class="list-item dash-medicine-hit">
          <div>
            <strong>${escapeHtml(c.name)}</strong>
            <small>${escapeHtml([c.district, c.address].filter(Boolean).join(" · "))}${c.distance ? ` · ${escapeHtml(c.distance)}` : ""}</small>
          </div>
          <div>
            <small>Rating ${escapeHtml(String(c.rating ?? "—"))} ★</small>
          </div>
          <div class="row-actions">
            <button type="button" class="btn-chip dash-book-btn" data-clinic-id="${c.id}" data-clinic-name="${escapeHtml(c.name)}">Book</button>
          </div>
        </div>`,
        )
        .join("");
    } catch (err) {
      resultsMsg.textContent = err?.message || "Search failed.";
      resultsList.innerHTML = "";
    }

    hideSuggestions();
    resultsSection.scrollIntoView({ behavior: "smooth", block: "nearest" });
  }

  function runActiveSearch() {
    if (searchMode === "clinic") {
      runClinicSearch();
    } else {
      runMedicineSearch();
    }
  }

  searchInput?.addEventListener("input", () => {
    if (searchMode === "clinic") {
      debouncedClinicSuggest();
    } else {
      debouncedMedicineSuggest();
    }
  });

  searchInput?.addEventListener("keydown", (e) => {
    if (e.key === "Escape") hideSuggestions();
    if (e.key === "Enter") {
      e.preventDefault();
      runActiveSearch();
    }
  });

  document.addEventListener("click", (e) => {
    if (!searchInput?.contains(e.target) && !suggestBox?.contains(e.target)) {
      hideSuggestions();
    }
  });

  searchBtn?.addEventListener("click", () => runActiveSearch());

  const profileToggle = document.getElementById("profile-toggle");
  const dropdown = document.getElementById("profile-dropdown");
  const profilePanel = document.getElementById("profile-panel");
  const closeProfile = document.getElementById("close-profile");
  const logoutBtn = document.getElementById("logout-btn");
  const dropdownLogout = document.getElementById("dropdown-logout");

  profileToggle?.addEventListener("click", () => dropdown?.classList.toggle("hidden"));
  dropdown?.querySelector('[data-profile-action="open"]')?.addEventListener("click", () => {
    profilePanel?.classList.remove("hidden");
    dropdown?.classList.add("hidden");
  });
  closeProfile?.addEventListener("click", () => profilePanel?.classList.add("hidden"));
  logoutBtn?.addEventListener("click", onLogout);
  dropdownLogout?.addEventListener("click", onLogout);
}
