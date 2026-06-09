import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";

export default function Reports() {
  const [data, setData]       = useState({ rows: [], totals: {} });
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");

  useEffect(() => {
    api.get("/admin/reports/users")
      .then(setData)
      .catch((e) => setError(e.message))
      .finally(() => setLoading(false));
  }, []);

  const t = data.totals ?? {};

  return (
    <div className="space-y-6 p-4 sm:p-6">
      <header>
        <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">User performance</h2>
        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
          Per-user client counts, revenue (NPR), and monthly target progress.
        </p>
      </header>

      {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

      <section className="grid gap-4 md:grid-cols-4">
        <Kpi label="Team members" value={t.users ?? 0} loading={loading} />
        <Kpi label="Clients total" value={t.clients_total ?? 0} loading={loading} />
        <Kpi label="Clients added" value={t.clients_added ?? 0} loading={loading} accent="emerald" />
        <Kpi label="Revenue" value={fmtNpr(t.revenue_npr)} loading={loading} accent="emerald" />
      </section>

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <Th>User</Th><Th>Role</Th><Th>Clients</Th><Th>New</Th><Th>In-Progress</Th><Th>Added</Th>
              <Th>Revenue</Th><Th>Target</Th><Th>Progress</Th>
            </tr>
          </thead>
          <tbody>
            {loading && <tr><td colSpan={9} className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">Loading…</td></tr>}
            {!loading && (data.rows ?? []).length === 0 && (
              <tr><td colSpan={9} className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">No users yet.</td></tr>
            )}
            {(data.rows ?? []).map((r) => (
              <tr key={r.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <Td>
                  <div className="font-medium text-slate-900 dark:text-slate-100">{r.name}</div>
                  <div className="text-xs text-slate-500 dark:text-slate-500">{r.email}</div>
                </Td>
                <Td className="capitalize text-slate-600 dark:text-slate-400">{(r.role ?? "—").replace("_", " ")}</Td>
                <Td className="text-slate-900 dark:text-slate-100">{r.clients_total}</Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.clients_new}</Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.clients_inprog}</Td>
                <Td className="text-emerald-700 dark:text-emerald-300">{r.clients_added}</Td>
                <Td className="whitespace-nowrap text-slate-900 dark:text-slate-100">{fmtNpr(r.revenue_npr)}</Td>
                <Td className="whitespace-nowrap text-slate-600 dark:text-slate-400">{fmtNpr(r.monthly_target)}</Td>
                <Td className="w-48">
                  {r.progress_pct == null ? (
                    <span className="text-xs text-slate-500 dark:text-slate-500">no target</span>
                  ) : (
                    <Progress pct={r.progress_pct} />
                  )}
                </Td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      </div>
    </div>
  );
}

function Kpi({ label, value, loading, accent }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={`mt-1 text-2xl font-semibold ${color}`}>
        {loading ? <span className="inline-block h-6 w-24 animate-pulse rounded bg-slate-200 dark:bg-slate-800" /> : value}
      </div>
    </div>
  );
}

function Progress({ pct }) {
  const clamped = Math.max(0, Math.min(100, pct));
  const bar =
    pct >= 100 ? "bg-emerald-500" :
    pct >= 60  ? "bg-amber-500" :
                 "bg-rose-500";
  return (
    <div>
      <div className="h-1.5 w-full rounded-full bg-slate-200 dark:bg-slate-800">
        <div className={`h-full rounded-full ${bar}`} style={{ width: `${clamped}%` }} />
      </div>
      <div className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{pct.toFixed(1)}%</div>
    </div>
  );
}

function Th({ children }) { return <th className="px-4 py-2 text-left font-medium">{children}</th>; }
function Td({ children, className = "" }) { return <td className={`px-4 py-3 align-top ${className}`}>{children}</td>; }
