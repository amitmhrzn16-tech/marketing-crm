import { useEffect, useRef, useState } from "react";

const BASE = import.meta.env.VITE_API_URL ?? "/api";

export default function MediaVault() {
  const [items, setItems] = useState([]);
  const [kind, setKind]   = useState("");
  const [busy, setBusy]   = useState(false);
  const [error, setError] = useState("");
  const fileRef = useRef(null);

  useEffect(() => { load(); /* eslint-disable-next-line */ }, [kind]);

  async function load() {
    setError("");
    try {
      const token = localStorage.getItem("crm_token");
      const q = kind ? `?kind=${kind}` : "";
      const res = await fetch(`${BASE}/media${q}`, {
        headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.message ?? "Failed to load");
      setItems(data.data ?? []);
    } catch (e) { setError(e.message); }
  }

  async function upload(e) {
    const f = e.target.files?.[0];
    if (!f) return;
    setBusy(true); setError("");
    try {
      const fd = new FormData();
      fd.append("file", f);
      fd.append("title", f.name);
      const token = localStorage.getItem("crm_token");
      const res = await fetch(`${BASE}/media`, {
        method: "POST",
        headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
        body: fd,
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.message ?? "Upload failed");
      setItems((prev) => [data, ...prev]);
    } catch (e) { setError(e.message); }
    finally {
      setBusy(false);
      if (fileRef.current) fileRef.current.value = "";
    }
  }

  async function remove(id) {
    if (!confirm("Delete this file?")) return;
    try {
      const token = localStorage.getItem("crm_token");
      await fetch(`${BASE}/media/${id}`, {
        method: "DELETE",
        headers: { Authorization: `Bearer ${token}` },
      });
      setItems((prev) => prev.filter((m) => m.id !== id));
    } catch (e) { setError(e.message); }
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Media Vault</h2>
          <p className="text-sm text-slate-600 dark:text-slate-400">Raw videos, photos, PDFs. Uploads are private to your account.</p>
        </div>
        <div className="flex gap-2">
          <select
            value={kind}
            onChange={(e) => setKind(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            <option value="">All kinds</option>
            <option value="video">Videos</option>
            <option value="photo">Photos</option>
            <option value="pdf">PDFs</option>
            <option value="audio">Audio</option>
            <option value="other">Other</option>
          </select>
          <label className="cursor-pointer rounded-md bg-emerald-600 px-4 py-2 text-sm text-white hover:bg-emerald-500">
            {busy ? "Uploading…" : "Upload"}
            <input ref={fileRef} type="file" hidden disabled={busy} onChange={upload} />
          </label>
        </div>
      </header>

      {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

      <div className="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
        {items.map((m) => (
          <div key={m.id} className="rounded-xl border border-slate-200 bg-white p-3 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
            <div className="flex aspect-video items-center justify-center rounded-md bg-slate-100 text-xs uppercase text-slate-500 dark:bg-slate-950 dark:text-slate-600">
              {m.kind}
            </div>
            <div className="mt-2 truncate text-sm text-slate-900 dark:text-slate-100">{m.title ?? m.file_name}</div>
            <div className="mt-1 flex justify-between text-xs text-slate-500 dark:text-slate-500">
              <span>{formatBytes(m.size_bytes)}</span>
              <button onClick={() => remove(m.id)} className="text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">Delete</button>
            </div>
          </div>
        ))}
        {items.length === 0 && (
          <p className="col-span-full py-10 text-center text-sm text-slate-500 dark:text-slate-500">Nothing uploaded yet.</p>
        )}
      </div>
    </div>
  );
}

function formatBytes(n) {
  if (!n) return "0 B";
  const u = ["B", "KB", "MB", "GB"];
  let i = 0; let v = Number(n);
  while (v >= 1024 && i < u.length - 1) { v /= 1024; i++; }
  return `${v.toFixed(1)} ${u[i]}`;
}
