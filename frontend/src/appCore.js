import { apiClient } from "./services/api/apiClient.js";
import { renderPublicPage } from "./views/pages/publicSiteView.js";
import { renderAuthView, bindAuthView } from "./views/pages/loginView.js";
import { renderDashboardView, bindDashboardView } from "./views/pages/dashboardView.js";
import {
  renderClinicSetupView,
  bindClinicSetupView,
  renderVerifyEmailView,
  bindVerifyEmailView,
  renderClinicPendingView,
  renderVerifyEmailPendingView,
} from "./views/pages/clinicOnboardingView.js";
import { normalizeDashboardData } from "./models/dashboardModel.js";

function validateSignup(formData) {
  const errors = [];
  const name = (formData.get("name") || "").toString().trim();
  const email = (formData.get("email") || "").toString().trim();
  const phone = (formData.get("phone") || "").toString().trim();
  const password = (formData.get("password") || "").toString();
  const confirmPassword = (formData.get("password_confirmation") || "").toString();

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

function userFromSession() {
  try {
    return JSON.parse(sessionStorage.getItem("user") || "{}");
  } catch {
    return {};
  }
}

async function getDataOrEmpty(endpoint) {
  try {
    const response = await apiClient.get(endpoint);
    return response?.data;
  } catch {
    return null;
  }
}

async function loadDashboardData() {
  const empty = {
    appointments: [],
    savedClinics: [],
    reviews: { count: 0, items: [] },
    searches: [],
    nearbyClinics: [],
    notifications: [],
  };

  const appointments = await getDataOrEmpty("/appointments?status=upcoming");
  const savedClinics = await getDataOrEmpty("/saved-clinics");
  const reviews = await getDataOrEmpty("/reviews/user");
  const searches = await getDataOrEmpty("/search/recent");
  const nearbyClinics = await getDataOrEmpty("/clinics/nearby?lat=0.61&lng=34.77");
  const notifications = await getDataOrEmpty("/notifications/unread");

  return normalizeDashboardData({
    appointments: Array.isArray(appointments) ? appointments : empty.appointments,
    savedClinics: Array.isArray(savedClinics) ? savedClinics : empty.savedClinics,
    reviews: reviews && typeof reviews === "object" && !Array.isArray(reviews) ? reviews : empty.reviews,
    searches: Array.isArray(searches) ? searches : empty.searches,
    nearbyClinics: Array.isArray(nearbyClinics) ? nearbyClinics : empty.nearbyClinics,
    notifications: Array.isArray(notifications) ? notifications : empty.notifications,
  });
}

function logout() {
  sessionStorage.removeItem("jwt_token");
  sessionStorage.removeItem("user");
  sessionStorage.removeItem("api_base_url");
  window.location.hash = "#/home";
}

function clinicOwnerResumeHash(data) {
  if (!data?.is_verified) return "#/verify-email";
  if (!data?.clinic_id) return "#/clinic/setup";
  return "#/clinic/pending";
}

function staffResumeHash(role, data) {
  if (role === "clinic_owner") return clinicOwnerResumeHash(data);
  return "#/clinic/dashboard";
}

async function handlePatientLogin({ form, message, submitBtn }) {
  const formData = new FormData(form);
  const errors = validateLogin(formData);
  if (errors.length > 0) {
    message.textContent = errors[0];
    message.classList.add("error");
    return;
  }

  const originalText = submitBtn.textContent;
  submitBtn.textContent = "Logging in...";
  submitBtn.disabled = true;

  try {
    const response = await apiClient.post("/auth/login", {
      email: formData.get("email"),
      password: formData.get("password"),
    });
    const data = response?.data || {};
    const role = data?.role || "patient";
    if (role !== "patient") {
      message.textContent =
        "This account is not a patient profile. Use the clinic portal to sign in.";
      message.classList.add("error");
      return;
    }
    sessionStorage.setItem("jwt_token", data?.token || "");
    sessionStorage.setItem("user", JSON.stringify(data));
    message.textContent = `Welcome back, ${data?.name || "patient"}! Redirecting...`;
    message.classList.add("success");
    setTimeout(() => {
      window.location.hash = "#/dashboard";
    }, 1200);
  } catch (error) {
    message.textContent = error.message || "Login failed. Try again.";
    message.classList.add("error");
  } finally {
    submitBtn.textContent = originalText;
    submitBtn.disabled = false;
  }
}

async function handleClinicLogin({ form, message, submitBtn }) {
  const formData = new FormData(form);
  const errors = validateLogin(formData);
  if (errors.length > 0) {
    message.textContent = errors[0];
    message.classList.add("error");
    return;
  }

  const originalText = submitBtn.textContent;
  submitBtn.textContent = "Logging in...";
  submitBtn.disabled = true;

  try {
    const response = await apiClient.post("/auth/login", {
      email: formData.get("email"),
      password: formData.get("password"),
    });
    const data = response?.data || {};
    const role = data?.role || "";
    if (role === "patient") {
      message.textContent =
        "This email is registered as a patient. Open patient login instead.";
      message.classList.add("error");
      return;
    }
    sessionStorage.setItem("jwt_token", data?.token || "");
    sessionStorage.setItem("user", JSON.stringify(data));
    message.textContent = `Welcome back, ${data?.name || ""}! Redirecting...`;
    message.classList.add("success");
    setTimeout(() => {
      window.location.hash = staffResumeHash(role, data);
    }, 1200);
  } catch (error) {
    message.textContent = error.message || "Login failed. Try again.";
    message.classList.add("error");
  } finally {
    submitBtn.textContent = originalText;
    submitBtn.disabled = false;
  }
}

async function handlePatientSignup({ form, message, submitBtn }) {
  const formData = new FormData(form);
  const errors = validateSignup(formData);
  if (errors.length > 0) {
    message.textContent = errors[0];
    message.classList.add("error");
    return;
  }

  const originalText = submitBtn.textContent;
  submitBtn.textContent = "Creating account...";
  submitBtn.disabled = true;

  try {
    const response = await apiClient.post("/auth/signup", {
      name: formData.get("name"),
      email: formData.get("email"),
      phone: formData.get("phone"),
      password: formData.get("password"),
    });
    sessionStorage.setItem("jwt_token", response?.data?.token || "");
    sessionStorage.setItem("user", JSON.stringify(response?.data || {}));
    message.textContent = `Welcome ${response?.data?.name || "patient"}! Redirecting...`;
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

async function handleClinicSignup({ form, message, submitBtn }) {
  const formData = new FormData(form);
  const errors = validateSignup(formData);
  if (errors.length > 0) {
    message.textContent = errors[0];
    message.classList.add("error");
    return;
  }

  const originalText = submitBtn.textContent;
  submitBtn.textContent = "Creating account...";
  submitBtn.disabled = true;

  try {
    const response = await apiClient.post("/auth/register", {
      name: formData.get("name"),
      email: formData.get("email"),
      phone: formData.get("phone"),
      password: formData.get("password"),
      password_confirmation: formData.get("password_confirmation"),
    });
    sessionStorage.removeItem("jwt_token");
    sessionStorage.removeItem("user");
    message.textContent = response?.message || "Account created. Check your email to verify.";
    message.classList.add("success");
    setTimeout(() => {
      window.location.hash = "#/verify-email-pending";
    }, 900);
  } catch (error) {
    message.textContent = error.message || "Signup failed. Please try again.";
    message.classList.add("error");
  } finally {
    submitBtn.textContent = originalText;
    submitBtn.disabled = false;
  }
}

async function renderDashboard() {
  const data = await loadDashboardData();
  renderDashboardView(data, userFromSession());
  bindDashboardView({ onLogout: logout });
}

async function handleVerifyEmail({ form, message, submitBtn }) {
  const token = (new FormData(form).get("token") || "").toString().trim();
  if (!token) {
    message.textContent = "Verification token is required.";
    message.classList.add("error");
    return;
  }

  const originalText = submitBtn.textContent;
  submitBtn.textContent = "Verifying...";
  submitBtn.disabled = true;

  try {
    const response = await apiClient.get(`/auth/verify-email?token=${encodeURIComponent(token)}`);
    const user = response?.data?.user || {};
    sessionStorage.setItem("jwt_token", response?.data?.token || "");
    sessionStorage.setItem("user", JSON.stringify(user));
    message.textContent = "Email verified. Continue with clinic setup.";
    message.classList.add("success");
    setTimeout(() => {
      window.location.hash = "#/clinic/setup";
    }, 900);
  } catch (error) {
    message.textContent = error.message || "Verification failed.";
    message.classList.add("error");
  } finally {
    submitBtn.textContent = originalText;
    submitBtn.disabled = false;
  }
}

async function renderClinicSetup() {
  renderClinicSetupView(userFromSession());
  bindClinicSetupView({
    onSubmit: async (event, { form, message, submitBtn }) => {
      event.preventDefault();
      message.textContent = "";
      message.className = "form-message";
      const fd = new FormData(form);
      const payload = {
        name: fd.get("name"),
        official_name: fd.get("official_name"),
        registration_number: fd.get("registration_number"),
        address: fd.get("address"),
        district: fd.get("district"),
        phone: fd.get("phone"),
        alternate_phone: fd.get("alternate_phone"),
        email: fd.get("email"),
        website: fd.get("website"),
        lat: fd.get("lat"),
        lng: fd.get("lng"),
        services: fd.getAll("services"),
        hours: {},
      };

      const originalText = submitBtn.textContent;
      submitBtn.textContent = "Saving...";
      submitBtn.disabled = true;
      try {
        const response = await apiClient.post("/clinics/setup", payload);
        const user = userFromSession();
        user.clinic_id = response?.data?.clinic_id || user.clinic_id;
        sessionStorage.setItem("user", JSON.stringify(user));
        message.textContent = "Clinic setup complete. Awaiting verification.";
        message.classList.add("success");
        setTimeout(() => {
          window.location.hash = "#/clinic/pending";
        }, 900);
      } catch (error) {
        message.textContent = error.message || "Could not save clinic setup.";
        message.classList.add("error");
      } finally {
        submitBtn.textContent = originalText;
        submitBtn.disabled = false;
      }
    },
  });
}

async function renderClinicPending() {
  try {
    const status = await apiClient.get("/clinics/status");
    if (status?.data?.stage === "clinic_live") {
      renderDashboard();
      return;
    }
    renderClinicPendingView(status?.data || {});
  } catch {
    renderClinicPendingView({});
  }
}

function renderClinicDashboardStub(user) {
  const app = document.getElementById("app");
  if (!app) return;
  app.innerHTML = `
    <main class="auth-shell clinic-setup-shell">
      <section class="auth-form-panel clinic-setup-panel">
        <h1 class="auth-title">Clinic workspace</h1>
        <p class="auth-subtitle">Signed in as ${user?.name || "staff"} (${user?.role || "clinic"}).</p>
        <p class="empty-state">Staff tools and dashboards are not fully wired in this build yet.</p>
        <button type="button" class="btn-primary" id="clinic-dash-logout">Logout</button>
        <a href="#/home" class="btn-link" style="margin-top:12px;display:inline-block">← Back to website</a>
      </section>
      <section class="auth-visual-panel">
        <h2>HealthBridge for clinics</h2>
        <p>We will route owners through verification and setup; other roles land here for now.</p>
      </section>
    </main>
  `;
  document.getElementById("clinic-dash-logout")?.addEventListener("click", () => logout());
}

function renderAuthPortal(portal, mode) {
  renderAuthView({ mode, portal });
  bindAuthView({
    mode,
    portal,
    onToggle: (nextMode) => {
      const signup = nextMode === "signup";
      window.location.hash =
        portal === "clinic"
          ? signup
            ? "#/clinic/signup"
            : "#/clinic/login"
          : signup
            ? "#/signup"
            : "#/login";
    },
    onSubmit: async (event, payload) => {
      event.preventDefault();
      payload.message.textContent = "";
      payload.message.className = "form-message";
      const { portal: p, mode: m } = payload;
      if (p === "patient") {
        if (m === "login") await handlePatientLogin(payload);
        else await handlePatientSignup(payload);
      } else if (m === "login") {
        await handleClinicLogin(payload);
      } else {
        await handleClinicSignup(payload);
      }
    },
  });
}

const PUBLIC_HASHES = new Set(["#/home", "#/contact", "#/about", "#/about-clinic", "#/services"]);

function route() {
  const hash = window.location.hash || "#/home";
  const token = sessionStorage.getItem("jwt_token");
  const user = userFromSession();

  if (PUBLIC_HASHES.has(hash)) {
    renderPublicPage(hash);
    return;
  }

  if (hash === "#/dashboard") {
    if (!token) {
      window.location.hash = "#/login";
      return;
    }
    if (user?.role !== "patient") {
      window.location.hash = staffResumeHash(user?.role, user);
      return;
    }
    renderDashboard();
    return;
  }

  if (hash === "#/clinic/dashboard") {
    if (!token) {
      window.location.hash = "#/clinic/login";
      return;
    }
    if (user?.role === "patient") {
      window.location.hash = "#/dashboard";
      return;
    }
    if (user?.role === "clinic_owner") {
      window.location.hash = staffResumeHash("clinic_owner", user);
      return;
    }
    renderClinicDashboardStub(user);
    return;
  }

  if (hash === "#/verify-email-pending") {
    renderVerifyEmailPendingView();
    return;
  }

  if (hash === "#/verify-email") {
    const fromUrl = new URLSearchParams(window.location.search).get("token") || "";
    renderVerifyEmailView(fromUrl);
    bindVerifyEmailView({
      onSubmit: async (event, payload) => {
        event.preventDefault();
        payload.message.textContent = "";
        payload.message.className = "form-message";
        await handleVerifyEmail(payload);
      },
    });
    return;
  }

  if (hash === "#/clinic/setup") {
    if (!token) {
      window.location.hash = "#/clinic/login";
      return;
    }
    if (user?.role === "patient") {
      window.location.hash = "#/dashboard";
      return;
    }
    if (user?.role !== "clinic_owner") {
      window.location.hash = "#/clinic/dashboard";
      return;
    }
    if (!user?.is_verified) {
      window.location.hash = "#/verify-email";
      return;
    }
    renderClinicSetup();
    return;
  }

  if (hash === "#/clinic/pending") {
    if (!token) {
      window.location.hash = "#/clinic/login";
      return;
    }
    if (user?.role === "patient") {
      window.location.hash = "#/dashboard";
      return;
    }
    if (user?.role !== "clinic_owner") {
      window.location.hash = "#/clinic/dashboard";
      return;
    }
    renderClinicPending();
    return;
  }

  if (hash === "#/signup") {
    if (token && user?.role === "patient") {
      window.location.hash = "#/dashboard";
      return;
    }
    if (token && user?.role !== "patient") {
      window.location.hash = staffResumeHash(user?.role, user);
      return;
    }
    renderAuthPortal("patient", "signup");
    return;
  }

  if (hash === "#/login") {
    if (token && user?.role === "patient") {
      window.location.hash = "#/dashboard";
      return;
    }
    if (token && user?.role !== "patient") {
      window.location.hash = "#/clinic/login";
      return;
    }
    renderAuthPortal("patient", "login");
    return;
  }

  if (hash === "#/clinic/signup") {
    if (token && user?.role === "patient") {
      window.location.hash = "#/dashboard";
      return;
    }
    if (token && user?.role !== "patient") {
      window.location.hash = staffResumeHash(user?.role, user);
      return;
    }
    renderAuthPortal("clinic", "signup");
    return;
  }

  if (hash === "#/clinic/login") {
    if (token && user?.role === "patient") {
      window.location.hash = "#/login";
      return;
    }
    if (token && user?.role !== "patient") {
      window.location.hash = staffResumeHash(user?.role, user);
      return;
    }
    renderAuthPortal("clinic", "login");
    return;
  }

  if (token) {
    if (user?.role === "clinic_owner") {
      if (!user?.is_verified) {
        window.location.hash = "#/verify-email";
      } else if (!user?.clinic_id) {
        window.location.hash = "#/clinic/setup";
      } else {
        window.location.hash = "#/clinic/pending";
      }
      return;
    }
    if (user?.role !== "patient") {
      window.location.hash = "#/clinic/dashboard";
      return;
    }
    window.location.hash = "#/dashboard";
    return;
  }

  window.location.hash = "#/home";
}

export function bootstrapApp() {
  window.addEventListener("hashchange", route);
  if (!window.location.hash) window.location.hash = "#/home";
  route();
}
