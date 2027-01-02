const BASE = import.meta.env.VITE_API_URL ?? "/api";

async function request(method, path, body) {
  const token   = localStorage.getItem("crm_token");
  const isForm  = body instanceof FormData;
  const isRaw   = body instanceof Blob; // a piece of a file

  const headers = {
    Accept: "application/json",
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  };
  // Let the browser set the multipart boundary header for FormData.
  if (!isForm) headers["Content-Type"] = isRaw ? "application/octet-stream" : "application/json";

  const res = await fetch(`${BASE}${path}`, {
    method,
    headers,
    body: isForm || isRaw ? body : (body ? JSON.stringify(body) : undefined),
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

// Raw authenticated fetch for binary responses (photos, report exports),
// since <img src> / <a href> can't carry the bearer token.
async function blob(path) {
  const token = localStorage.getItem("crm_token");
  const res = await fetch(`${BASE}${path}`, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!res.ok) {
    const err = new Error(`HTTP ${res.status}`);
    err.status = res.status;
    throw err;
  }
  return res.blob();
}

async function download(path, filename) {
  const b = await blob(path);
  const url = URL.createObjectURL(b);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

export const api = {
  // A signed address from the server, for a <video> or a download link.
  at: (signed) => BASE + signed.replace(/^\/api/, ""),
  get:   (p)    => request("GET",    p),
  post:  (p, b) => request("POST",   p, b),
  patch: (p, b) => request("PATCH",  p, b),
  put:   (p, b) => request("PUT",    p, b),
  del:   (p)    => request("DELETE", p),
  blob,
  download,
};
