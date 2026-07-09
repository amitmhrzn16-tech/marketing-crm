import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { OutcomePill } from "./FieldStaffDetail.jsx";

function defaultRange() {
  const to = new Date();
  const from = new Date();
  from.setDate(from.getDate() - 29);
  return { from: from.toISOString().slice(0, 10), to: to.toISOString().slice(0, 10) };
}

export default function FieldClientReports() {
  const [range, setRange]     = useState(defaultRange());
  const [data, setData]       = useState({ rows: [], totals: {} });
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");
  const [exporting, setExporting] = useState("");

  const qs = `?from=${range.from}&to=${range.to}`;

  const load = useCallback(() => {
    setLoading(true);
    api.get(`/admin/reports/field/clients${qs}`)
      .then(setData)
      .catch((e) => setError(e.message))
      .finally(() => setLoading(false));
  }, [qs]);

  useEffect(load, [load]);

  const doExport = async (format) => {
    setExporting(format);
    try {
      await api.download(
        `/admin/reports/field/clients/export${qs}&format=${format}`,
        `client-report-${range.from}-${range.to}.${format}`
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
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Client visit reports</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            Which clients were visited, by whom, and what came of it.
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

      <section className="grid gap-4 sm:grid-cols-3">
        <Kpi label="Clients visited" value={t.clients ?? 0} loading={loading} />
        <Kpi label="Total visits" value={t.visits_total ?? 0} loading={loading} />
        <Kpi label="Completed visits" value={t.visits_completed ?? 0} loading={loading} accent="emerald" />
      </section>

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <Th>Client</Th><Th>Location</Th><Th>Assigned to</Th><Th>Visits</Th><Th>Completed</Th>
              <Th>Visited by</Th><Th>Last visit</Th><Th>Last outcome</Th><Th>Next follow-up</Th>
            </tr>
          </thead>
          <tbody>
            {loading && <tr><td colSpan={9} className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">Loading…</td></tr>}
            {!loading && (data.rows ?? []).length === 0 && (
              <tr><td colSpan={9} className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">No visits in this period.</td></tr>
            )}
            {!loading && (data.rows ?? []).map((r) => (
              <tr key={r.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <Td>
                  <Link to={`/admin/clients/${r.id}`} className="font-medium text-slate-900 hover:underline dark:text-slate-100">
                    {r.name}
                  </Link>
                  <div className="text-xs text-slate-500 dark:text-slate-500">{r.address}</div>
                </Td>
                <Td>
                  {r.latitude != null ? (
                    <a
                      href={`https://www.openstreetmap.org/?mlat=${r.latitude}&mlon=${r.longitude}#map=17/${r.latitude}/${r.longitude}`}
                      target="_blank"
                      rel="noreferrer"
                      className="whitespace-nowrap text-xs text-emerald-600 hover:underline dark:text-emerald-400"
                    >
                      {Number(r.latitude).toFixed(5)}, {Number(r.longitude).toFixed(5)}
                    </a>
                  ) : (
                    <span className="text-xs text-slate-400">not pinned</span>
                  )}
                </Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.assigned_to ?? "—"}</Td>
                <Td className="text-slate-900 dark:text-slate-100">{r.visits_total}</Td>
                <Td className="text-emerald-700 dark:text-emerald-300">{r.visits_completed}</Td>
                <Td className="text-slate-600 dark:text-slate-400">{r.visited_by}</Td>
                <Td className="whitespace-nowrap text-slate-600 dark:text-slate-400">
                  {new Date(r.last_visit_at).toLocaleDateString()}
                </Td>
                <Td>{r.last_outcome ? <OutcomePill outcome={r.last_outcome} /> : <span className="text-xs text-slate-400">—</span>}</Td>
                <Td className="whitespace-nowrap text-slate-600 dark:text-slate-400">
                  {r.next_follow_up_at ? new Date(r.next_follow_up_at).toLocaleDateString() : "—"}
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
