import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";
import { useAuth } from "../context/AuthContext.jsx";

const CATEGORIES = ["sms", "email", "whatsapp", "ads", "gifts", "travel", "meal", "transport", "other"];
const STATUSES   = ["", "pending", "approved", "rejected"];

export default function Expenses() {
  const { user } = useAuth();
  const isAdmin = user?.role === "admin";
  const [rows, setRows]     = useState([]);
  const [summary, setSummary] = useState(null);
  const [status, setStatus] = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError]   = useState("");
  const [open, setOpen]     = useState(false);
  const [editing, setEditing] = useState(null);

  useEffect(() => { load(); /* eslint-disable-next-line */ }, [status]);

  async function load() {
    setLoading(true); setError("");
    try {
      const p = new URLSearchParams();
      if (status) p.set("status", status);
      const [list, sum] = await Promise.all([
        api.get(`/expenses?${p}`),
        api.get("/expenses/summary").catch(() => null),
      ]);
      setRows(list.data ?? []);
      setSummary(sum);
    } catch (e) { setError(e.message); }
    finally     { setLoading(false); }
  }

  async function approve(id) {
    await api.patch(`/expenses/${id}/approve`);
    load();
  }
  async function reject(id) {
    const r = prompt("Rejection reason (optional):", "");
    await api.patch(`/expenses/${id}/reject`, { rejection_reason: r ?? "" });
    load();
  }
  async function remove(e) {
    if (!confirm("Delete this expense?")) return;
    try { await api.del(`/expenses/${e.id}`); load(); }
    catch (err) { setError(err.body?.message ?? err.message); }
  }

  const byStatus   = summary?.by_status ?? {};
  const byCategory = Object.entries(summary?.by_category ?? {});
  const rates      = summary?.rates ?? {};

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Expenses</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            {isAdmin ? "Review and approve team expenses." : "Log expenses — admin approves."}
            {" "}Auto-charged per send: SMS {fmtNpr(rates.sms)} · Email {fmtNpr(rates.email)} · WhatsApp {fmtNpr(rates.whatsapp)}.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <select
            value={status} onChange={(e) => setStatus(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            {STATUSES.map((s) => <option key={s || "all"} value={s}>{s || "All statuses"}</option>)}
          </select>
          <button
            onClick={() => { setEditing(null); setOpen(true); }}
            className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500"
          >
            + New expense
          </button>
        </div>
      </header>

      {/* KPIs */}
      <section className="grid gap-4 md:grid-cols-4">
        <Kpi label="Pending"  value={fmtNpr(byStatus.pending?.total)}  rows={byStatus.pending?.rows ?? 0}  accent="amber" />
        <Kpi label="Approved" value={fmtNpr(byStatus.approved?.total)} rows={byStatus.approved?.rows ?? 0} accent="emerald" />
        <Kpi label="Rejected" value={fmtNpr(byStatus.rejected?.total)} rows={byStatus.rejected?.rows ?? 0} accent="rose" />
        <Kpi label="Categories" value={byCategory.length} />
      </section>

      {byCategory.length > 0 && (
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
          <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-400">Approved by category</h3>
          <div className="grid gap-2 md:grid-cols-3 lg:grid-cols-4">
            {byCategory.map(([cat, info]) => (
              <div key={cat} className="flex items-center justify-between rounded-md bg-slate-50 px-3 py-2 dark:bg-slate-950/40">
                <span className="text-sm capitalize text-slate-700 dark:text-slate-300">{cat}</span>
                <span className="text-sm font-medium text-slate-900 dark:text-slate-100">{fmtNpr(info.total)}</span>
              </div>
            ))}
          </div>
        </section>
      )}

      {isAdmin && summary?.by_user?.length > 0 && (
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
          <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-400">Approved by user</h3>
          <div className="space-y-1.5">
            {summary.by_user.map((u) => (
              <div key={u.id} className="flex items-center justify-between rounded-md bg-slate-50 px-3 py-2 dark:bg-slate-950/40">
                <span className="text-sm text-slate-700 dark:text-slate-300">{u.name}</span>
                <span className="text-sm font-medium text-slate-900 dark:text-slate-100">{fmtNpr(u.total)}</span>
              </div>
            ))}
          </div>
        </section>
      )}

      {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}
      {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}

      {/* List */}
      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <Th>When</Th><Th>By</Th><Th>Category</Th><Th>Description</Th>
              <Th right>Qty</Th><Th right>Unit</Th><Th right>Amount</Th>
              <Th>Status</Th><Th></Th>
            </tr>
          </thead>
          <tbody>
            {rows.map((e) => (
              <tr key={e.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <Td className="text-slate-500 dark:text-slate-500">{new Date(e.incurred_on ?? e.created_at).toLocaleDateString()}</Td>
                <Td className="text-slate-700 dark:text-slate-300">{e.user?.name ?? "—"}</Td>
                <Td><CategoryPill value={e.category} source={e.source} /></Td>
                <Td className="max-w-[280px] truncate text-slate-900 dark:text-slate-100">
                  {e.description ?? "—"}
                  {e.client && <span className="ml-1 text-xs text-slate-500">· {e.client.name}</span>}
                </Td>
                <Td right className="tabular-nums">{e.quantity}</Td>
                <Td right className="tabular-nums">{fmtNpr(e.unit_amount)}</Td>
                <Td right className="tabular-nums font-medium text-slate-900 dark:text-slate-100">{fmtNpr(e.amount)}</Td>
                <Td><StatusPill value={e.status} reason={e.rejection_reason} /></Td>
                <Td>
                  <div className="flex justify-end gap-2">
                    {isAdmin && e.status === "pending" && (
                      <>
                        <button onClick={() => approve(e.id)} className="text-xs text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">Approve</button>
                        <button onClick={() => reject(e.id)}  className="text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">Reject</button>
                      </>
                    )}
                    {(e.user_id === user.id || isAdmin) && e.status !== "approved" && (
                      <>
                        <button onClick={() => { setEditing(e); setOpen(true); }} className="text-xs text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">Edit</button>
                        <button onClick={() => remove(e)} className="text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">Delete</button>
                      </>
                    )}
                  </div>
                </Td>
              </tr>
            ))}
            {rows.length === 0 && !loading && (
              <tr><td colSpan={9} className="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-500">
                No expenses yet. Click "+ New expense" to log one.
              </td></tr>
            )}
          </tbody>
        </table>
        </div>
      </div>

      {open && (
        <ExpenseDialog
          initial={editing}
          onClose={() => { setOpen(false); setEditing(null); }}
          onSaved={() => { setOpen(false); setEditing(null); load(); }}
        />
      )}
    </div>
  );
}

function ExpenseDialog({ initial, onClose, onSaved }) {
  const isEdit = !!initial;
  const [form, setForm] = useState({
    client_id:   initial?.client_id   ?? "",
    category:    initial?.category    ?? "other",
    quantity:    initial?.quantity    ?? 1,
    unit_amount: initial?.unit_amount ?? 0,
    description: initial?.description ?? "",
    incurred_on: initial?.incurred_on ?? new Date().toISOString().slice(0, 10),
  });
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");

  async function submit(e) {
    e.preventDefault();
    setBusy(true); setErr("");
    try {
      const body = {
        ...form,
        quantity:    Number(form.quantity) || 1,
        unit_amount: Number(form.unit_amount) || 0,
        client_id:   form.client_id ? Number(form.client_id) : null,
      };
      if (isEdit) await api.patch(`/expenses/${initial.id}`, body);
      else        await api.post ("/expenses",            body);
      onSaved();
    } catch (e) {
      setErr(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally {
      setBusy(false);
    }
  }

  const amount = (Number(form.quantity) || 0) * (Number(form.unit_amount) || 0);

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form onSubmit={submit} className="w-full max-w-md space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk">
        <div className="flex items-center justify-between">
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">
            {isEdit ? "Edit expense" : "New expense"}
          </h3>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </div>

        <Field label="Category">
          <select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })} className={inputCls}>
            {CATEGORIES.map((c) => <option key={c} value={c}>{c}</option>)}
          </select>
        </Field>

        <div className="grid grid-cols-2 gap-3">
          <Field label="Quantity">
            <input type="number" min="1" value={form.quantity} onChange={(e) => setForm({ ...form, quantity: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Unit amount (NPR)">
            <input type="number" min="0" step="0.01" value={form.unit_amount} onChange={(e) => setForm({ ...form, unit_amount: e.target.value })} className={inputCls} />
          </Field>
        </div>

        <div className="rounded-md bg-slate-50 px-3 py-2 text-sm dark:bg-slate-950/40">
          <span className="text-slate-500 dark:text-slate-400">Total</span>{" "}
          <span className="font-medium text-slate-900 dark:text-slate-100">{fmtNpr(amount)}</span>
        </div>

        <Field label="Description">
          <input value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} placeholder="What was this for?" className={inputCls} />
        </Field>

        <Field label="Date">
          <input type="date" value={form.incurred_on} onChange={(e) => setForm({ ...form, incurred_on: e.target.value })} className={inputCls} />
        </Field>

        <Field label="Client (optional)">
          <input type="number" value={form.client_id} onChange={(e) => setForm({ ...form, client_id: e.target.value })} placeholder="Client ID, if tied to one" className={inputCls} />
        </Field>

        {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose} className="rounded-md bg-slate-100 px-4 py-2 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">Cancel</button>
          <button disabled={busy} className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
            {busy ? "Saving…" : isEdit ? "Save" : "Submit for approval"}
          </button>
        </div>
      </form>
    </div>
  );
}

function Kpi({ label, value, rows, accent }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
    accent === "rose"    ? "text-rose-600 dark:text-rose-400" :
    accent === "amber"   ? "text-amber-600 dark:text-amber-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={`mt-1 text-2xl font-semibold ${color}`}>{value}</div>
      {rows !== undefined && <div className="mt-0.5 text-xs text-slate-500 dark:text-slate-500">{rows} {rows === 1 ? "entry" : "entries"}</div>}
    </div>
  );
}

function Th({ children, right }) { return <th className={`px-4 py-2 text-${right ? "right" : "left"} font-medium`}>{children}</th>; }
function Td({ children, className = "", right }) { return <td className={`px-4 py-3 align-top ${right ? "text-right" : ""} ${className}`}>{children}</td>; }

function StatusPill({ value, reason }) {
  const map = {
    pending:  "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",
    approved: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    rejected: "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-200",
  };
  return <span title={reason ?? ""} className={`rounded-full px-2 py-0.5 text-xs ${map[value] ?? ""}`}>{value}</span>;
}

function CategoryPill({ value, source }) {
  return (
    <span className="inline-flex items-center gap-1">
      <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs capitalize text-slate-700 dark:bg-slate-800 dark:text-slate-200">{value}</span>
      {source === "auto" && <span className="rounded-full bg-sky-100 px-1.5 py-0.5 text-[10px] uppercase text-sky-700 dark:bg-sky-700/30 dark:text-sky-300">auto</span>}
    </span>
  );
}

const inputCls =
  "mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none " +
  "focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/30 " +
  "dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100";

function Field({ label, children }) {
  return (
    <label className="block">
      <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">{label}</span>
      {children}
    </label>
  );
}
