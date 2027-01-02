import { useRef, useState } from "react";

export default function ImportLeadsDialog({ onClose, onImported }) {
  const fileRef = useRef(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");
  const [res, setRes]   = useState(null);
  const [found, setFound] = useState(true);

  async function submit(e) {
    e.preventDefault();
    const f = fileRef.current?.files?.[0];
    if (!f) { setErr("Pick a .csv or .xlsx file first."); return; }
    setBusy(true); setErr(""); setRes(null);
    try {
      const fd = new FormData();
      fd.append("file", f);
      if (found) fd.append("found", "1");
      const token = localStorage.getItem("crm_token");
      const r = await fetch("/api/leads/import", {
        method: "POST",
        headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
        body: fd,
      });
      const data = await r.json();
      if (!r.ok) throw new Error(data.message ?? "Import failed");
      setRes(data);
      onImported?.();
    } catch (e) {
      setErr(e.message);
    } finally {
      setBusy(false);
    }
  }

  async function downloadSample() {
    const token = localStorage.getItem("crm_token");
    const r = await fetch("/api/leads/import/sample", {
      headers: { Authorization: `Bearer ${token}` },
    });
    if (!r.ok) { setErr("Could not fetch sample file."); return; }
    const blob = await r.blob();
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = "leads-sample.csv";
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  }

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form onSubmit={submit} className="w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk">
        <div className="flex items-center justify-between">
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Bulk import leads</h3>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </div>

        <div className="rounded-md border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600 dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-400">
          <div className="mb-1 flex items-center justify-between gap-2">
            <span className="font-semibold text-slate-900 dark:text-slate-100">Expected columns (case-insensitive)</span>
            <button
              type="button"
              onClick={downloadSample}
              className="rounded-md border border-brand-300 bg-white px-2 py-1 text-[11px] font-medium text-brand-700 hover:bg-brand-50 dark:border-brand-700/50 dark:bg-slate-900 dark:text-brand-300 dark:hover:bg-brand-950/40"
            >
              ↓ Sample CSV
            </button>
          </div>
          <p>Required: <code>name</code>, <code>phone</code></p>
          <p className="mt-1">
            Optional: email, source <em>(tiktok/instagram/facebook/maps/manual)</em>, source_handle, profile_url, status <em>(new/contacted/qualified/converted/lost/dormant)</em>, notes, city, country, location_label, scrape_keyword
          </p>
          <p className="mt-1">Duplicates (by <code>email</code> when present, otherwise <code>phone</code>) are updated instead of inserted.</p>
        </div>

        <input
          ref={fileRef}
          type="file"
          accept=".csv,.xlsx,.xls,.txt"
          className="block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-brand-600 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-brand-500 dark:text-slate-300"
        />

        <label className="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
          <input type="checkbox" checked={found} onChange={(e) => setFound(e.target.checked)} className="mt-1" />
          <span>
            We found these shops; they did not contact us.
            <span className="block text-xs text-slate-500">No automatic message is sent, vendors are left out, and a phone number is not needed.</span>
          </span>
        </label>

        {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}

        {res && (
          <div className="rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-700/40 dark:bg-emerald-900/20 dark:text-emerald-200">
            <div><strong>{res.created}</strong> created · {res.already != null ? <><strong>{res.already}</strong> already here</> : <><strong>{res.updated}</strong> updated</>} · <strong>{res.skipped}</strong> skipped · {res.total_rows} rows total</div>
            {res.vendors?.length > 0 && (
              <details className="mt-1 text-xs">
                <summary className="cursor-pointer font-medium">{res.vendors.length} left out: vendors already</summary>
                <ul className="ml-4 max-h-40 list-disc overflow-y-auto">
                  {res.vendors.map((v, i) => <li key={i}>{v.name}: same {v.by} as {v.vendor}</li>)}
                </ul>
                <p className="mt-1">If one has only the same name and is another shop, add it by hand.</p>
              </details>
            )}
            {res.errors?.length > 0 && (
              <div className="mt-1 text-xs">
                <div className="font-medium">First errors:</div>
                <ul className="ml-4 list-disc">
                  {res.errors.slice(0, 5).map((e, i) => <li key={i}>{e}</li>)}
                </ul>
              </div>
            )}
          </div>
        )}

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose} className="rounded-md bg-slate-100 px-4 py-2 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
            {res ? "Done" : "Cancel"}
          </button>
          {!res && (
            <button disabled={busy} className="rounded-md bg-press px-4 py-2 text-sm font-medium text-onpress hover:bg-press-over disabled:opacity-60">
              {busy ? "Importing…" : "Import"}
            </button>
          )}
        </div>
      </form>
    </div>
  );
}
