const defaultData = {
  appointments: [],
  savedClinics: [],
  reviews: { count: 0, items: [] },
  searches: [],
  nearbyClinics: [],
  notifications: [],
};

function toArray(value) {
  return Array.isArray(value) ? value : [];
}

export function normalizeDashboardData(raw = {}) {
  const appointments = toArray(raw.appointments).map((item, index) => ({
    id: item.id != null ? String(item.id) : `appointment-${index}`,
    date: item.date ?? item.appointment_date ?? "",
    time: item.time ?? item.appointment_time ?? "",
    clinic: item.clinic ?? item.clinic_name ?? "",
    doctor: item.doctor ?? item.provider ?? "",
  }));

  const savedClinics = toArray(raw.savedClinics).map((item, index) => ({
    id: item.id != null ? String(item.id) : `saved-clinic-${index}`,
    name: item.name ?? item.clinic_name ?? "",
    rating: item.rating != null ? String(item.rating) : "",
    distance: item.distance ?? "",
  }));

  const nearbyClinics = toArray(raw.nearbyClinics).map((item, index) => ({
    id: item.id != null ? String(item.id) : `nearby-clinic-${index}`,
    name: item.name ?? item.clinic_name ?? "",
    distance: item.distance ?? "",
    status: item.status ?? item.medicine_status ?? "",
  }));

  const notifications = toArray(raw.notifications).map((item, index) => ({
    id: item.id != null ? String(item.id) : `notification-${index}`,
    title: item.title ?? "",
    message: item.message ?? item.body ?? "",
    when: item.when ?? item.created_at ?? "",
  }));

  const reviews = Array.isArray(raw.reviews)
    ? { count: raw.reviews.length, items: raw.reviews }
    : { count: Number(raw.reviews?.count ?? 0), items: toArray(raw.reviews?.items) };

  return {
    ...defaultData,
    appointments,
    savedClinics,
    nearbyClinics,
    notifications,
    reviews,
    searches: toArray(raw.searches),
  };
}
