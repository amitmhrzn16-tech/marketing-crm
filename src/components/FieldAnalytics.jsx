import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";

const OUTCOME_LABELS = {
  interested:    "Interested",
  follow_up:     "Follow-up needed",
  closed:        "Closed / converted",
  not_available: "Not available",
  other:         "Other",
};

function monthStart() {
  const d = new Date();
  return new Date(d.getFullYear(), d.getMonth(), 1).toISOString().slice(0, 10);
}
function today() {
  return new Date().toISOString().slice(0, 10);
}

/**
 * Admin dashboard panel: live field status + this month's field analytics
 * (visits, outcomes, duty hours) with links to the map and full reports.
 */
export function AdminFieldOpsPanel() {
  const [live, setLive]     = useState({ rows: [] });
  const [report, setReport] = useState({ rows: [], totals: {} });
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([
      api.get("/admin/tracking/live").catch(() => ({ rows: [] })),
      api.get(`/admin/reports/field/staff?from=${monthStart()}&to=${today()}`).catch(() => ({ rows: [], totals: {} })),
    ]).then(([l, r]) => {
      setLive(l);
      setReport(r);
      setLoading(false);
    });
  }, []);

  const rows    = live.rows ?? [];
  const onDuty  = rows.filter((r) => r.on_duty);
  const inVisit = rows.filter((r) => r.current_visit);
  const visitsToday = rows.reduce((n, r) => n + (r.today_visits ?? 0), 0);
  const t = report.totals ?? {};

  const outcomes = (report.rows ?? []).reduce((acc, r) => {
    for (const [k, v] of Object.entries(r.outcomes ?? {})) acc[k] = (acc[k] ?? 0) + v;
    return acc;
  }, {});

  const topField = [...(report.rows ?? [])]
    .sort((a, b) => (b.visits_total ?? 0) - (a.visits_total ?? 0))
    .filter((r) => r.visits_total > 0)
    .slice(0, 5);

  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 className="text-sm font-semibold text-slate-900 dark:text-slate-100">Field operations</h3>
          <p className="text-xs text-slate-500 dark:text-slate-500">Live status now · analytics for this month</p>
        </div>
        <div className="flex gap-3 text-xs">
          <Link to="/admin/map" className="text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">Live map →</Link>
          <Link to="/admin/field-reports" className="text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">Full report →</Link>
        </div>
      </div>

      <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <MiniStat label="On duty now" value={onDuty.length} loading={loading} accent="emerald" />
        <MiniStat label="In a visit now" value={inVisit.length} loading={loading} accent="amber" />
        <MiniStat label="Visits today" value={visitsToday} loading={loading} />
        <MiniStat label="Visits this month" value={t.visits_total} loading={loading} />
        <MiniStat label="Duty hours" value={t.duty_hours} loading={loading} />
        <MiniStat label="Distance (km)" value={t.distance_km} loading={loading} />
      </div>

      <div className="mt-4 grid gap-4 lg:grid-cols-2">
        {/* Outcome breakdown */}
        <div>
          <div className="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">
            Visit outcomes (this month)
          </div>
          {!loading && (t.visits_total ?? 0) === 0 && (
            <p className="text-sm text-slate-500 dark:text-slate-500">No visits recorded this month.</p>
          )}
          <div className="space-y-1.5">
            {Object.entries(OUTCOME_LABELS).map(([k, label]) => (
              <OutcomeBar key={k} label={label} count={outcomes[k] ?? 0} total={t.visits_total ?? 0} />
            ))}
          </div>
        </div>

        {/* Top field staff */}
        <div>
          <div className="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">
            Most active field staff
          </div>
          {!loading && topField.length === 0 && (
            <p className="text-sm text-slate-500 dark:text-slate-500">No field activity yet.</p>
          )}
          <div className="space-y-1.5">
            {topField.map((r) => (
              <Link
                key={r.id}
                to={`/admin/field-reports/staff/${r.id}`}
                className="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-sm hover:border-emerald-400 dark:border-slate-800 dark:bg-slate-950/40"
              >
                <span className="truncate font-medium text-slate-900 dark:text-slate-100">{r.name}</span>
                <span className="ml-2 whitespace-nowrap text-xs text-slate-500 dark:text-slate-400">
                  {r.visits_total} visits · {r.clients_visited} clients · {r.duty_hours} h
                </span>
              </Link>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}

/**
 * Staff dashboard panel: the user's own field stats for this month,
 * linking to the Field Work screen.
 */
export function MyFieldPanel({ basePath = "/sales_marketing" }) {
  const [duty, setDuty]   = useState(null);
  const [stats, setStats] = useState(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([
      api.get("/duty/current").catch(() => null),
      api.get(`/my/field-report?from=${monthStart()}&to=${today()}`).catch(() => null),
    ]).then(([d, r]) => {
      setDuty(d);
      setStats(r?.summary ?? null);
      setLoading(false);
    });
  }, []);

  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 className="text-sm font-semibold text-slate-900 dark:text-slate-100">
            My field work
            {duty?.on_duty && (
              <span className="ml-2 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                on duty
              </span>
            )}
          </h3>
          <p className="text-xs text-slate-500 dark:text-slate-500">This month</p>
        </div>
        <Link to={`${basePath}/field`} className="text-xs text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">
          Open Field Work →
        </Link>
      </div>
      <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <MiniStat label="Visits today" value={duty?.today_visits} loading={loading} />
        <MiniStat label="Visits" value={stats?.visits_total} loading={loading} />
        <MiniStat label="Completed" value={stats?.visits_completed} loading={loading} accent="emerald" />
        <MiniStat label="Clients visited" value={stats?.clients_visited} loading={loading} />
        <MiniStat label="Duty hours" value={stats?.duty_hours} loading={loading} />
        <MiniStat label="Distance (km)" value={stats?.distance_km} loading={loading} />
      </div>
    </div>
  );
}

function MiniStat({ label, value, loading, accent }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
    accent === "amber"   ? "text-amber-600 dark:text-amber-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-lg bg-slate-50 px-3 py-2.5 dark:bg-slate-950/50">
      <div className="text-[10px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={`mt-0.5 text-lg font-semibold ${color}`}>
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
