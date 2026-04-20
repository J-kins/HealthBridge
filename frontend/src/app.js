import { apiClient } from "./services/api/apiClient.js";
import { renderAuthView, bindAuthView } from "./views/pages/loginView.js";
import { renderDashboardView, bindDashboardView } from "./views/pages/dashboardView.js";
import { normalizeDashboardData } from "./models/dashboardModel.js";

function authTemplate(mode = "login") {
  const isLogin = mode === "login";
  return `
    <main class="auth-shell">
      <section class="auth-form-panel">
        <h1 class="auth-title">${isLogin ? "Patient Login" : "Patient Signup"}</h1>
        <p class="auth-subtitle">${isLogin ? "Welcome back to HealthBridge" : "Create your HealthBridge account"}</p>
        <form id="auth-form" class="auth-form" novalidate>
          ${isLogin ? "" : `
            <label class="field">
              <span>Full Name</span>
              <input type="text" name="name" placeholder="John Doe" required />
            </label>
          `}
          <label class="field">
            <span>Email</span>
            <input type="email" name="email" placeholder="john@example.com" required />
          </label>
          ${isLogin ? "" : `
            <label class="field">
              <span>Phone</span>
              <input type="tel" name="phone" placeholder="+256712345678" required />
            </label>
          `}
          <label class="field">
            <span>Password</span>
            <input type="password" name="password" placeholder="${isLogin ? "Enter password" : "Minimum 8 chars"}" required />
          </label>
          ${isLogin ? "" : `
            <label class="field">
              <span>Confirm Password</span>
              <input type="password" name="confirmPassword" placeholder="Repeat password" required />
            </label>
          `}
          <p id="form-message" class="form-message" aria-live="polite"></p>
          <button id="submit-btn" type="submit" class="btn-primary">${isLogin ? "Login" : "Create Account"}</button>
          <button id="toggle-mode-btn" type="button" class="btn-link">${isLogin ? "Don't have an account? Sign up" : "Already have an account? Login"}</button>
        </form>
      </section>
      <section class="auth-visual-panel">
        <h2>Welcome to HealthBridge</h2>
        <p>Access health services and book appointments faster.</p>
      
      </section>
    </main>
  `;
}

function validateSignup(formData) {
  const errors = [];
  const name = (formData.get("name") || "").toString().trim();
  const email = (formData.get("email") || "").toString().trim();
  const phone = (formData.get("phone") || "").toString().trim();
  const password = (formData.get("password") || "").toString();
  const confirmPassword = (formData.get("confirmPassword") || "").toString();

  if (!/^[a-zA-Z\s]+$/.test(name)) errors.push("Name should contain only letters and spaces.");
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.push("Enter a valid email.");
  if (!/^(\+256\d{9}|07\d{8})$/.test(phone)) errors.push("Use a valid Uganda phone format.");
  if (password.length < 8 || !/\d/.test(password)) errors.push("Password must be at least 8 chars with a number.");
  if (password !== confirmPassword) errors.push("Passwords do not match.");

  return errors;
}

function validateLogin(formData) {
  const errors = [];
  const email = (formData.get("email") || "").toString().trim();
  const password = (formData.get("password") || "").toString();

  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.push("Enter a valid email.");
  if (!password) errors.push("Password is required.");

  return errors;
}

function renderAuth(mode) {
  renderAuthView(mode);
}

async function handleLogin(form, message, submitBtn) {
  const formData = new FormData(form);
  const errors = validateLogin(formData);
  if (errors.length > 0) {
    message.textContent = errors[0];
    message.classList.add("error");
    return;
  }

  const payload = {
    email: formData.get("email"),
    password: formData.get("password"),
  };

  const originalText = submitBtn.textContent;
  submitBtn.textContent = "Logging in...";
  submitBtn.disabled = true;

  try {
    const response = await apiClient.post("/auth/login", payload);
    sessionStorage.setItem("jwt_token", response?.data?.token || "");
    sessionStorage.setItem("user", JSON.stringify(response?.data || {}));
    message.textContent = `Welcome back, ${response?.data?.name || "patient"}! Redirecting...`;
    message.classList.add("success");
    setTimeout(() => {
        window.location.hash = "#/dashboard";
    }, 1200);
  } catch (error) {
    message.textContent = error.message || "Login failed. Try again.";
    message.classList.add("error");
    const passwordField = form.querySelector("input[name='password']");
    if (passwordField) passwordField.value = "";
  } finally {
    submitBtn.textContent = originalText;
    submitBtn.disabled = false;
  }
}

async function handleSignup(form, message, submitBtn) {
  const formData = new FormData(form);
  const errors = validateSignup(formData);
  if (errors.length > 0) {
    message.textContent = errors[0];
    message.classList.add("error");
    return;
  }

  const payload = {
    name: formData.get("name"),
    email: formData.get("email"),
    phone: formData.get("phone"),
    password: formData.get("password"),
  };

  const originalText = submitBtn.textContent;
  submitBtn.textContent = "Creating account...";
  submitBtn.disabled = true;

  try {
    const response = await apiClient.post("/auth/signup", payload);
    const token = response?.data?.token;
    if (token) {
      sessionStorage.setItem("jwt_token", token);
      sessionStorage.setItem("user", JSON.stringify(response?.data || {}));
    }
    message.textContent = `Welcome ${response?.data?.name || "patient"}! Redirecting to dashboard...`;
    message.classList.add("success");
    setTimeout(() => {
      window.location.hash = "#/dashboard";
    }, 1200);
  } catch (error) {
    message.textContent = error.message || "Signup failed. Please try again.";
    message.classList.add("error");
  } finally {
    submitBtn.textContent = originalText;
    submitBtn.disabled = false;
  }
}

function bindAuth(mode) {
  bindAuthView({
    mode,
    onToggle: (nextMode) => {
      window.location.hash = nextMode === "signup" ? "#/signup" : "#/login";
    },
    onSubmit: async (event, { form, message, submitBtn, mode: currentMode }) => {
      event.preventDefault();
      message.textContent = "";
      message.className = "form-message";

      if (currentMode === "login") {
        await handleLogin(form, message, submitBtn);
        return;
      }

      await handleSignup(form, message, submitBtn);
    },
  });
}

function userFromSession() {
  try {
    return JSON.parse(sessionStorage.getItem("user") || "{}");
  } catch {
    return {};
  }
}

function countRecentDays(items = [], days = 7) {
  const cutoff = Date.now() - days * 24 * 60 * 60 * 1000;
  return items.filter((item) => {
    if (!item?.created_at && !item?.attempted_at && !item?.updated_at) return false;
    const date = new Date(item.created_at || item.attempted_at || item.updated_at).getTime();
    return Number.isFinite(date) && date >= cutoff;
  }).length;
}

function dashboardTemplate(data, user) {
  const appointments = data.appointments || [];
  const savedClinics = data.savedClinics || [];
  const nearbyClinics = data.nearbyClinics || [];
  const notifications = data.notifications || [];
  const reviewCount = data.reviews?.length ?? data.reviews?.count ?? 0;
  const recentSearches = data.searches || [];

  const statCards = [
    { label: "Appointments", value: `${appointments.length} upcoming`, target: "appointments" },
    { label: "Saved Clinics", value: `${savedClinics.length}`, target: "saved-clinics" },
    { label: "Reviews", value: `${reviewCount}`, target: "reviews" },
    { label: "Recent Searches", value: `${countRecentDays(recentSearches)}`, target: "nearby-clinics" },
  ];

  return `
    <main class="dashboard-shell">
      <header class="dash-header">
        <div class="brand">HEALTHBRIDGE</div>
        <input id="dash-search" class="dash-search" placeholder="Search clinics or medicines" />
        <div class="dash-actions">
          <button id="profile-toggle" class="btn-chip">Profile ▼</button>
          <button id="logout-btn" class="btn-chip">Logout</button>
        </div>
      </header>

      <section class="dash-welcome">
        <h1>Welcome back, ${user?.name || "Patient"}!</h1>
        <p>${new Date().toDateString()}</p>
      </section>

      <section class="stats-grid">
        ${statCards
          .map(
            (card) => `
              <button class="stat-card" data-target="${card.target}">
                <span>${card.label}</span>
                <strong>${card.value}</strong>
              </button>
            `
          )
          .join("")}
      </section>

      <section id="appointments" class="dash-section">
        <h2>Upcoming Appointments</h2>
        ${
          appointments.length
            ? appointments
                .map(
                  (a) => `
                    <div class="list-item">
                      <div><strong>${a.date || "Today"} ${a.time || ""}</strong><small>${a.clinic || "Clinic"}</small></div>
                      <div><small>${a.doctor || a.service || "General Consultation"}</small></div>
                      <div class="row-actions"><button class="btn-chip">Reschedule</button><button class="btn-chip">Cancel</button></div>
                    </div>
                  `
                )
                .join("")
            : `<p class="empty-state">No upcoming appointments. <a href="#">Find a clinic →</a></p>`
        }
      </section>

      <section id="saved-clinics" class="dash-section">
        <h2>Saved Clinics</h2>
        <div class="card-grid">
          ${
            savedClinics.length
              ? savedClinics
                  .map(
                    (c) => `
                      <article class="mini-card">
                        <h3>${c.name || "Clinic"}</h3>
                        <p>⭐ ${c.rating || "4.7"} · ${c.distance || "2km away"}</p>
                        <div class="row-actions"><button class="btn-chip">Book</button><button class="btn-chip">Remove</button></div>
                      </article>
                    `
                  )
                  .join("")
              : `<p class="empty-state">No saved clinics yet. Heart clinics you like.</p>`
          }
        </div>
      </section>

      <section id="nearby-clinics" class="dash-section">
        <h2>Nearby Clinics</h2>
        ${
          nearbyClinics.length
            ? nearbyClinics
                .map(
                  (c, i) => `
                    <div class="list-item">
                      <div><strong>${i + 1}. ${c.name || "Clinic"}</strong><small>${c.distance || "1.2km"}</small></div>
                      <div><small>${c.status || c.medicine_status || "Services available"}</small></div>
                      <button class="btn-chip">Book</button>
                    </div>
                  `
                )
                .join("")
            : `<p class="empty-state">No recent searches. Try searching for a clinic.</p>`
        }
      </section>

      <section id="reviews" class="dash-section">
        <h2>Reviews</h2>
        <p>${reviewCount ? `You have written ${reviewCount} review(s).` : "You haven't written any reviews yet."}</p>
      </section>

      <section class="dash-section">
        <h2>Notifications</h2>
        ${
          notifications.length
            ? notifications
                .map(
                  (n) => `
                    <div class="list-item">
                      <div><strong>${n.title || "Notification"}</strong><small>${n.message || n.body || ""}</small></div>
                      <small>${n.when || n.created_at || "recent"}</small>
                    </div>
                  `
                )
                .join("")
            : `<p class="empty-state">No new notifications. We'll alert you here.</p>`
        }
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

async function safeGet(endpoint, fallback) {
  try {
    const response = await apiClient.get(endpoint);
    return response?.data ?? fallback;
  } catch {
    return fallback;
  }
}

async function loadDashboardData() {
  return {
    appointments: await safeGet("/appointments?status=upcoming", [
      { date: "Today", time: "2:30 PM", clinic: "Mbarara Health Center", doctor: "Dr. Aisha" },
      { date: "Tomorrow", time: "10:00 AM", clinic: "Ruharo Mission Hospital", doctor: "Dr. James" },
    ]),
    savedClinics: await safeGet("/saved-clinics", [
      { name: "Mbarara Health Center", rating: "4.8", distance: "2km away" },
      { name: "Ruharo Mission Hospital", rating: "4.6", distance: "3km away" },
    ]),
    reviews: await safeGet("/reviews/user", { count: 0 }),
    searches: await safeGet("/search/recent", []),
    nearbyClinics: await safeGet("/clinics/nearby?lat=0.61&lng=34.77", [
      { name: "Mbarara Regional Hospital", distance: "0.5km", status: "Malaria meds in stock" },
      { name: "Holy Innocent Clinic", distance: "1.8km", status: "Antenatal services" },
    ]),
    notifications: await safeGet("/notifications/unread", []),
  };
}

async function renderDashboard() {
  const user = userFromSession();
  const normalizedData = normalizeDashboardData(await loadDashboardData());
  renderDashboardView(normalizedData, user);
  bindDashboard();
}

function logout() {
  sessionStorage.removeItem("jwt_token");
  sessionStorage.removeItem("user");
  sessionStorage.removeItem("api_base_url");
  window.location.hash = "#/login";
}

function bindDashboard() {
  bindDashboardView({ onLogout: logout });
}

function route() {
  const hash = window.location.hash || "#/login";
  const token = sessionStorage.getItem("jwt_token");

  if (hash === "#/dashboard") {
    if (!token) {
      window.location.hash = "#/login";
      return;
    }
    renderDashboard();
    return;
  }

  if (hash === "#/signup") {
    renderAuth("signup");
    bindAuth("signup");
    return;
  }

  if (token) {
    window.location.hash = "#/dashboard";
    return;
  }

  renderAuth("login");
  bindAuth("login");
}

export function bootstrapApp() {
  window.addEventListener("hashchange", route);
  if (!window.location.hash) window.location.hash = "#/login";
  route();
}
