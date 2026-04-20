import { mountPublicMaps, teardownPublicMaps } from "../../lib/publicMaps.js";

function publicShell({ title, breadcrumb, children }) {
  return `
    <div class="hb-pub">
      <div class="hb-pub__topbar">
        <div class="hb-pub__topbar-inner">
          <span><strong>Support:</strong> 24/7 info line</span>
          <span><strong>Email:</strong> hello@healthbridge.ug</span>
        </div>
      </div>
      <header class="hb-pub__header">
        <div class="hb-pub__header-inner">
          <a href="#/home" class="hb-pub__brand">
            <span class="hb-pub__brand-mark" aria-hidden="true">+</span>
            <span class="hb-pub__brand-text"><strong>HealthBridge</strong><small>Community health locator</small></span>
          </a>
          <nav class="hb-pub__nav" aria-label="Main">
            <a href="#/home">Home</a>
            <a href="#/services">Services</a>
            <a href="#/about">About us</a>
            <a href="#/about-clinic">Our clinics</a>
            <a href="#/contact">Contact</a>
            <a href="#/login" class="hb-pub__nav-muted">Patient login</a>
            <a href="#/signup" class="hb-pub__btn hb-pub__btn--sm">Patient sign up</a>
            <a href="#/clinic/login" class="hb-pub__nav-muted">Clinic portal</a>
          </nav>
        </div>
      </header>
      <section class="hb-pub__pagehead">
        <div class="hb-pub__pagehead-inner">
          <h1>${title}</h1>
          <p class="hb-pub__crumb">${breadcrumb}</p>
        </div>
      </section>
      ${children}
      ${publicFooter()}
    </div>
  `;
}

function publicFooter() {
  return `
    <footer class="hb-pub__footer">
      <div class="hb-pub__footer-grid">
        <div>
          <div class="hb-pub__brand hb-pub__brand--footer">
            <span class="hb-pub__brand-mark" aria-hidden="true">+</span>
            <span class="hb-pub__brand-text"><strong>HealthBridge</strong><small>Find care near you</small></span>
          </div>
          <p class="hb-pub__footer-copy">Connecting patients with clinics, medicines, and verified information.</p>
        </div>
        <div>
          <h4>Company</h4>
          <ul>
            <li><a href="#/about">About us</a></li>
            <li><a href="#/services">Services</a></li>
            <li><a href="#/contact">Contact</a></li>
          </ul>
        </div>
        <div>
          <h4>Contact</h4>
          <ul>
            <li>Mbarara, Uganda</li>
            <li>hello@healthbridge.ug</li>
            <li>+256 000 000000</li>
          </ul>
        </div>
      </div>
      <p class="hb-pub__legal">© ${new Date().getFullYear()} HealthBridge. All rights reserved.</p>
    </footer>
  `;
}

function pageHome() {
  return publicShell({
    title: "Find care near you",
    breadcrumb: `<a href="#/home">Home</a>`,
    children: `
      <section class="hb-pub__hero">
        <div class="hb-pub__hero-inner">
          <div class="hb-pub__hero-copy">
            <p class="hb-pub__kicker">Hospital &amp; clinic network</p>
            <h2>We help you discover clinics, medicines, and services with clarity.</h2>
            <p class="hb-pub__lede">HealthBridge is a community health resource locator — search nearby providers, see what is available, and plan your visit with confidence.</p>
            <div class="hb-pub__hero-actions">
              <a href="#/signup" class="hb-pub__btn">Patients — register</a>
              <a href="#/clinic/signup" class="hb-pub__btn hb-pub__btn--outline-light">Clinics — list your practice</a>
            </div>
            <div class="hb-pub__hours-card">
              <strong>Example hours</strong>
              <span>Mon–Fri · 8:00am – 5:00pm</span>
              <span>Sat–Sun · 9:00am – 3:30pm</span>
            </div>
          </div>
          <div class="hb-pub__hero-visual" aria-hidden="true"></div>
        </div>
      </section>
      <section class="hb-pub__section hb-pub__section--muted">
        <div class="hb-pub__wrap">
          <p class="hb-pub__tag">About us</p>
          <h2 class="hb-pub__h2">Excellent care starts with access</h2>
          <div class="hb-pub__about-grid">
            <div class="hb-pub__stat-card"><strong>8,200+</strong><span>Community searches (goal)</span></div>
            <div class="hb-pub__stat-card"><strong>24/7</strong><span>Platform availability</span></div>
            <div class="hb-pub__stat-card"><strong>4.9/5</strong><span>Design target — your feedback shapes us</span></div>
          </div>
          <p class="hb-pub__muted">We are building transparent listings for clinics and medicine availability, so patients spend less time guessing and more time getting care.</p>
          <a href="#/about" class="hb-pub__btn hb-pub__btn--secondary">Learn more</a>
        </div>
      </section>
      <section class="hb-pub__section">
        <div class="hb-pub__wrap hb-pub__center">
          <p class="hb-pub__tag">Services</p>
          <h2 class="hb-pub__h2">What you can do on HealthBridge</h2>
        </div>
        <div class="hb-pub__cards">
          <article class="hb-pub__card"><h3>Find clinics</h3><p>Location-aware search to discover facilities near you.</p><a href="#/services">Learn more</a></article>
          <article class="hb-pub__card"><h3>Medicine signals</h3><p>See availability indicators where clinics publish stock status.</p><a href="#/services">Learn more</a></article>
          <article class="hb-pub__card"><h3>Appointments</h3><p>Book and manage visits when your clinic is connected.</p><a href="#/signup">Get started</a></article>
        </div>
      </section>
      <section class="hb-pub__section hb-pub__section--muted">
        <div class="hb-pub__wrap hb-pub__newsletter">
          <h2 class="hb-pub__h2 hb-pub__h2--sm">Subscribe for updates</h2>
          <form class="hb-pub__newsletter-form" id="hb-newsletter-form">
            <input type="email" name="email" placeholder="Your email" aria-label="Email" />
            <button type="submit" class="hb-pub__btn">Subscribe</button>
          </form>
          <p id="hb-newsletter-msg" class="hb-pub__muted hb-pub__news-msg" aria-live="polite"></p>
        </div>
      </section>
    `,
  });
}

function pageContact() {
  return publicShell({
    title: "Contact us",
    breadcrumb: `<a href="#/home">Home</a> / Contact`,
    children: `
      <section class="hb-pub__section">
        <div class="hb-pub__contact-grid hb-pub__wrap">
          <div>
            <p class="hb-pub__tag">Contact us</p>
            <h2 class="hb-pub__h2">Get in touch with us</h2>
            <form class="hb-pub__form" id="hb-contact-form">
              <div class="hb-pub__form-row">
                <label class="hb-pub__field"><span>First name</span><input name="first" required /></label>
                <label class="hb-pub__field"><span>Last name</span><input name="last" required /></label>
              </div>
              <label class="hb-pub__field"><span>Email</span><input type="email" name="email" required /></label>
              <label class="hb-pub__field"><span>Phone</span><input name="phone" /></label>
              <label class="hb-pub__field"><span>Subject</span><input name="subject" /></label>
              <label class="hb-pub__field"><span>Message</span><textarea name="message" rows="4" required></textarea></label>
              <button type="submit" class="hb-pub__btn">Send message</button>
              <p id="hb-contact-msg" class="hb-pub__muted" aria-live="polite"></p>
            </form>
          </div>
          <aside class="hb-pub__info-card">
            <h3>Clinic desk</h3>
            <p><strong>Address</strong><br />Mbarara, Uganda (example)</p>
            <p><strong>Phone</strong><br />+256 000 000000</p>
            <p><strong>Email</strong><br />hello@healthbridge.ug</p>
            <hr />
            <p><strong>Hours</strong></p>
            <p>Mon–Fri · 09:00 – 22:00<br />Sat · 11:00 – 20:00<br />Sun · Closed</p>
          </aside>
        </div>
      </section>
      <section class="hb-pub__section hb-pub__section--map">
        <div class="hb-pub__wrap">
          <p class="hb-pub__tag">Maps</p>
          <h2 class="hb-pub__h2">OpenStreetMap views</h2>
          <p class="hb-pub__muted">Leaflet (left) and MapLibre GL (right) — both use OSM raster tiles. Pan and zoom to explore.</p>
          <div class="hb-pub__map-split">
            <div>
              <h3 class="hb-pub__map-title">Leaflet + OSM</h3>
              <div id="hb-map-leaflet" class="hb-pub__map" role="region" aria-label="Leaflet map"></div>
            </div>
            <div>
              <h3 class="hb-pub__map-title">MapLibre + OSM</h3>
              <div id="hb-map-maplibre" class="hb-pub__map" role="region" aria-label="MapLibre map"></div>
            </div>
          </div>
        </div>
      </section>
    `,
  });
}

function pageAbout() {
  return publicShell({
    title: "About us",
    breadcrumb: `<a href="#/home">Home</a> / About us`,
    children: `
      <section class="hb-pub__section">
        <div class="hb-pub__wrap hb-pub__prose">
          <p class="hb-pub__tag">Our story</p>
          <h2 class="hb-pub__h2">HealthBridge exists to shorten the distance between need and care</h2>
          <p>Too often, patients do not know which clinic is open, what services are offered, or whether common medicines are in stock. HealthBridge is a neutral platform for structured listings and verified clinic workflows.</p>
          <p>We work with clinic owners and health teams to keep information fresh — so communities can make better decisions without walking door to door.</p>
          <ul class="hb-pub__list">
            <li>Transparent clinic profiles and hours</li>
            <li>Patient-first search and discovery</li>
            <li>Tools for clinic owners to go live responsibly</li>
          </ul>
        </div>
      </section>
    `,
  });
}

function pageAboutClinic() {
  return publicShell({
    title: "Our clinics",
    breadcrumb: `<a href="#/home">Home</a> / Our clinics`,
    children: `
      <section class="hb-pub__section">
        <div class="hb-pub__wrap hb-pub__prose">
          <p class="hb-pub__tag">For partners</p>
          <h2 class="hb-pub__h2">When your clinic joins HealthBridge</h2>
          <p>Clinics onboard with a verified owner account, complete a structured profile, and pass a review step before appearing as live to patients.</p>
          <p>After approval, you can maintain services, hours, and inventory signals that patients rely on when choosing where to go.</p>
          <a href="#/clinic/signup" class="hb-pub__btn hb-pub__btn--secondary">List your clinic</a>
        </div>
      </section>
    `,
  });
}

function pageServices() {
  return publicShell({
    title: "Services",
    breadcrumb: `<a href="#/home">Home</a> / Services`,
    children: `
      <section class="hb-pub__section">
        <div class="hb-pub__wrap hb-pub__cards hb-pub__cards--services">
          <article class="hb-pub__card"><h3>Primary &amp; preventive care</h3><p>Find clinics that publish consultation and triage availability.</p></article>
          <article class="hb-pub__card"><h3>Dental &amp; oral health</h3><p>Discover providers when they list dental services on the network.</p></article>
          <article class="hb-pub__card"><h3>Virtual &amp; remote care</h3><p>Where clinics support telehealth, HealthBridge can surface it clearly.</p></article>
        </div>
      </section>
    `,
  });
}

export function renderPublicPage(hash) {
  teardownPublicMaps();
  const app = document.getElementById("app");
  if (!app) return;

  let html = "";
  switch (hash) {
    case "#/home":
      html = pageHome();
      break;
    case "#/contact":
      html = pageContact();
      break;
    case "#/about":
      html = pageAbout();
      break;
    case "#/about-clinic":
      html = pageAboutClinic();
      break;
    case "#/services":
      html = pageServices();
      break;
    default:
      html = pageHome();
  }
  app.innerHTML = html;
  bindPublicInteractions(hash);
}

function bindPublicInteractions(hash) {
  const form = document.getElementById("hb-contact-form");
  if (form) {
    form.addEventListener("submit", (e) => {
      e.preventDefault();
      const msg = document.getElementById("hb-contact-msg");
      if (msg) msg.textContent = "Thanks — this demo does not send email yet. Use hello@healthbridge.ug.";
    });
  }
  const nl = document.getElementById("hb-newsletter-form");
  if (nl) {
    nl.addEventListener("submit", (e) => {
      e.preventDefault();
      const msg = document.getElementById("hb-newsletter-msg");
      if (msg) msg.textContent = "Thanks — newsletter signup is not wired yet.";
    });
  }
  if (hash === "#/contact") {
    requestAnimationFrame(() => {
      mountPublicMaps().catch(() => {
        const wrap = document.querySelector(".hb-pub__map-split");
        if (wrap) {
          wrap.innerHTML = `<p class="hb-pub__muted">Maps could not load (network or blocked CDN). Try again on a connection that allows unpkg.com and esm.sh.</p>`;
        }
      });
    });
  }
}
