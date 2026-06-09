import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";

export default function RetentionReport() {
  const [data, setData]       = useState({ rows: [], totals: { revenue: 0, retention_cost: 0, profit: 0 } });
  const [from, setFrom]       = useState("");
  const [to,   setTo]         = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");

  useEffect(() => { load(); /* eslint-disable-next-line */ }, [from, to]);

  async function load() {
    setLoading(true); setError("");
    try {
      const params = new URLSearchParams();
      if (from) params.set("from", from);
      if (to)   params.set("to",   to);
      setData(await api.get(`/admin/reports/retention?${params}`));
    } catch (e) { setError(e.message); }
    finally { setLoading(false); }
  }

  const t = data.totals;
  const marginPct = t.revenue > 0 ? ((t.profit / t.revenue) * 100).toFixed(1) : "0.0";

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Retention Cost vs. Revenue</h2>
          <p className="text-sm text-slate-600 dark:text-slate-400">Per-client breakdown of ad/gift spend against logistics revenue.</p>
        </div>
        <div className="flex items-center gap-2">
          <input type="date" value={from} onChange={(e) => setFrom(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" />
          <span className="text-slate-500 dark:text-slate-500">→</span>
          <input type="date" value={to} onChange={(e) => setTo(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" />
        </div>
      </header>

      <section className="grid gap-4 md:grid-cols-4">
        <Kpi label="Revenue"        value={fmtNpr(t.revenue)} />
        <Kpi label="Retention cost" value={fmtNpr(t.retention_cost)} accent="amber" />
        <Kpi label="Profit"         value={fmtNpr(t.profit)} accent={t.profit >= 0 ? "emerald" : "rose"} />
        <Kpi label="Overall margin" value={`${marginPct}%`} accent={t.profit >= 0 ? "emerald" : "rose"} />
      </section>

      {error   && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}
      {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <Th>Client</Th><Th>Status</Th><Th>Parcels</Th><Th>Revenue</Th>
              <Th>Retention cost</Th><Th>Profit</Th><Th>Margin</Th>
            </tr>
          </thead>
          <tbody>
            {data.rows.map((r) => (
              <tr key={r.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <Td className="font-medium text-slate-900 dark:text-slate-100">{r.name}</Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.status}</Td>
                <Td>{r.parcels}</Td>
                <Td>{fmtNpr(r.revenue)}</Td>
                <Td>{fmtNpr(r.retention_cost)}</Td>
                <Td className={r.profit >= 0 ? "text-emerald-600 dark:text-emerald-400" : "text-rose-600 dark:text-rose-400"}>{fmtNpr(r.profit)}</Td>
                <Td className={r.profit_margin >= 0 ? "text-emerald-600 dark:text-emerald-400" : "text-rose-600 dark:text-rose-400"}>{r.profit_margin}%</Td>
              </tr>
            ))}
            {data.rows.length === 0 && !loading && (
              <tr><td colSpan={7} className="px-4 py-8 text-center text-slate-500 dark:text-slate-500">No data in this range.</td></tr>
            )}
          </tbody>
        </table>
        </div>
      </div>
    </div>
  );
}

function Th({ children }) { return <th className="px-4 py-2 text-left font-medium">{children}</th>; }
function Td({ children, className = "" }) { return <td className={`px-4 py-3 text-slate-900 dark:text-slate-100 ${className}`}>{children}</td>; }

function Kpi({ label, value, accent }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
    accent === "rose"    ? "text-rose-600 dark:text-rose-400" :
    accent === "amber"   ? "text-amber-600 dark:text-amber-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={`mt-1 text-2xl font-semibold ${color}`}>{value}</div>
    </div>
  );
}
