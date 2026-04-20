function authTemplate({ mode = "login", portal = "patient" }) {
  const isLogin = mode === "login";
  const isClinic = portal === "clinic";
  const title = isClinic
    ? isLogin
      ? "Clinic portal login"
      : "Register your clinic"
    : isLogin
      ? "Patient login"
      : "Create patient account";
  const subtitle = isClinic
    ? isLogin
      ? "For clinic owners and staff after your workspace is provisioned."
      : "Clinic owner registration — verify your email, then complete clinic setup."
    : isLogin
      ? "Book visits, save clinics, and manage your HealthBridge profile."
      : "Join as a patient to search providers and book appointments.";
  const otherPortalHref = isClinic ? "#/login" : "#/clinic/login";
  const otherPortalLabel = isClinic ? "Patient login instead" : "Clinic portal instead";
  const visualTitle = isClinic ? "HealthBridge for clinics" : "Welcome to HealthBridge";
  const visualBody = isClinic
    ? "Verified listings help patients choose care with confidence."
    : "Access health services and book appointments faster.";

  return `
    <main class="auth-shell">
      <section class="auth-form-panel">
        <h1 class="auth-title">${title}</h1>
        <p class="auth-subtitle">${subtitle}</p>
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
              <input type="password" name="password_confirmation" placeholder="Repeat password" required />
            </label>
          `}
          <p id="form-message" class="form-message" aria-live="polite"></p>
          <button id="submit-btn" type="submit" class="btn-primary">${isLogin ? "Login" : "Continue"}</button>
          <button id="toggle-mode-btn" type="button" class="btn-link">${isLogin ? "Need an account? Sign up" : "Already have an account? Login"}</button>
          <a href="${otherPortalHref}" class="btn-link" style="margin-top:10px;display:inline-block">${otherPortalLabel} →</a>
          <a href="#/home" class="btn-link" style="margin-top:6px;display:inline-block">← Back to website</a>
        </form>
      </section>
      <section class="auth-visual-panel">
        <h2>${visualTitle}</h2>
        <p>${visualBody}</p>
        <img src="./assets/images/signup-reference.png" alt="HealthBridge app illustration" />
      </section>
    </main>
  `;
}

export function renderAuthView({ mode, portal }) {
  const app = document.getElementById("app");
  if (!app) return;
  app.innerHTML = authTemplate({ mode, portal });
}

export function bindAuthView({ mode, portal, onSubmit, onToggle }) {
  const form = document.getElementById("auth-form");
  const message = document.getElementById("form-message");
  const toggleBtn = document.getElementById("toggle-mode-btn");
  const submitBtn = document.getElementById("submit-btn");
  if (!form || !message || !toggleBtn || !submitBtn) return;

  toggleBtn.addEventListener("click", () => onToggle(mode === "login" ? "signup" : "login"));
  form.addEventListener("submit", (event) =>
    onSubmit(event, { form, message, submitBtn, mode, portal }),
  );
}
