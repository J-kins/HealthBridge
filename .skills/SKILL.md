---
name: mvc-pattern
description: HealthBridge MVC wiring guide. Use this whenever creating or connecting any Model, View, or Controller in HealthBridge — including new pages, features, or data flows. Enforces the strict separation of concerns required by the workbook.
---

# HealthBridge MVC Pattern

## Architecture Overview

```
User Interaction
      ↓
  [View] — emits DOM events → [Controller] — updates → [Model]
                                     ↑                     ↓
                              [Service Layer]         [Validation]
                                     ↑
                              [API Gateway]
```

## Model (`src/models/`)

Models are **pure data** — no DOM, no fetch calls, no side effects.

```javascript
// Pattern for every model
const ClinicModel = {
  schema: {
    id: null,
    name: '',
    district: '',
    latitude: null,
    longitude: null,
    medicines: [],
    rating: 0,
    isVerified: false,
  },

  validate(data) {
    const errors = {};
    if (!data.name?.trim()) errors.name = 'Clinic name is required';
    if (!data.district) errors.district = 'District is required';
    return { valid: Object.keys(errors).length === 0, errors };
  },

  sanitize(raw) {
    return {
      id: raw.id ?? null,
      name: String(raw.name || '').trim(),
      district: String(raw.district || '').trim(),
      latitude: parseFloat(raw.latitude) || null,
      longitude: parseFloat(raw.longitude) || null,
      medicines: Array.isArray(raw.medicines) ? raw.medicines : [],
      rating: Math.min(5, Math.max(0, parseFloat(raw.rating) || 0)),
      isVerified: Boolean(raw.isVerified),
    };
  },
};

export default ClinicModel;
```

## View (`src/views/`)

Views **only** render and emit events. They never call services or mutate state directly.

```javascript
// Pattern for every view
const ClinicDetailView = {
  container: null,

  mount(containerId) {
    this.container = document.getElementById(containerId);
  },

  render(clinic) {
    this.container.innerHTML = this._template(clinic);
    this._bindEvents();
  },

  _template(clinic) {
    return `
      <div class="clinic-detail" data-id="${clinic.id}">
        <h1>${clinic.name}</h1>
        <span class="district">${clinic.district}</span>
        <button class="btn-directions" data-lat="${clinic.latitude}" data-lng="${clinic.longitude}">
          Get Directions
        </button>
      </div>
    `;
  },

  _bindEvents() {
    this.container.querySelector('.btn-directions')
      ?.addEventListener('click', (e) => {
        const { lat, lng } = e.target.dataset;
        // Emit to event bus — NEVER call controller directly
        EventBus.emit('clinic:directions-requested', { lat, lng });
      });
  },

  showLoading() { /* show loader component */ },
  showError(msg) { /* show error toast */ },
};
```

## Controller (`src/controllers/`)

Controllers **orchestrate** — they listen to events, call services, update models, and tell views what to render.

```javascript
// Pattern for every controller
const ClinicController = {
  async init() {
    EventBus.on('clinic:directions-requested', this.handleDirections.bind(this));
    EventBus.on('route:clinic-detail', this.handlePageLoad.bind(this));
  },

  async handlePageLoad({ params }) {
    ClinicDetailView.showLoading();
    try {
      const raw = await ClinicService.getById(params.id);
      const clinic = ClinicModel.sanitize(raw);
      const { valid, errors } = ClinicModel.validate(clinic);
      if (!valid) throw new Error(Object.values(errors)[0]);
      ClinicDetailView.render(clinic);
    } catch (err) {
      ClinicDetailView.showError(err.message);
      Logger.error('ClinicController.handlePageLoad', err);
    }
  },

  handleDirections({ lat, lng }) {
    MapController.showDirections(lat, lng);
  },
};
```

## Wiring Rules

| Rule | Reason |
|------|--------|
| Views never import Services | Keeps views testable & reusable |
| Models never import Views | Models are serializable data |
| Controllers are the only ones who call Services | Single responsibility |
| All cross-component communication goes through EventBus | Loose coupling |
| Controllers register on `init()`, called from `src/main.js` | Predictable startup order |

## Startup Order (`src/main.js`)

```javascript
import Router from './router/router.js';
import AuthController from './controllers/authController.js';
import ClinicController from './controllers/clinicController.js';
// ... all controllers

document.addEventListener('DOMContentLoaded', async () => {
  await AuthController.init();
  await ClinicController.init();
  // ... init all controllers
  Router.init(); // Router fires LAST — controllers must be ready
});
```

## Models Reference

| Model | Key Fields |
|-------|-----------|
| `userModel.js` | id, name, email, role (patient/clinic_admin/superadmin), district |
| `clinicModel.js` | id, name, district, coords, medicines[], rating, isVerified |
| `medicineModel.js` | id, name, clinicId, inStock, price, lastUpdated |
| `reviewModel.js` | id, clinicId, userId, rating (1-5), comment, createdAt |
| `appointmentModel.js` | id, clinicId, userId, dateTime, status, notes |
| `notificationModel.js` | id, userId, type, message, channel (sms/email), sentAt |
