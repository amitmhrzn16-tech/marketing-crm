import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";
import { useAuth } from "../context/AuthContext.jsx";
import ImportLeadsDialog from "./ImportLeadsDialog.jsx";
import FoundLeadsCheck from "./FoundLeadsCheck.jsx";

const PER_PAGE = 20;

const SOURCES = [
  { value: "",          label: "All platforms" },
  { value: "tiktok",    label: "TikTok" },
  { value: "instagram", label: "Instagram" },
  { value: "facebook",  label: "Facebook" },
  { value: "maps",      label: "Google Maps" },
  { value: "website",   label: "Website" },
  { value: "import",    label: "Import" },
];

const STATUSES = ["new", "contacted", "qualified", "converted", "lost", "dormant"];

export default function LeadList() {
  const [rows, setRows]       = useState([]);
  const [meta, setMeta]       = useState({ current_page: 1, last_page: 1, total: 0, from: 0, to: 0 });
  const [page, setPage]       = useState(1);
  const [status, setStatus]   = useState("");
  const [source, setSource]   = useState("");
  const [createdBy, setCreatedBy] = useState("");
  const [users, setUsers]     = useState([]);
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo]     = useState("");
  const [q, setQ]             = useState("");
  const [sort, setSort]       = useState("");
  const [vendors, setVendors] = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");
  const [showImport, setShowImport] = useState(false);
  const [showCheck, setShowCheck] = useState(false);
  const admin = useAuth().user?.role === "admin";
  const [picked, setPicked] = useState(() => new Set());
  const [said, setSaid] = useState("");
  const [busy, setBusy] = useState(false);

  // Reset to page 1 when filters change
  useEffect(() => { setPage(1); setPicked(new Set()); }, [status, source, createdBy, dateFrom, dateTo, q, sort, vendors]);

  useEffect(() => {
    api.get("/users/assignees").then(setUsers).catch(() => setUsers([]));
  }, []);

  useEffect(() => {
    const id = setTimeout(load, 200);
    return () => clearTimeout(id);
    // eslint-disable-next-line
  }, [status, source, createdBy, dateFrom, dateTo, q, sort, vendors, page]);

  function filters() {
    const given = { status, source, created_by: createdBy, date_from: dateFrom, date_to: dateTo, q, vendors };
    return new URLSearchParams(Object.entries(given).filter(([, v]) => v));
  }

  // A lead that became a vendor is kept.
  const here = rows.filter((l) => l.status !== "converted").map((l) => l.id);
  const allHere = here.length > 0 && here.every((id) => picked.has(id));
  function pick(ids, on) {
    setSaid("");
    setPicked((was) => { const next = new Set(was); ids.forEach((id) => (on ? next.add(id) : next.delete(id))); return next; });
  }

  async function pickAll() {
    setBusy(true); setError("");
    try { setPicked(new Set((await api.get(`/leads/ids?${filters()}`)).ids)); } catch (e) { setError(e.message); } finally { setBusy(false); }
  }

  async function remove(ids, words) {
    if (!window.confirm(`Delete ${words}? They leave the CRM for good, with their notes and history. A copy is kept on the server.`)) return;
    setBusy(true); setError(""); setSaid("");
    try {
      const r = await api.post("/leads/delete", { ids, count: ids.length });
      setSaid(`${r.deleted} deleted.`);
      pick(ids, false);
      setSaid(`${r.deleted} deleted.`);
      if (page > 1 && ids.length >= rows.length) setPage(1); else await load();
    } catch (e) { setError(e.message); } finally { setBusy(false); }
  }

  async function load() {
    setLoading(true); setError("");
    try {
      const params = filters();
      params.set("per_page", String(PER_PAGE));
      params.set("page", String(page));
      if (sort) params.set("sort", sort);
      const res = await api.get(`/leads?${params}`);
      setRows(res.data ?? []);
      setMeta({
        current_page: res.current_page ?? 1,
        last_page:    res.last_page ?? 1,
        total:        res.total ?? 0,
        from:         res.from ?? 0,
        to:           res.to ?? 0,
      });
    } catch (e) { setError(e.message); }
    finally { setLoading(false); }
  }

  function clearFilters() {
    setStatus(""); setSource(""); setCreatedBy(""); setDateFrom(""); setDateTo(""); setQ(""); setVendors("");
  }

  const hasFilters = status || source || createdBy || dateFrom || dateTo || q || vendors;

  return (
    <div className="space-y-4 p-4 sm:p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <div className="text-xs text-slate-500 dark:text-slate-500">
            {meta.total > 0 ? `Showing ${meta.from}–${meta.to} of ${meta.total}` : "No leads"}
          </div>
          <button
            onClick={() => setShowImport(true)}
            className="rounded-md border border-brand-300 bg-white px-3 py-1.5 text-sm font-medium text-brand-700 hover:bg-brand-50 dark:border-brand-700/50 dark:bg-slate-900 dark:text-brand-300 dark:hover:bg-brand-950/40"
          >
            Import CSV/XLSX
          </button>
          <button
            onClick={() => setShowCheck((x) => !x)}
            aria-expanded={showCheck}
            className="rounded-md border border-brand-300 bg-white px-3 py-1.5 text-sm font-medium text-brand-700 hover:bg-brand-50 dark:border-brand-700/50 dark:bg-slate-900 dark:text-brand-300 dark:hover:bg-brand-950/40"
          >
            Check found leads
          </button>
        </div>
      </div>

      {showCheck && <FoundLeadsCheck onClose={() => setShowCheck(false)} onFixed={load} />}

      {showImport && (
        <ImportLeadsDialog
          onClose={() => setShowImport(false)}
          onImported={() => load()}
        />
      )}

      <div className="flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900/40">
        <Field label="Search">
          <input
            placeholder="Name, email, phone, handle…"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            className="w-56 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-600"
          />
        </Field>
        <Field label="Platform">
          <select
            value={source}
            onChange={(e) => setSource(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            {SOURCES.map((s) => <option key={s.value || "all"} value={s.value}>{s.label}</option>)}
          </select>
        </Field>
        <Field label="Status">
          <select
            value={status}
            onChange={(e) => setStatus(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            <option value="">All statuses</option>
            {STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}
          </select>
        </Field>
        <Field label="Created by">
          <select
            value={createdBy}
            onChange={(e) => setCreatedBy(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            <option value="">All users</option>
            {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
          </select>
        </Field>
        <Field label="Order">
          <select
            value={sort}
            onChange={(e) => setSort(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            <option value="">Newest first</option>
            <option value="fit">Best fit first</option>
          </select>
        </Field>
        <Field label="Vendors">
          <select
            value={vendors}
            onChange={(e) => setVendors(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            <option value="">All leads</option>
            <option value="hide">Hide existing vendors</option>
            <option value="only">Only existing vendors</option>
          </select>
        </Field>
        <Field label="From">
          <input
            type="date"
            value={dateFrom}
            onChange={(e) => setDateFrom(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          />
        </Field>
        <Field label="To">
          <input
            type="date"
            value={dateTo}
            onChange={(e) => setDateTo(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          />
        </Field>
        {hasFilters && (
          <button
            onClick={clearFilters}
            className="self-end rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:border-rose-400 hover:text-rose-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-rose-500 dark:hover:text-rose-400"
          >
            Clear
          </button>
        )}
      </div>

      {admin && picked.size > 0 && (
        <div className="sticky top-0 z-10 flex flex-wrap items-center gap-3 rounded-xl border border-brand-300 bg-white p-3 text-sm dark:border-brand-700 dark:bg-slate-900">
          <strong>{picked.size} chosen</strong>
          {picked.size < meta.total && <button type="button" disabled={busy} onClick={pickAll} className="text-brand-600 hover:underline dark:text-brand-400">Choose all that match</button>}
          <button type="button" disabled={busy} onClick={() => setPicked(new Set())} className="text-brand-600 hover:underline dark:text-brand-400">Choose none</button>
          <button type="button" disabled={busy} onClick={() => remove([...picked], `${picked.size} ${picked.size === 1 ? "lead" : "leads"}`)} className="ml-auto rounded-md bg-rose-700 px-3 py-1.5 font-medium text-white hover:bg-rose-800 disabled:opacity-60">{busy ? "Working" : `Delete ${picked.size}`}</button>
        </div>
      )}
      {said    && <p role="status" className="text-sm text-emerald-700 dark:text-emerald-400">{said}</p>}
      {error   && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}
      {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              {admin && <Th><input type="checkbox" className="h-4 w-4" aria-label="Choose every lead on this page" checked={allHere} onChange={(e) => pick(here, e.target.checked)} /></Th>}
              <Th>Name</Th><Th>Fit</Th><Th>Status</Th><Th>Platform</Th><Th>Created by</Th><Th>Created</Th><Th>Parcels</Th><Th>Revenue</Th><Th>Margin</Th><Th></Th>
            </tr>
          </thead>
          <tbody>
            {rows.map((l) => {
              const margin = l.revenue_earned > 0
                ? (((l.revenue_earned - l.retention_cost) / l.revenue_earned) * 100).toFixed(1)
                : "0.0";
              return (
                <tr key={l.id} className="border-t border-slate-200 dark:border-slate-800/50">
                  {admin && <Td>{l.status !== "converted" && <input type="checkbox" className="h-4 w-4" aria-label={`Choose ${l.name}`} checked={picked.has(l.id)} onChange={(e) => pick([l.id], e.target.checked)} />}</Td>}
                  <Td>
                    <div className="font-medium text-slate-900 dark:text-slate-100">{l.name}</div>
                    <div className="text-xs text-slate-500 dark:text-slate-500">{l.email ?? l.phone ?? "—"}</div>
                    {l.vendor && <div className="mt-0.5 text-xs font-medium text-amber-700 dark:text-amber-400">{l.vendor.by === "name" ? "May be a vendor" : "Vendor already"}: {l.vendor.vendor} (same {l.vendor.by})</div>}
                  </Td>
                  <Td><Fit score={l.fit_score} known={l.fit_facts?.known} /></Td>
                  <Td><StatusPill value={l.status} /></Td>
                  <Td className="capitalize text-slate-600 dark:text-slate-400">{l.source ?? "—"}</Td>
                  <Td className="whitespace-nowrap text-slate-600 dark:text-slate-400">{l.creator?.name ?? "—"}</Td>
                  <Td className="whitespace-nowrap text-slate-500 dark:text-slate-500">
                    {l.created_at ? new Date(l.created_at).toLocaleDateString() : "—"}
                  </Td>
                  <Td>{l.total_parcels}</Td>
                  <Td>{fmtNpr(l.revenue_earned)}</Td>
                  <Td className={margin >= 0 ? "text-emerald-600 dark:text-emerald-400" : "text-rose-600 dark:text-rose-400"}>{margin}%</Td>
                  <Td>
                    <Link to={`../leads/${l.id}`} relative="path" className="text-brand-600 hover:text-brand-500 dark:text-brand-400 dark:hover:text-brand-300">
                      Open →
                    </Link>
                    {admin && l.status !== "converted" && <button type="button" disabled={busy} onClick={() => remove([l.id], `"${l.name}"`)} aria-label={`Delete ${l.name}`} className="ml-3 text-rose-700 hover:underline dark:text-rose-400">Delete</button>}
                  </Td>
                </tr>
              );
            })}
            {rows.length === 0 && !loading && (
              <tr><td colSpan={11} className="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-500">
                {hasFilters ? "No leads match these filters." : "No leads yet."}
              </td></tr>
            )}
          </tbody>
        </table>
        </div>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
        <span className="text-slate-500 dark:text-slate-500">
          Page {meta.current_page} of {Math.max(1, meta.last_page)}
        </span>
        <div className="flex gap-2">
          <button
            onClick={() => setPage(1)}
            disabled={page <= 1}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-slate-700 hover:border-brand-400 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-brand-500"
          >
            « First
          </button>
          <button
            onClick={() => setPage((p) => Math.max(1, p - 1))}
            disabled={page <= 1}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-slate-700 hover:border-brand-400 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-brand-500"
          >
            ‹ Prev
          </button>
          <button
            onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
            disabled={page >= meta.last_page}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-slate-700 hover:border-brand-400 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-brand-500"
          >
            Next ›
          </button>
          <button
            onClick={() => setPage(meta.last_page)}
            disabled={page >= meta.last_page}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-slate-700 hover:border-brand-400 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-brand-500"
          >
            Last »
          </button>
        </div>
      </div>
    </div>
  );
}

function Field({ label, children }) {
  return (
    <label className="block">
      <span className="block text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">{label}</span>
      <div className="mt-1">{children}</div>
    </label>
  );
}

function Th({ children }) { return <th className="px-4 py-2 text-left font-medium">{children}</th>; }
function Td({ children, className = "" }) { return <td className={`px-4 py-3 text-slate-900 dark:text-slate-100 ${className}`}>{children}</td>; }

function Fit({ score, known }) {
  if (score == null) return <span className="text-slate-400">—</span>;
  return (
    <span className="whitespace-nowrap" title={`${known ?? 0} of 4 things known: delivery, COD, size, phone`}>
      <strong>{score}</strong> <span className="text-xs text-slate-500">{known ?? 0}/4 known</span>
    </span>
  );
}

function StatusPill({ value }) {
  const colors = {
    new:       "bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-100",
    contacted: "bg-sky-100 text-sky-700 dark:bg-sky-700 dark:text-sky-100",
    qualified: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700 dark:text-emerald-100",
    converted: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700 dark:text-emerald-100",
    lost:      "bg-rose-100 text-rose-700 dark:bg-rose-800 dark:text-rose-100",
    dormant:   "bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300",
  };
  return <span className={`rounded-full px-2 py-0.5 text-xs ${colors[value] ?? "bg-slate-100 dark:bg-slate-700"}`}>{value}</span>;
}
