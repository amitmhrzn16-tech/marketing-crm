import { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";
import { useAuth } from "../context/AuthContext.jsx";
import AddClientDialog from "../components/AddClientDialog.jsx";
import PriorityPill, { PRIORITIES } from "../components/PriorityPill.jsx";
import BulkSendDialog from "../components/BulkSendDialog.jsx";
import ImportClientsDialog from "../components/ImportClientsDialog.jsx";

const STATUS_ORDER = ["", "New", "In-Progress", "Added"];

export default function Clients() {
  const { user } = useAuth();
  const nav = useNavigate();
  const [rows, setRows]       = useState([]);
  const [meta, setMeta]       = useState({ current_page: 1, last_page: 1, total: 0, from: 0, to: 0 });
  const [page, setPage]       = useState(1);
  const [q, setQ]             = useState("");
  const [status, setStatus]   = useState("");
  const [priority, setPriority] = useState("");
  const [createdBy, setCreatedBy] = useState("");
  const [users, setUsers]     = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");
  const [open, setOpen]       = useState(false);
  const [bulkOpen, setBulkOpen]     = useState(false);
  const [adhocOpen, setAdhocOpen]   = useState(false);
  const [importOpen, setImportOpen] = useState(false);
  const [selected, setSelected]     = useState(() => new Set());

  const base = user.role === "admin" ? "/admin/clients" : "/sales_marketing/clients";
  const PER_PAGE = 25;

  // Reset to page 1 whenever filters change.
  useEffect(() => { setPage(1); }, [q, status, priority, createdBy]);

  useEffect(() => {
    const id = setTimeout(load, 200);
    return () => clearTimeout(id);
    // eslint-disable-next-line
  }, [q, status, priority, createdBy, page]);

  useEffect(() => {
    api.get("/users/assignees").then(setUsers).catch(() => setUsers([]));
  }, []);

  async function load() {
    setLoading(true); setError("");
    try {
      const p = new URLSearchParams();
      p.set("per_page", String(PER_PAGE));
      p.set("page", String(page));
      if (q)         p.set("q", q);
      if (status)    p.set("status", status);
      if (priority)  p.set("priority", priority);
      if (createdBy) p.set("created_by", createdBy);
      const r = await api.get(`/clients?${p}`);
      setRows(r.data ?? []);
      setMeta({
        current_page: r.current_page ?? 1,
        last_page:    r.last_page ?? 1,
        total:        r.total ?? 0,
        from:         r.from ?? 0,
        to:           r.to ?? 0,
      });
      // Drop selections that don't appear on the visible page anymore.
      setSelected((prev) => {
        const visible = new Set((r.data ?? []).map((row) => row.id));
        const next = new Set();
        prev.forEach((id) => { if (visible.has(id)) next.add(id); });
        return next;
      });
    } catch (e) { setError(e.message); }
    finally     { setLoading(false); }
  }

  function onCreated(c) {
    setRows((prev) => [c, ...prev]);
    setOpen(false);
    nav(`${base}/${c.id}`);
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Clients</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            B2B client onboarding — KYC, revenue (NPR), priority, assignment.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <input
            value={q} onChange={(e) => setQ(e.target.value)}
            placeholder="Search name / email / business"
            className="w-64 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          />
          <select
            value={status} onChange={(e) => setStatus(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            {STATUS_ORDER.map((s) => <option key={s || "all"} value={s}>{s || "All statuses"}</option>)}
          </select>
          <select
            value={priority} onChange={(e) => setPriority(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            <option value="">All priorities</option>
            {PRIORITIES.map((p) => <option key={p} value={p}>{p}</option>)}
          </select>
          <select
            value={createdBy} onChange={(e) => setCreatedBy(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            <option value="">All users</option>
            {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
          </select>
          <button
            onClick={() => setImportOpen(true)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500"
          >
            Import (CSV / XLSX)
          </button>
          <button
            onClick={() => setAdhocOpen(true)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500"
          >
            Ad-hoc send
          </button>
          <button
            disabled={selected.size === 0}
            onClick={() => setBulkOpen(true)}
            className="rounded-md bg-emerald-600 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-40"
          >
            Bulk send{selected.size > 0 ? ` (${selected.size})` : ""}
          </button>
          <button
            onClick={() => setOpen(true)}
            className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500"
          >
            + New client
          </button>
        </div>
      </header>

      {error   && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}
      {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <th className="w-10 px-3 py-2">
                <input
                  type="checkbox"
                  checked={rows.length > 0 && selected.size === rows.length}
                  onChange={(e) => {
                    if (e.target.checked) setSelected(new Set(rows.map((r) => r.id)));
                    else setSelected(new Set());
                  }}
                  className="accent-emerald-600"
                />
              </th>
              <Th>Client</Th><Th>Status</Th><Th>Priority</Th><Th>Business</Th><Th>Mobile</Th>
              <Th>Revenue</Th><Th>Expected</Th><Th>KYC</Th><Th>Created by</Th><Th>Onboarded</Th><Th>Open</Th>
            </tr>
          </thead>
          <tbody>
            {rows.map((c) => (
              <tr key={c.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <td className="px-3 py-3 align-top">
                  <input
                    type="checkbox"
                    checked={selected.has(c.id)}
                    onChange={(e) => {
                      const next = new Set(selected);
                      if (e.target.checked) next.add(c.id); else next.delete(c.id);
                      setSelected(next);
                    }}
                    className="accent-emerald-600"
                  />
                </td>
                <Td>
                  <Link to={`${base}/${c.id}`} className="font-medium text-slate-900 hover:text-emerald-700 dark:text-slate-100 dark:hover:text-emerald-300">
                    {c.name}
                  </Link>
                  <div className="text-xs text-slate-500 dark:text-slate-500">{c.email}</div>
                </Td>
                <Td><StatusPill value={c.status} /></Td>
                <Td><PriorityPill value={c.priority ?? "Medium"} /></Td>
                <Td className="text-slate-600 dark:text-slate-400">{c.business_type ?? "—"}</Td>
                <Td className="whitespace-nowrap text-slate-600 dark:text-slate-400">{c.mobile}</Td>
                <Td className="whitespace-nowrap text-slate-900 dark:text-slate-100">{fmtNpr(c.total_sale_value)}</Td>
                <Td className="whitespace-nowrap text-slate-600 dark:text-slate-400">{fmtNpr(c.expected_annual_revenue)}</Td>
                <Td>
                  <div className="flex gap-1">
                    <KycDot on={c.kyc_business_complete} label="B" />
                    <KycDot on={c.kyc_personal_complete} label="P" />
                  </div>
                </Td>
                <Td className="whitespace-nowrap text-slate-600 dark:text-slate-400">
                  {c.creator?.name ?? "—"}
                </Td>
                <Td className="text-slate-500 dark:text-slate-500">
                  {c.onboarding_date ? new Date(c.onboarding_date).toLocaleDateString() : "—"}
                </Td>
                <Td>
                  <Link to={`${base}/${c.id}`} className="text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">
                    Open →
                  </Link>
                </Td>
              </tr>
            ))}
            {rows.length === 0 && !loading && (
              <tr><td colSpan={12} className="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-500">
                No clients yet. Click "New client" to add the first one.
              </td></tr>
            )}
          </tbody>
        </table>
        </div>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
        <span className="text-slate-500 dark:text-slate-500">
          {meta.total > 0
            ? `Showing ${meta.from}–${meta.to} of ${meta.total} · page ${meta.current_page} of ${Math.max(1, meta.last_page)}`
            : "No clients"}
        </span>
        <div className="flex gap-2">
          <button
            onClick={() => setPage(1)}
            disabled={page <= 1}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-slate-700 hover:border-emerald-400 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500"
          >
            « First
          </button>
          <button
            onClick={() => setPage((p) => Math.max(1, p - 1))}
            disabled={page <= 1}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-slate-700 hover:border-emerald-400 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500"
          >
            ‹ Prev
          </button>
          <button
            onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
            disabled={page >= meta.last_page}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-slate-700 hover:border-emerald-400 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500"
          >
            Next ›
          </button>
          <button
            onClick={() => setPage(meta.last_page)}
            disabled={page >= meta.last_page}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-slate-700 hover:border-emerald-400 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500"
          >
            Last »
          </button>
        </div>
      </div>

      {open && (
        <AddClientDialog
          onClose={() => setOpen(false)}
          onSaved={onCreated}
        />
      )}

      {bulkOpen && (
        <BulkSendDialog
          clientIds={Array.from(selected)}
          onClose={() => setBulkOpen(false)}
          onSent={() => { /* keep list as-is */ }}
        />
      )}

      {adhocOpen && (
        <BulkSendDialog
          clientIds={[]}
          onClose={() => setAdhocOpen(false)}
          onSent={() => {}}
        />
      )}

      {importOpen && (
        <ImportClientsDialog
          onClose={() => setImportOpen(false)}
          onImported={() => { setImportOpen(false); load(); }}
        />
      )}
    </div>
  );
}

function Th({ children }) { return <th className="px-4 py-2 text-left font-medium">{children}</th>; }
function Td({ children, className = "" }) { return <td className={`px-4 py-3 align-top ${className}`}>{children}</td>; }

export function StatusPill({ value }) {
  const map = {
    "New":         "bg-blue-100 text-blue-700 dark:bg-blue-700/30 dark:text-blue-300",
    "In-Progress": "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",
    "Added":       "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
  };
  return <span className={`rounded-full px-2 py-0.5 text-xs ${map[value] ?? ""}`}>{value}</span>;
}

function KycDot({ on, label }) {
  return (
    <span
      title={`${label === "B" ? "Business" : "Personal"} KYC ${on ? "complete" : "pending"}`}
      className={
        "inline-grid h-5 w-5 place-items-center rounded-full text-[10px] font-semibold " +
        (on
          ? "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300"
          : "bg-slate-100 text-slate-400 dark:bg-slate-800 dark:text-slate-500")
      }
    >
      {label}
    </span>
  );
}
