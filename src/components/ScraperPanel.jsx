import { useEffect, useRef, useState } from "react";
import { api } from "../lib/api";

const SOURCES = [
  { value: "tiktok",    label: "TikTok" },
  { value: "instagram", label: "Instagram" },
  { value: "facebook",  label: "Facebook" },
  { value: "maps",      label: "Google Maps" },
];

export default function ScraperPanel() {
  const [source, setSource]     = useState("instagram");
  const [keyword, setKeyword]   = useState("");
  const [location, setLocation] = useState("");
  const [runs, setRuns]         = useState([]);
  const [busy, setBusy]         = useState(false);
  const [error, setError]       = useState("");

  async function dispatch(e) {
    e.preventDefault();
    setBusy(true); setError("");
    try {
      const payload = { source, keyword, ...(location.trim() ? { location: location.trim() } : {}) };
      const res = await api.post("/scrape", payload);
      setRuns((prev) => [{
        id: res.job_id, source, keyword, location: location.trim(),
        status: res.status, dispatchedAt: new Date().toISOString(),
        started_at: null, finished_at: null,
        created_leads: 0, duplicate_leads: 0, skipped_leads: 0,
      }, ...prev]);
      setKeyword("");
    } catch (e) {
      setError(e.message);
    } finally {
      setBusy(false);
    }
  }

  // Live tick to refresh elapsed-time labels every second.
  const [, setTick] = useState(0);
  useEffect(() => {
    const t = setInterval(() => setTick((n) => n + 1), 1000);
    return () => clearInterval(t);
  }, []);

  // Poll backend for any run that's still queued/running.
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
    <div className="space-y-6 p-4 sm:p-6">
      <header>
        <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Apify Scraper</h2>
        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">Keyword-based scraping of TikTok, Instagram, Facebook, and Google Maps via Apify actors.</p>
      </header>

      <form onSubmit={dispatch} className="grid items-end gap-3 rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk md:grid-cols-[160px_1fr_220px_auto]">
        <label className="block">
          <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">Source</span>
          <select
            value={source}
            onChange={(e) => setSource(e.target.value)}
            className="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
          >
            {SOURCES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
          </select>
        </label>
        <label className="block">
          <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">Keyword</span>
          <input
            required
            value={keyword}
            onChange={(e) => setKeyword(e.target.value)}
            placeholder="e.g. handmade candles"
            className="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder:text-slate-600"
          />
        </label>
        <label className="block">
          <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">Location <span className="text-slate-400 normal-case">(optional)</span></span>
          <input
            value={location}
            onChange={(e) => setLocation(e.target.value)}
            placeholder="e.g. Kathmandu, Nepal"
            className="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder:text-slate-600"
          />
        </label>
        <button
          disabled={busy}
          className="rounded-md bg-emerald-600 px-4 py-2 text-sm text-white hover:bg-emerald-500 disabled:opacity-60"
        >
          {busy ? "Dispatching…" : "Dispatch scrape"}
        </button>
        {error && <p className="text-sm text-rose-600 dark:text-rose-400 md:col-span-4">{error}</p>}
      </form>

      <section>
        <h3 className="mb-2 text-sm font-medium text-slate-700 dark:text-slate-300">Recent runs (this session)</h3>
        <div className="space-y-1.5">
          {runs.length === 0 && <p className="text-sm text-slate-500 dark:text-slate-500">No runs yet.</p>}
          {runs.map((r) => <RunRow key={r.id} r={r} />)}
        </div>
      </section>
    </div>
  );
}

function RunRow({ r }) {
  const startMs   = r.started_at ? Date.parse(r.started_at) : null;
  const finishMs  = r.finished_at ? Date.parse(r.finished_at) : null;
  const elapsedMs = startMs ? (finishMs ?? Date.now()) - startMs : null;

  return (
    <div className="rounded-md border border-slate-200 bg-white px-4 py-2 text-sm shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="flex items-center justify-between gap-3">
        <span className="min-w-0 truncate">
          <span className="capitalize text-slate-700 dark:text-slate-300">{r.source}</span>
          <span className="text-slate-400 dark:text-slate-500"> — </span>
          <span className="text-slate-600 dark:text-slate-400">"{r.keyword}"</span>
          {r.location && <span className="ml-1 text-slate-500 dark:text-slate-500">@ {r.location}</span>}
        </span>
        <StatusPill status={r.status} />
      </div>
      <div className="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-[11px] text-slate-500 dark:text-slate-500">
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
    </div>
  );
}

function StatusPill({ status }) {
  const map = {
    queued:  "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300",
    running: "bg-amber-100 text-amber-800 dark:bg-amber-700/30 dark:text-amber-200",
    done:    "bg-emerald-100 text-emerald-800 dark:bg-emerald-700/30 dark:text-emerald-200",
    failed:  "bg-rose-100 text-rose-800 dark:bg-rose-800/40 dark:text-rose-200",
  };
  return (
    <span className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide ${map[status] ?? map.queued}`}>
      {status}
    </span>
  );
}

function fmtClock(iso) {
  if (!iso) return "—";
  return new Date(iso).toLocaleTimeString();
}

function fmtDur(ms) {
  if (ms < 1000) return `${ms}ms`;
  const s = Math.floor(ms / 1000);
  if (s < 60) return `${s}s`;
  const m = Math.floor(s / 60);
  const rs = s % 60;
  return `${m}m ${rs}s`;
}
