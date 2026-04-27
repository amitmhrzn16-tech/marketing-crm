const BASE = import.meta.env.VITE_API_URL ?? "/api";

async function request(method, path, body) {
  const token   = localStorage.getItem("crm_token");
  const isForm  = body instanceof FormData;

  const headers = {
    Accept: "application/json",
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  };
  // Let the browser set the multipart boundary header for FormData.
  if (!isForm) headers["Content-Type"] = "application/json";

  const res = await fetch(`${BASE}${path}`, {
    method,
    headers,
    body: isForm ? body : (body ? JSON.stringify(body) : undefined),
  });

  const text = await res.text();
  const data = text ? JSON.parse(text) : null;

  if (!res.ok) {
    const err = new Error(data?.message || `HTTP ${res.status}`);
    err.status = res.status;
    err.body = data;
    throw err;
  }
  return data;
}

export const api = {
  get:   (p)    => request("GET",    p),
  post:  (p, b) => request("POST",   p, b),
  patch: (p, b) => request("PATCH",  p, b),
  del:   (p)    => request("DELETE", p),
};
