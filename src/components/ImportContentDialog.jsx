import { useRef, useState } from "react";

export default function ImportContentDialog({ onClose, onImported }) {
  const fileRef = useRef(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");
  const [res, setRes]   = useState(null);

  async function submit(e) {
    e.preventDefault();
    const f = fileRef.current?.files?.[0];
    if (!f) { setErr("Pick a .csv or .xlsx file first."); return; }
    setBusy(true); setErr(""); setRes(null);
    try {
      const fd = new FormData();
      fd.append("file", f);
      const token = localStorage.getItem("crm_token");
      const r = await fetch("/api/content/schedules/import", {
        method: "POST",
        headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
        body: fd,
      });
      const data = await r.json();
      if (!r.ok) throw new Error(data.message ?? "Import failed");
      setRes(data);
      onImported?.();
    } catch (e) { setErr(e.message); }
    finally     { setBusy(false); }
  }

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form onSubmit={submit} className="w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk">
        <div className="flex items-center justify-between">
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Bulk import content</h3>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </div>

        <div className="rounded-md border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600 dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-400">
          <div className="mb-1 font-semibold text-slate-900 dark:text-slate-100">Expected columns</div>
          <p>Required: <code>scheduled_date</code> (YYYY-MM-DD), <code>platform</code> (instagram/tiktok/facebook/youtube), <code>title</code></p>
          <p className="mt-1">Optional: scheduled_time (HH:MM), caption, hashtags <em>(comma/space-separated)</em>, post_url, notes, status <em>(planned / in_progress / scheduled / published / failed)</em></p>
          <p className="mt-1">Every row creates a schedule attributed to <strong>you</strong> with approval = pending.</p>
        </div>

        <input
          ref={fileRef}
          type="file"
          accept=".csv,.xlsx,.xls,.txt"
          className="block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-emerald-600 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-emerald-500 dark:text-slate-300"
        />

        {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}

        {res && (
          <div className="rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-700/40 dark:bg-emerald-900/20 dark:text-emerald-200">
            <div><strong>{res.created}</strong> created · <strong>{res.skipped}</strong> skipped · {res.total_rows} rows total</div>
            {res.errors?.length > 0 && (
              <div className="mt-1 text-xs">
                <div className="font-medium">First errors:</div>
                <ul className="ml-4 list-disc">{res.errors.slice(0, 5).map((e, i) => <li key={i}>{e}</li>)}</ul>
              </div>
            )}
          </div>
        )}

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose} className="rounded-md bg-slate-100 px-4 py-2 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
            {res ? "Done" : "Cancel"}
          </button>
          {!res && (
            <button disabled={busy} className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
              {busy ? "Importing…" : "Import"}
            </button>
          )}
        </div>
      </form>
    </div>
  );
}
