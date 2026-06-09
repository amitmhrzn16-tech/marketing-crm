import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";
import { useAuth } from "../context/AuthContext.jsx";
import ImportLeadsDialog from "../components/ImportLeadsDialog.jsx";

const COLUMNS = [
  { key: "new",       label: "New" },
  { key: "contacted", label: "Contacted" },
  { key: "qualified", label: "Qualified" },
  { key: "converted", label: "Converted" },
  { key: "lost",      label: "Lost" },
  { key: "dormant",   label: "Dormant" },
];

export default function Pipeline() {
  const { user } = useAuth();
  const [leads, setLeads]     = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");
  const [draggingId, setDraggingId] = useState(null);
  const [dropTarget, setDropTarget] = useState(null);
  const [showImport, setShowImport] = useState(false);

  const detailBase = user.role === "admin" ? "/admin/leads" : "/sales_marketing/leads";

  useEffect(() => { load(); }, []);

  async function load() {
    setLoading(true); setError("");
    try {
      const r = await api.get("/leads?per_page=1000");
      setLeads(r.data ?? []);
    } catch (e) { setError(e.message); }
    finally     { setLoading(false); }
  }

  async function moveLead(leadId, newStatus) {
    const prev = leads;
    setLeads((cur) => cur.map((l) => (l.id === leadId ? { ...l, status: newStatus } : l)));
    try {
      await api.patch(`/leads/${leadId}`, { status: newStatus });
    } catch (e) {
      setLeads(prev);
      setError(e.body?.message ?? e.message);
    }
  }

  function onDragStart(e, lead) {
    setDraggingId(lead.id);
    e.dataTransfer.effectAllowed = "move";
    e.dataTransfer.setData("text/plain", String(lead.id));
  }
  function onDragEnd() { setDraggingId(null); setDropTarget(null); }
  function onDragOver(e, colKey) {
    e.preventDefault();
    e.dataTransfer.dropEffect = "move";
    if (dropTarget !== colKey) setDropTarget(colKey);
  }
  function onDrop(e, colKey) {
    e.preventDefault();
    const id = Number(e.dataTransfer.getData("text/plain"));
    const lead = leads.find((l) => l.id === id);
    if (lead && lead.status !== colKey) moveLead(id, colKey);
    setDraggingId(null); setDropTarget(null);
  }

  const byStatus = useMemo(() => {
    const m = Object.fromEntries(COLUMNS.map((c) => [c.key, []]));
    for (const l of leads) (m[l.status] ||= []).push(l);
    return m;
  }, [leads]);

  return (
    <div className="space-y-4 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Pipeline</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            Drag leads between columns to change their status.
          </p>
        </div>
        <div className="flex items-center gap-3">
          {error && <span className="text-sm text-rose-600 dark:text-rose-400">{error}</span>}
          <button
            onClick={() => setShowImport(true)}
            className="rounded-md border border-emerald-300 bg-white px-3 py-1.5 text-sm font-medium text-emerald-700 hover:bg-emerald-50 dark:border-emerald-700/50 dark:bg-slate-900 dark:text-emerald-300 dark:hover:bg-emerald-950/40"
          >
            Import CSV/XLSX
          </button>
        </div>
      </header>

      {showImport && (
        <ImportLeadsDialog
          onClose={() => setShowImport(false)}
          onImported={() => load()}
        />
      )}

      {loading ? (
        <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>
      ) : (
        <div className="flex gap-3 overflow-x-auto pb-2">
          {COLUMNS.map((col) => {
            const items = byStatus[col.key] ?? [];
            const totalRev = items.reduce((s, l) => s + Number(l.revenue_earned ?? 0), 0);
            const isTarget = dropTarget === col.key;
            return (
              <div
                key={col.key}
                onDragOver={(e) => onDragOver(e, col.key)}
                onDrop={(e) => onDrop(e, col.key)}
                className={
                  "flex min-h-[60vh] w-72 shrink-0 flex-col rounded-xl border p-3 transition " +
                  (isTarget
                    ? "border-emerald-400 bg-emerald-50 dark:border-emerald-500 dark:bg-emerald-950/40"
                    : "border-slate-200 bg-slate-50/60 dark:border-slate-800 dark:bg-slate-900/30")
                }
              >
                <div className="mb-2 flex items-center justify-between">
                  <div className="flex items-center gap-2">
                    <span className="text-sm font-semibold text-slate-900 dark:text-slate-100 capitalize">{col.label}</span>
                    <span className="rounded-full bg-slate-200 px-2 py-0.5 text-xs text-slate-700 dark:bg-slate-800 dark:text-slate-300">{items.length}</span>
                  </div>
                  <span className="text-xs text-slate-500 dark:text-slate-500">{fmtNpr(totalRev)}</span>
                </div>

                <div className="flex-1 space-y-2 overflow-y-auto">
                  {items.map((l) => {
                    const dragging = draggingId === l.id;
                    return (
                      <div
                        key={l.id}
                        draggable
                        onDragStart={(e) => onDragStart(e, l)}
                        onDragEnd={onDragEnd}
                        className={
                          "cursor-grab rounded-lg border border-slate-200 bg-white p-3 shadow-card transition active:cursor-grabbing dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk " +
                          (dragging ? "opacity-40" : "hover:border-emerald-400 dark:hover:border-emerald-500")
                        }
                      >
                        <Link to={`${detailBase}/${l.id}`} className="block">
                          <div className="font-medium text-slate-900 dark:text-slate-100">{l.name}</div>
                          <div className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-500">
                            {l.email ?? l.phone
                              ?? (l.source_handle ? `@${String(l.source_handle).replace(/^@/, "")}` : null)
                              ?? "—"}
                          </div>
                          {(l.city || l.country) && (
                            <div className="mt-0.5 truncate text-[11px] text-slate-500 dark:text-slate-500">
                              {[l.city, l.country].filter(Boolean).join(", ")}
                            </div>
                          )}
                          <div className="mt-2 flex items-center justify-between text-xs">
                            <span className="flex items-center gap-2">
                              <span className="capitalize text-slate-600 dark:text-slate-400">{l.source ?? "—"}</span>
                              {l.profile_url && (
                                <a href={l.profile_url} target="_blank" rel="noreferrer"
                                  onClick={(e) => e.stopPropagation()}
                                  title={l.profile_url}
                                  className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600 hover:bg-emerald-100 hover:text-emerald-700 dark:bg-slate-800 dark:text-slate-400 dark:hover:bg-emerald-700/30 dark:hover:text-emerald-300">
                                  link ↗
                                </a>
                              )}
                            </span>
                            <span className="text-slate-700 dark:text-slate-300">
                              {fmtNpr(l.revenue_earned)}
                            </span>
                          </div>
                        </Link>
                      </div>
                    );
                  })}
                  {items.length === 0 && (
                    <div className="rounded-md border border-dashed border-slate-300 p-3 text-center text-xs text-slate-500 dark:border-slate-700 dark:text-slate-500">
                      Drop here
                    </div>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
