function setupTemplate(user = {}) {
  return `
    <main class="auth-shell clinic-setup-shell">
      <section class="auth-form-panel clinic-setup-panel">
        <h1 class="auth-title">Set Up Your Clinic</h1>
        <p class="auth-subtitle">Step 2 of 3: add your clinic profile</p>
        <form id="clinic-setup-form" class="auth-form" novalidate>
          <label class="field"><span>Clinic Name</span><input name="name" required /></label>
          <label class="field"><span>Official Name</span><input name="official_name" /></label>
          <label class="field"><span>Registration Number</span><input name="registration_number" /></label>
          <label class="field"><span>Address</span><input name="address" required /></label>
          <label class="field"><span>District</span><input name="district" required /></label>
          <label class="field"><span>Phone</span><input name="phone" required /></label>
          <label class="field"><span>Alternate Phone</span><input name="alternate_phone" /></label>
          <label class="field"><span>Email</span><input type="email" name="email" /></label>
          <label class="field"><span>Website</span><input name="website" /></label>
          <div class="two-col">
            <label class="field"><span>Latitude</span><input name="lat" required /></label>
            <label class="field"><span>Longitude</span><input name="lng" required /></label>
          </div>
          <fieldset class="fieldset">
            <legend>Services Offered</legend>
            <label><input type="checkbox" name="services" value="hiv_care" /> HIV Care & Testing</label>
            <label><input type="checkbox" name="services" value="antenatal_care" /> Antenatal Care</label>
            <label><input type="checkbox" name="services" value="malaria_treatment" /> Malaria Treatment</label>
            <label><input type="checkbox" name="services" value="vaccinations" /> Vaccinations</label>
            <label><input type="checkbox" name="services" value="family_planning" /> Family Planning</label>
            <label><input type="checkbox" name="services" value="laboratory" /> Laboratory Services</label>
            <label><input type="checkbox" name="services" value="pharmacy" /> Pharmacy</label>
            <label><input type="checkbox" name="services" value="emergency" /> Emergency Services</label>
          </fieldset>
          <p id="clinic-setup-message" class="form-message" aria-live="polite"></p>
          <button id="clinic-setup-submit" class="btn-primary" type="submit">Complete Setup</button>
        </form>
      </section>
      <section class="auth-visual-panel">
        <h2>Welcome, ${user?.name || "Clinic Owner"}.</h2>
        <p>After setup, your clinic enters verification before going live.</p>
      </section>
    </main>
  `;
}

export function renderVerifyEmailPendingView() {
  const app = document.getElementById("app");
  if (!app) return;
  app.innerHTML = `
    <main class="auth-shell clinic-setup-shell">
      <section class="auth-form-panel clinic-setup-panel">
        <h1 class="auth-title">Check your email</h1>
        <p class="auth-subtitle">We sent a verification link. After you verify, you can finish clinic setup.</p>
        <p class="empty-state">Did not get the email? Check spam, or contact support with the email you used to register.</p>
        <p class="empty-state">When your link opens this app, it should include <code>?token=...</code> before the hash route.</p>
        <button type="button" class="btn-primary" id="go-verify-btn">I have my token</button>
        <button type="button" class="btn-link" id="go-login-btn">Back to login</button>
      </section>
      <section class="auth-visual-panel">
        <h2>HealthBridge for clinics</h2>
        <p>Verification keeps your clinic listing trustworthy for patients.</p>
      </section>
    </main>
  `;
  document.getElementById("go-verify-btn")?.addEventListener("click", () => {
    window.location.hash = "#/verify-email";
  });
  document.getElementById("go-login-btn")?.addEventListener("click", () => {
    window.location.hash = "#/clinic/login";
  });
}

function verifyEmailTemplate(tokenHint = "") {
  return `
    <main class="auth-shell clinic-setup-shell">
      <section class="auth-form-panel clinic-setup-panel">
        <h1 class="auth-title">Verify Email</h1>
        <p class="auth-subtitle">Step 1 of 3: verify your owner account</p>
        <form id="verify-email-form" class="auth-form" novalidate>
          <label class="field">
            <span>Verification Token</span>
            <input name="token" value="${tokenHint}" placeholder="Paste token from your email" required />
          </label>
          <p id="verify-email-message" class="form-message" aria-live="polite"></p>
          <button id="verify-email-submit" class="btn-primary" type="submit">Verify Email</button>
        </form>
      </section>
      <section class="auth-visual-panel">
        <h2>Confirm your inbox</h2>
        <p>Clinic setup unlocks right after verification.</p>
      </section>
    </main>
  `;
}

function pendingTemplate(data = {}) {
  return `
    <main class="dashboard-shell">
      <section class="dash-section">
        <h2>Clinic Submitted For Review</h2>
        <p><strong>Clinic:</strong> ${data.clinic_name || "Your clinic"}</p>
        <p><strong>Status:</strong> ${data.clinic_status || "pending_verification"}</p>
        <p>HealthBridge will review and activate your clinic. Estimated 24-48 hours.</p>
      </section>
    </main>
  `;
}

export function renderClinicSetupView(user) {
  const app = document.getElementById("app");
  if (!app) return;
  app.innerHTML = setupTemplate(user);
}

export function renderVerifyEmailView(tokenHint) {
  const app = document.getElementById("app");
  if (!app) return;
  app.innerHTML = verifyEmailTemplate(tokenHint);
}

export function renderClinicPendingView(data) {
  const app = document.getElementById("app");
  if (!app) return;
  app.innerHTML = pendingTemplate(data);
}

export function bindClinicSetupView({ onSubmit }) {
  const form = document.getElementById("clinic-setup-form");
  const message = document.getElementById("clinic-setup-message");
  const submitBtn = document.getElementById("clinic-setup-submit");
  if (!form || !message || !submitBtn) return;
  form.addEventListener("submit", (event) => onSubmit(event, { form, message, submitBtn }));
}

export function bindVerifyEmailView({ onSubmit }) {
  const form = document.getElementById("verify-email-form");
  const message = document.getElementById("verify-email-message");
  const submitBtn = document.getElementById("verify-email-submit");
  if (!form || !message || !submitBtn) return;
  form.addEventListener("submit", (event) => onSubmit(event, { form, message, submitBtn }));
}
