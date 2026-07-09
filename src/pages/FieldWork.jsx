import { useCallback, useEffect, useRef, useState } from "react";
import { api } from "../lib/api";
import { getPosition, ensureDutyTracking, stopDutyTracking } from "../lib/geo";
import AuthImage from "../components/AuthImage.jsx";
import { OutcomePill } from "./FieldStaffDetail.jsx";

const OUTCOMES = [
  { value: "interested",    label: "Interested" },
  { value: "follow_up",     label: "Follow-up needed" },
  { value: "closed",        label: "Closed / converted" },
  { value: "not_available", label: "Not available" },
  { value: "other",         label: "Other" },
];

function defaultRange() {
  const to = new Date();
  const from = new Date();
  from.setDate(from.getDate() - 29);
  return { from: from.toISOString().slice(0, 10), to: to.toISOString().slice(0, 10) };
}

export default function FieldWork() {
  const [duty, setDuty]         = useState(null);   // /duty/current payload
  const [visit, setVisit]       = useState(null);   // open visit
  const [history, setHistory]   = useState([]);
  const [stats, setStats]       = useState(null);   // /my/field-report summary
  const [range, setRange]       = useState(defaultRange());
  const [outcome, setOutcome]   = useState("");     // history filter
  const [statsLoading, setStatsLoading] = useState(true);
  const [error, setError]       = useState("");
  const [busy, setBusy]         = useState("");

  const loadStatus = useCallback(() => {
    Promise.all([
      api.get("/duty/current").catch(() => null),
      api.get("/visits/active").catch(() => ({ visit: null })),
    ]).then(([d, a]) => {
      setDuty(d);
      setVisit(a?.visit ?? null);
      // App relaunch while still on duty server-side → resume the tracker.
      if (d?.on_duty) ensureDutyTracking().catch(() => {});
    });
  }, []);

  const loadHistory = useCallback(() => {
    const qs = `?from=${range.from}&to=${range.to}`;
    setStatsLoading(true);
    Promise.all([
      api.get(`/visits/mine${qs}${outcome ? `&outcome=${outcome}` : ""}`).catch(() => ({ data: [] })),
      api.get(`/my/field-report${qs}`).catch(() => null),
    ]).then(([mine, report]) => {
      setHistory(mine?.data ?? []);
      setStats(report?.summary ?? null);
      setStatsLoading(false);
    });
  }, [range.from, range.to, outcome]);

  const load = useCallback(() => {
    loadStatus();
    loadHistory();
  }, [loadStatus, loadHistory]);

  useEffect(loadStatus, [loadStatus]);
  useEffect(loadHistory, [loadHistory]);

  const run = async (label, fn) => {
    setBusy(label);
    setError("");
    try {
      await fn();
      load();
    } catch (e) {
      setError(e.body?.message || e.message);
    } finally {
      setBusy("");
    }
  };

  const startDuty = () => run("duty", async () => {
    const pos = await getPosition();
    await api.post("/duty/start", pos);
    await ensureDutyTracking();
  });

  const endDuty = () => run("duty", async () => {
    let pos = {};
    try { pos = await getPosition(); } catch { /* end anyway */ }
    await stopDutyTracking();
    await api.post("/duty/end", pos);
  });

  return (
    <div className="mx-auto max-w-2xl space-y-6 p-4 sm:p-6">
      <header>
        <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Field work</h2>
        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
          Duty tracking, client check-ins and your visit history.
        </p>
      </header>

      {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

      {/* Duty card */}
      <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="flex items-center justify-between gap-4">
          <div>
            <div className="flex items-center gap-2">
              <span className={"h-2.5 w-2.5 rounded-full " + (duty?.on_duty ? "bg-emerald-500" : "bg-slate-400")} />
              <span className="font-semibold text-slate-900 dark:text-slate-100">
                {duty == null ? "…" : duty.on_duty ? "On duty" : "Off duty"}
              </span>
            </div>
            <div className="mt-1 text-sm text-slate-600 dark:text-slate-400">
              Today: {duty?.today_visits ?? 0} visits · {((duty?.today_duty_seconds ?? 0) / 3600).toFixed(1)} h on duty
            </div>
            {duty?.on_duty && (
              <div className="mt-0.5 text-xs text-slate-500 dark:text-slate-500">
                Location is being recorded while you're on duty.
              </div>
            )}
          </div>
          <button
            onClick={duty?.on_duty ? endDuty : startDuty}
            disabled={busy === "duty" || duty == null}
            className={
              "rounded-lg px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50 " +
              (duty?.on_duty ? "bg-rose-600 hover:bg-rose-700" : "bg-emerald-600 hover:bg-emerald-700")
            }
          >
            {busy === "duty" ? "…" : duty?.on_duty ? "End duty" : "Start duty"}
          </button>
        </div>
      </div>

      {/* Active visit or check-in */}
      {visit ? (
        <ActiveVisit visit={visit} run={run} busy={busy} />
      ) : (
        <CheckIn run={run} busy={busy} onDuty={!!duty?.on_duty} />
      )}

      {/* My analytics */}
      <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="text-sm font-semibold text-slate-900 dark:text-slate-100">My field analytics</div>
          <div className="flex items-center gap-2">
            <DateInput value={range.from} onChange={(v) => setRange((r) => ({ ...r, from: v }))} />
            <span className="text-xs text-slate-500">to</span>
            <DateInput value={range.to} onChange={(v) => setRange((r) => ({ ...r, to: v }))} />
          </div>
        </div>

        <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
          <Stat label="Visits" value={stats?.visits_total} loading={statsLoading} />
          <Stat label="Completed" value={stats?.visits_completed} loading={statsLoading} accent />
          <Stat label="Clients visited" value={stats?.clients_visited} loading={statsLoading} />
          <Stat label="Follow-ups set" value={stats?.follow_ups_set} loading={statsLoading} />
          <Stat label="Duty hours" value={stats?.duty_hours} loading={statsLoading} />
          <Stat label="Distance (km)" value={stats?.distance_km} loading={statsLoading} />
        </div>

        {stats && stats.visits_total > 0 && (
          <div className="mt-4 space-y-1.5">
            {OUTCOMES.map((o) => (
              <OutcomeBar
                key={o.value}
                label={o.label}
                count={stats.outcomes?.[o.value] ?? 0}
                total={stats.visits_total}
              />
            ))}
          </div>
        )}
      </div>

      {/* History */}
      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
          <div className="text-sm font-semibold text-slate-900 dark:text-slate-100">
            My visits ({history.length})
          </div>
          <select
            value={outcome}
            onChange={(e) => setOutcome(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
          >
            <option value="">All outcomes</option>
            <option value="open">In progress</option>
            {OUTCOMES.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        </div>
        {history.length === 0 && (
          <p className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">No visits match this filter.</p>
        )}
        <div className="divide-y divide-slate-100 dark:divide-slate-800/60">
          {history.map((v) => (
            <div key={v.id} className="px-4 py-3">
              <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span className="font-medium text-slate-900 dark:text-slate-100">{v.client?.name}</span>
                {v.outcome
                  ? <OutcomePill outcome={v.outcome} />
                  : <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">in progress</span>}
                <span className="ml-auto text-xs text-slate-500 dark:text-slate-500">
                  {new Date(v.checkin_at).toLocaleString()}
                </span>
              </div>
              {v.checkin_latitude != null && (
                <div className="mt-1 text-xs text-slate-500 dark:text-slate-500">
                  Checked in at{" "}
                  <a
                    href={`https://www.openstreetmap.org/?mlat=${v.checkin_latitude}&mlon=${v.checkin_longitude}#map=17/${v.checkin_latitude}/${v.checkin_longitude}`}
                    target="_blank"
                    rel="noreferrer"
                    className="text-emerald-600 hover:underline dark:text-emerald-400"
                  >
                    {Number(v.checkin_latitude).toFixed(5)}, {Number(v.checkin_longitude).toFixed(5)}
                  </a>
                </div>
              )}
              {v.notes && <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">{v.notes}</p>}
              {v.next_follow_up_at && (
                <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-500">
                  Follow-up: {new Date(v.next_follow_up_at).toLocaleDateString()}
                </p>
              )}
              {(v.photos ?? []).length > 0 && (
                <div className="mt-2 flex flex-wrap gap-2">
                  {v.photos.map((p) => (
                    <AuthImage
                      key={p.id}
                      path={`/visits/${v.id}/photos/${p.id}`}
                      alt={p.original_name}
                      className="h-16 w-16 rounded-lg object-cover"
                    />
                  ))}
                </div>
              )}
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ */

function DateInput({ value, onChange }) {
  return (
    <input
      type="date"
      value={value}
      onChange={(e) => onChange(e.target.value)}
      className="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
    />
  );
}

function Stat({ label, value, loading, accent }) {
  return (
    <div className="rounded-lg bg-slate-50 px-3 py-2.5 dark:bg-slate-950/50">
      <div className="text-[10px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={"mt-0.5 text-lg font-semibold " + (accent ? "text-emerald-600 dark:text-emerald-400" : "text-slate-900 dark:text-slate-100")}>
        {loading ? <span className="inline-block h-5 w-10 animate-pulse rounded bg-slate-200 dark:bg-slate-800" /> : (value ?? 0)}
      </div>
    </div>
  );
}

function OutcomeBar({ label, count, total }) {
  const pct = total > 0 ? Math.round((count / total) * 100) : 0;
  return (
    <div className="flex items-center gap-2 text-xs">
      <span className="w-32 shrink-0 text-slate-600 dark:text-slate-400">{label}</span>
      <div className="h-2 flex-1 rounded-full bg-slate-100 dark:bg-slate-800">
        <div className="h-full rounded-full bg-emerald-500" style={{ width: `${pct}%` }} />
      </div>
      <span className="w-10 shrink-0 text-right tabular-nums text-slate-600 dark:text-slate-400">{count}</span>
    </div>
  );
}

function CheckIn({ run, busy, onDuty }) {
  const [q, setQ]             = useState("");
  const [results, setResults] = useState([]);
  const [searching, setSearching] = useState(false);

  useEffect(() => {
    if (q.trim().length < 2) { setResults([]); return; }
    setSearching(true);
    const t = setTimeout(() => {
      api.get(`/clients?q=${encodeURIComponent(q.trim())}`)
        .then((d) => setResults((d.data ?? []).slice(0, 8)))
        .catch(() => setResults([]))
        .finally(() => setSearching(false));
    }, 300);
    return () => clearTimeout(t);
  }, [q]);

  const checkin = (client) => run("checkin", async () => {
    const pos = await getPosition();
    await api.post(`/clients/${client.id}/visits`, pos);
    setQ("");
    setResults([]);
  });

  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-sm font-semibold text-slate-900 dark:text-slate-100">Check in at a client</div>
      {!onDuty && (
        <p className="mt-1 text-xs text-amber-600 dark:text-amber-400">
          Tip: start duty first so your route is recorded.
        </p>
      )}
      <input
        value={q}
        onChange={(e) => setQ(e.target.value)}
        placeholder="Search client by name or phone…"
        className="mt-3 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
      />
      {searching && <p className="mt-2 text-xs text-slate-500 dark:text-slate-500">Searching…</p>}
      <div className="mt-2 divide-y divide-slate-100 dark:divide-slate-800/60">
        {results.map((c) => (
          <div key={c.id} className="flex items-center justify-between gap-3 py-2">
            <div className="min-w-0">
              <div className="truncate text-sm font-medium text-slate-900 dark:text-slate-100">{c.name}</div>
              <div className="truncate text-xs text-slate-500 dark:text-slate-500">{c.address || c.mobile}</div>
            </div>
            <button
              onClick={() => checkin(c)}
              disabled={busy === "checkin"}
              className="shrink-0 rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
            >
              {busy === "checkin" ? "…" : "Check in"}
            </button>
          </div>
        ))}
      </div>
    </div>
  );
}

function ActiveVisit({ visit, run, busy }) {
  const [notes, setNotes]       = useState(visit.notes ?? "");
  const [outcome, setOutcome]   = useState("");
  const [followUp, setFollowUp] = useState("");
  const fileRef = useRef(null);

  const elapsedMin = Math.max(1, Math.round((Date.now() - new Date(visit.checkin_at)) / 60000));

  const uploadPhoto = (file) => run("photo", async () => {
    const fd = new FormData();
    fd.append("file", file);
    await api.post(`/visits/${visit.id}/photos`, fd);
  });

  const checkout = () => run("checkout", async () => {
    if (!outcome) throw new Error("Pick an outcome before checking out.");
    let pos = {};
    try { pos = await getPosition(); } catch { /* checkout anyway */ }
    await api.post(`/visits/${visit.id}/checkout`, {
      ...pos,
      notes: notes || undefined,
      outcome,
      next_follow_up_at: followUp || undefined,
    });
  });

  return (
    <div className="rounded-xl border-2 border-emerald-500/60 bg-white p-5 shadow-card dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="flex items-center justify-between gap-3">
        <div>
          <div className="text-xs font-medium uppercase tracking-wide text-emerald-600 dark:text-emerald-400">
            Visit in progress · {elapsedMin} min
          </div>
          <div className="mt-0.5 text-lg font-semibold text-slate-900 dark:text-slate-100">{visit.client?.name}</div>
          <div className="text-xs text-slate-500 dark:text-slate-500">{visit.client?.address}</div>
        </div>
      </div>

      <textarea
        value={notes}
        onChange={(e) => setNotes(e.target.value)}
        rows={3}
        placeholder="Visit notes…"
        className="mt-4 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
      />

      {/* Photos */}
      <div className="mt-3">
        <div className="flex flex-wrap gap-2">
          {(visit.photos ?? []).map((p) => (
            <AuthImage
              key={p.id}
              path={`/visits/${visit.id}/photos/${p.id}`}
              alt={p.original_name}
              className="h-20 w-20 rounded-lg object-cover"
            />
          ))}
          <button
            onClick={() => fileRef.current?.click()}
            disabled={busy === "photo"}
            className="grid h-20 w-20 place-items-center rounded-lg border-2 border-dashed border-slate-300 text-2xl text-slate-400 hover:border-emerald-500 hover:text-emerald-500 disabled:opacity-50 dark:border-slate-700"
            aria-label="Add photo"
          >
            {busy === "photo" ? "…" : "+"}
          </button>
        </div>
        <input
          ref={fileRef}
          type="file"
          accept="image/*"
          capture="environment"
          className="hidden"
          onChange={(e) => {
            const f = e.target.files?.[0];
            if (f) uploadPhoto(f);
            e.target.value = "";
          }}
        />
      </div>

      {/* Checkout */}
      <div className="mt-4 grid gap-3 sm:grid-cols-2">
        <label className="text-sm text-slate-600 dark:text-slate-400">
          Outcome
          <select
            value={outcome}
            onChange={(e) => setOutcome(e.target.value)}
            className="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            <option value="">Select…</option>
            {OUTCOMES.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        </label>
        <label className="text-sm text-slate-600 dark:text-slate-400">
          Next follow-up (optional)
          <input
            type="date"
            value={followUp}
            min={new Date().toISOString().slice(0, 10)}
            onChange={(e) => setFollowUp(e.target.value)}
            className="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          />
        </label>
      </div>

      <button
        onClick={checkout}
        disabled={busy === "checkout" || !outcome}
        className="mt-4 w-full rounded-lg bg-emerald-600 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
      >
        {busy === "checkout" ? "Checking out…" : "Check out"}
      </button>
    </div>
  );
}
