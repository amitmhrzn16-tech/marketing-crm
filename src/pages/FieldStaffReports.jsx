import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";

function defaultRange() {
  const to = new Date();
  const from = new Date();
  from.setDate(from.getDate() - 29);
  return { from: from.toISOString().slice(0, 10), to: to.toISOString().slice(0, 10) };
}

export default function FieldStaffReports() {
  const [range, setRange]     = useState(defaultRange());
  const [data, setData]       = useState({ rows: [], totals: {} });
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");
  const [exporting, setExporting] = useState("");

  const qs = `?from=${range.from}&to=${range.to}`;

  const load = useCallback(() => {
    setLoading(true);
    api.get(`/admin/reports/field/staff${qs}`)
      .then(setData)
      .catch((e) => setError(e.message))
      .finally(() => setLoading(false));
  }, [qs]);

  useEffect(load, [load]);

  const doExport = async (format) => {
    setExporting(format);
    try {
      await api.download(
        `/admin/reports/field/staff/export${qs}&format=${format}`,
        `staff-report-${range.from}-${range.to}.${format}`
      );
    } catch (e) {
      setError(e.message);
    } finally {
      setExporting("");
    }
  };

  const t = data.totals ?? {};

  return (
    <div className="space-y-6 p-4 sm:p-6">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Staff field reports</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            Clients handled, visits, duty hours and distance per staff member.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <DateInput value={range.from} onChange={(v) => setRange((r) => ({ ...r, from: v }))} />
          <span className="text-sm text-slate-500">to</span>
          <DateInput value={range.to} onChange={(v) => setRange((r) => ({ ...r, to: v }))} />
          <button
            onClick={() => doExport("xlsx")}
            disabled={!!exporting}
            className="rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
          >
            {exporting === "xlsx" ? "Exporting…" : "Excel"}
          </button>
          <button
            onClick={() => doExport("pdf")}
            disabled={!!exporting}
            className="rounded-md bg-slate-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
          >
            {exporting === "pdf" ? "Exporting…" : "PDF"}
          </button>
        </div>
      </header>

      {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

      <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <Kpi label="Field staff" value={t.staff ?? 0} loading={loading} />
        <Kpi label="Visits" value={t.visits_total ?? 0} loading={loading} />
        <Kpi label="Completed" value={t.visits_completed ?? 0} loading={loading} accent="emerald" />
        <Kpi label="Duty hours" value={t.duty_hours ?? 0} loading={loading} />
        <Kpi label="Distance (km)" value={t.distance_km ?? 0} loading={loading} />
      </section>

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <Th>Staff</Th><Th>Assigned</Th><Th>Visited</Th><Th>Visits</Th><Th>Completed</Th>
              <Th>Interested</Th><Th>Follow-up</Th><Th>Closed</Th><Th>N/A</Th>
              <Th>Duty hrs</Th><Th>Km</Th><Th></Th>
            </tr>
          </thead>
          <tbody>
            {loading && <tr><td colSpan={12} className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">Loading…</td></tr>}
            {!loading && (data.rows ?? []).length === 0 && (
              <tr><td colSpan={12} className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">No field staff yet.</td></tr>
            )}
            {!loading && (data.rows ?? []).map((r) => (
              <tr key={r.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <Td>
                  <div className="font-medium text-slate-900 dark:text-slate-100">{r.name}</div>
                  <div className="text-xs text-slate-500 dark:text-slate-500">{r.email}</div>
                </Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.clients_assigned}</Td>
                <Td className="text-slate-900 dark:text-slate-100">{r.clients_visited}</Td>
                <Td className="text-slate-900 dark:text-slate-100">{r.visits_total}</Td>
                <Td className="text-emerald-700 dark:text-emerald-300">{r.visits_completed}</Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.outcomes.interested}</Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.outcomes.follow_up}</Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.outcomes.closed}</Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.outcomes.not_available}</Td>
                <Td className="tabular-nums text-slate-900 dark:text-slate-100">{r.duty_hours}</Td>
                <Td className="tabular-nums text-slate-600 dark:text-slate-400">{r.distance_km}</Td>
                <Td>
                  <Link
                    to={`/admin/field-reports/staff/${r.id}?from=${range.from}&to=${range.to}`}
                    className="text-sm font-medium text-emerald-600 hover:underline dark:text-emerald-400"
                  >
                    Detail →
                  </Link>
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

function DateInput({ value, onChange }) {
  return (
    <input
      type="date"
      value={value}
      onChange={(e) => onChange(e.target.value)}
      className="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
    />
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
        {loading ? <span className="inline-block h-6 w-16 animate-pulse rounded bg-slate-200 dark:bg-slate-800" /> : value}
      </div>
    </div>
  );
}

function Th({ children }) { return <th className="px-4 py-2 text-left font-medium">{children}</th>; }
function Td({ children, className = "" }) { return <td className={`px-4 py-3 align-top ${className}`}>{children}</td>; }
