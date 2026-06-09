import { useEffect, useRef, useState } from "react";
import { api } from "../lib/api";

const SOURCES = [
  { value: "instagram", label: "Instagram" },
  { value: "tiktok",    label: "TikTok" },
  { value: "facebook",  label: "Facebook" },
  { value: "maps",      label: "Google Maps" },
  { value: "linkedin",  label: "LinkedIn" },
];

/**
 * Admin quick-launch scraper dialog. Posts to /api/scrape which dispatches
 * ScrapeLeadsJob; the job uses the configured provider (Apify by default)
 * and ingests results into the leads table via ScraperService::ingest().
 *
 * Newly-ingested leads will fire the marketing-channel `lead.created` Slack
 * event for each unique row (after de-duplication on email/phone).
 */
export default function AdminScraperDialog({ onClose }) {
  const [source, setSource]     = useState("maps");
  const [keyword, setKeyword]   = useState("");
  const [location, setLocation] = useState("");
  const [runs, setRuns]         = useState([]);
  const [busy, setBusy]         = useState(false);
  const [err, setErr]           = useState("");

  async function dispatch(e) {
    e.preventDefault();
    setBusy(true); setErr("");
    try {
      const trimmedLoc = location.trim();
      const payload = { source, keyword: keyword.trim(), ...(trimmedLoc ? { location: trimmedLoc } : {}) };
      const res = await api.post("/scrape", payload);
      setRuns((prev) => [
        {
          id: res.job_id, source, keyword: keyword.trim(), location: trimmedLoc,
          status: res.status, dispatchedAt: new Date().toISOString(),
          started_at: null, finished_at: null,
          created_leads: 0, duplicate_leads: 0, skipped_leads: 0,
        },
        ...prev,
      ]);
      setKeyword("");
    } catch (e) {
      setErr(e.body?.message ?? e.message);
    } finally {
      setBusy(false);
    }
  }

  const [, setTick] = useState(0);
  useEffect(() => {
    const t = setInterval(() => setTick((n) => n + 1), 1000);
    return () => clearInterval(t);
  }, []);

  const pollRef = useRef(null);
  useEffect(() => {
    const pendingIds = runs.filter((r) => r.status === "queued" || r.status === "running").map((r) => r.id);
    if (!pendingIds.length) return;
    pollRef.current = setInterval(async () => {
      try {
        const { jobs } = await api.get(`/scrape/jobs?ids=${pendingIds.join(",")}`);
        if (!jobs?.length) return;
        setRuns((prev) => prev.map((r) => {
          const j = jobs.find((x) => x.job_id === r.id);
          return j ? { ...r, ...j } : r;
        }));
      } catch (_) {}
    }, 2000);
    return () => clearInterval(pollRef.current);
  }, [runs.map((r) => r.id + r.status).join("|")]);

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] backdrop-blur-sm">
      <div className="w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk">
        <header className="flex items-start justify-between">
          <div>
            <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Run scraper</h3>
            <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
              Dispatches a background job. New leads land in <strong>/admin/leads</strong> and trigger the
              <code className="ml-1 rounded bg-slate-100 px-1 dark:bg-slate-800">lead.created</code> Slack event on the marketing channel.
            </p>
          </div>
          <button onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </header>

        <form onSubmit={dispatch} className="space-y-3">
          <div className="grid gap-3 sm:grid-cols-[180px_1fr]">
            <label className="block">
              <span className="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Source</span>
              <select value={source} onChange={(e) => setSource(e.target.value)} className={inputCls}>
                {SOURCES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
              </select>
            </label>
            <label className="block">
              <span className="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Keyword</span>
              <input required value={keyword} onChange={(e) => setKeyword(e.target.value)}
                placeholder="e.g. clothing boutique"
                className={inputCls} />
            </label>
          </div>
          <label className="block">
            <span className="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">
              Location <span className="text-slate-400">(optional — restricts search to this area)</span>
            </span>
            <input value={location} onChange={(e) => setLocation(e.target.value)}
              placeholder="e.g. Kathmandu, Nepal"
              className={inputCls} />
          </label>

          {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}

          <div className="flex justify-end gap-2 pt-1">
            <button type="button" onClick={onClose}
              className="rounded-md bg-slate-100 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200">
              Close
            </button>
            <button disabled={busy}
              className="rounded-md bg-emerald-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
              {busy ? "Dispatching…" : "Dispatch scrape"}
            </button>
          </div>
        </form>

        {runs.length > 0 && (
          <section>
            <div className="mb-2 text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
              Dispatched in this session
            </div>
            <ul className="space-y-1.5">
              {runs.map((r) => <DialogRunRow key={r.id} r={r} />)}
            </ul>
          </section>
        )}
      </div>
    </div>
  );
}

const inputCls =
  "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100";

function DialogRunRow({ r }) {
  const startMs   = r.started_at ? Date.parse(r.started_at) : null;
  const finishMs  = r.finished_at ? Date.parse(r.finished_at) : null;
  const elapsedMs = startMs ? (finishMs ?? Date.now()) - startMs : null;
  const pillMap = {
    queued:  "bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200",
    running: "bg-amber-100 text-amber-800 dark:bg-amber-700/30 dark:text-amber-200",
    done:    "bg-emerald-100 text-emerald-800 dark:bg-emerald-700/30 dark:text-emerald-200",
    failed:  "bg-rose-100 text-rose-800 dark:bg-rose-800/40 dark:text-rose-200",
  };
  const fmtClock = (iso) => iso ? new Date(iso).toLocaleTimeString() : "—";
  const fmtDur = (ms) => {
    if (ms < 1000) return `${ms}ms`;
    const s = Math.floor(ms / 1000);
    if (s < 60) return `${s}s`;
    return `${Math.floor(s / 60)}m ${s % 60}s`;
  };
  return (
    <li className="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs dark:border-slate-800 dark:bg-slate-950/40">
      <div className="flex items-center justify-between gap-2">
        <span className="min-w-0 truncate">
          <span className="capitalize text-slate-700 dark:text-slate-300">{r.source}</span>
          <span className="text-slate-400"> — </span>
          <span className="text-slate-600 dark:text-slate-400">"{r.keyword}"</span>
          {r.location && <span className="ml-1 text-slate-500">@ {r.location}</span>}
        </span>
        <span className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide ${pillMap[r.status] ?? pillMap.queued}`}>
          {r.status}
        </span>
      </div>
      <div className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-[10px] text-slate-500">
        <span>Dispatched {fmtClock(r.dispatchedAt)}</span>
        {r.started_at  && <span>Started {fmtClock(r.started_at)}</span>}
        {r.finished_at && <span>Finished {fmtClock(r.finished_at)}</span>}
        {elapsedMs != null && <span>Duration {fmtDur(elapsedMs)}</span>}
        {r.status === "done" && (
          <span className="text-emerald-700 dark:text-emerald-400">
            +{r.created_leads} new · {r.duplicate_leads} dup · {r.skipped_leads} skipped
          </span>
        )}
        {r.status === "failed" && r.error && <span className="text-rose-600">{r.error}</span>}
        <code className="text-slate-400">{r.id.slice(0, 8)}</code>
      </div>
    </li>
  );
}
