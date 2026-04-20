import { apiClient } from "./apiClient.js";

/**
 * @param {{ clinic_id: number, starts_at: string, doctor_name?: string }} payload
 */
export async function bookAppointment(payload) {
  const res = await apiClient.post("/appointments", payload);
  return res?.data ?? res;
}
