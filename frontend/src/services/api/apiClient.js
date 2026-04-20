function resolveApiBaseCandidates() {
  const host = window.location.hostname || "localhost";
  const frontendPort = window.location.port;
  const candidates = new Set();

  const preferred = sessionStorage.getItem("api_base_url");
  if (preferred) {
    candidates.add(preferred);
  }

  if (
    frontendPort === "3010"
    || frontendPort === "3011"
    || (Number(frontendPort) >= 3012 && Number(frontendPort) <= 3035)
  ) {
    for (let port = 8010; port <= 8030; port += 1) {
      candidates.add(`http://${host}:${port}/index.php/api`);
    }
  }

  candidates.add(`http://${host}:8000/index.php/api`);
  for (let port = 8010; port <= 8030; port += 1) {
    candidates.add(`http://${host}:${port}/index.php/api`);
  }

  return [...candidates];
}

async function tryRequest(bases, endpoint, options, token) {
  let lastPayload = {};
  let lastStatus = 0;

  for (const base of bases) {
    const response = await fetch(`${base}${endpoint}`, {
      ...options,
      headers: {
        "Content-Type": "application/json",
        Authorization: token ? `Bearer ${token}` : "",
        ...options.headers,
      },
    });

    const payload = await response.json().catch(() => ({}));
    if (response.ok) {
      sessionStorage.setItem("api_base_url", base);
      return payload;
    }

    lastPayload = payload;
    lastStatus = response.status;
    if (response.status !== 404) {
      break;
    }
  }

  const error = new Error(lastPayload.message || "API request failed");
  error.status = lastStatus;
  throw error;
}

class ApiClient {
  async request(endpoint, options = {}) {
    const token = sessionStorage.getItem("jwt_token");
    const bases = resolveApiBaseCandidates();

    try {
      return await tryRequest(bases, endpoint, options, token);
    } catch (e) {
      if (e.status === 404 && sessionStorage.getItem("api_base_url")) {
        sessionStorage.removeItem("api_base_url");
        return tryRequest(resolveApiBaseCandidates(), endpoint, options, token);
      }
      throw e;
    }
  }

  get(endpoint) {
    return this.request(endpoint, { method: "GET" });
  }

  post(endpoint, body) {
    return this.request(endpoint, { method: "POST", body: JSON.stringify(body) });
  }

  put(endpoint, body) {
    return this.request(endpoint, { method: "PUT", body: JSON.stringify(body) });
  }

  delete(endpoint) {
    return this.request(endpoint, { method: "DELETE" });
  }
}

export const apiClient = new ApiClient();
