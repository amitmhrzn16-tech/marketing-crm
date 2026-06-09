import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";

const ROLES = [
  { value: "admin",            label: "Admin" },
  { value: "sales_marketing",  label: "Sales / Marketing" },
  { value: "content_creator",  label: "Content Creator" },
];

export default function UsersAdmin() {
  const { user: me } = useAuth();
  const [rows, setRows]       = useState([]);
  const [q, setQ]             = useState("");
  const [role, setRole]       = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");
  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState(null);

  useEffect(() => { load(); /* eslint-disable-next-line */ }, [q, role]);

  async function load() {
    setLoading(true); setError("");
    try {
      const params = new URLSearchParams();
      if (q)    params.set("q", q);
      if (role) params.set("role", role);
      const r = await api.get(`/admin/users?${params}`);
      setRows(r.data ?? []);
    } catch (e) { setError(e.message); }
    finally     { setLoading(false); }
  }

  async function remove(u) {
    if (!confirm(`Delete ${u.name}? This cannot be undone.`)) return;
    try {
      await api.del(`/admin/users/${u.id}`);
      setRows((prev) => prev.filter((x) => x.id !== u.id));
    } catch (e) {
      setError(e.body?.error ?? e.message);
    }
  }

  async function toggleActive(u) {
    const updated = await api.patch(`/admin/users/${u.id}`, { is_active: !u.is_active });
    setRows((prev) => prev.map((x) => (x.id === u.id ? updated : x)));
  }

  function onSaved(saved) {
    setRows((prev) => {
      const idx = prev.findIndex((x) => x.id === saved.id);
      if (idx === -1) return [saved, ...prev];
      const next = [...prev]; next[idx] = saved; return next;
    });
    setFormOpen(false);
    setEditing(null);
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Users</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            Create team members and assign their dashboard role.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <input
            value={q} onChange={(e) => setQ(e.target.value)}
            placeholder="Search name or email"
            className="w-56 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          />
          <select
            value={role} onChange={(e) => setRole(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            <option value="">All roles</option>
            {ROLES.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
          </select>
          <button
            onClick={() => { setEditing(null); setFormOpen(true); }}
            className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500"
          >
            + New user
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
              <Th>Name</Th><Th>Email</Th><Th>Role</Th><Th>Active</Th><Th>Created</Th><Th></Th>
            </tr>
          </thead>
          <tbody>
            {rows.map((u) => (
              <tr key={u.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <Td className="font-medium text-slate-900 dark:text-slate-100">
                  {u.name}
                  {u.id === me?.id && <span className="ml-2 text-[10px] uppercase text-emerald-600 dark:text-emerald-400">you</span>}
                </Td>
                <Td className="text-slate-600 dark:text-slate-400">{u.email}</Td>
                <Td><RolePill role={u.role} /></Td>
                <Td>
                  <button
                    onClick={() => toggleActive(u)}
                    className={
                      "rounded-full px-2 py-0.5 text-xs " +
                      (u.is_active
                        ? "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300"
                        : "bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-500")
                    }
                  >
                    {u.is_active ? "active" : "disabled"}
                  </button>
                </Td>
                <Td className="text-slate-500 dark:text-slate-500">
                  {u.created_at ? new Date(u.created_at).toLocaleDateString() : "—"}
                </Td>
                <Td>
                  <div className="flex justify-end gap-3">
                    <button
                      onClick={() => { setEditing(u); setFormOpen(true); }}
                      className="text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300"
                    >
                      Edit
                    </button>
                    {u.id !== me?.id && (
                      <button
                        onClick={() => remove(u)}
                        className="text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300"
                      >
                        Delete
                      </button>
                    )}
                  </div>
                </Td>
              </tr>
            ))}
            {rows.length === 0 && !loading && (
              <tr><td colSpan={6} className="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-500">No users yet. Click "New user" to add one.</td></tr>
            )}
          </tbody>
        </table>
        </div>
      </div>

      {formOpen && (
        <UserFormModal
          initial={editing}
          onClose={() => { setFormOpen(false); setEditing(null); }}
          onSaved={onSaved}
        />
      )}
    </div>
  );
}

function Th({ children }) { return <th className="px-4 py-2 text-left font-medium">{children}</th>; }
function Td({ children, className = "" }) { return <td className={`px-4 py-3 ${className}`}>{children}</td>; }

function RolePill({ role }) {
  const map = {
    admin:           "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    sales_marketing: "bg-sky-100 text-sky-700 dark:bg-sky-700/30 dark:text-sky-300",
    content_creator: "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",
  };
  const label = ROLES.find((r) => r.value === role)?.label ?? role;
  return <span className={`rounded-full px-2 py-0.5 text-xs ${map[role] ?? ""}`}>{label}</span>;
}

function UserFormModal({ initial, onClose, onSaved }) {
  const isEdit = !!initial;
  const [form, setForm] = useState({
    name:        initial?.name  ?? "",
    email:       initial?.email ?? "",
    password:    "",
    role:        initial?.role  ?? "sales_marketing",
    is_active:   initial?.is_active ?? true,
    permissions:    initial?.permissions ?? {},
    monthly_target: initial?.monthly_target ?? 0,
  });
  const [catalog, setCatalog] = useState({});
  const [busy, setBusy]       = useState(false);
  const [error, setError]     = useState("");

  useEffect(() => {
    api.get("/admin/users/permissions").then(setCatalog).catch(() => setCatalog({}));
  }, []);

  function togglePerm(key) {
    setForm((f) => ({ ...f, permissions: { ...f.permissions, [key]: !f.permissions?.[key] } }));
  }

  async function submit(e) {
    e.preventDefault();
    setBusy(true); setError("");
    try {
      const body = { ...form };
      if (isEdit && !body.password) delete body.password;

      const saved = isEdit
        ? await api.patch(`/admin/users/${initial.id}`, body)
        : await api.post("/admin/users", body);

      onSaved(saved);
    } catch (e) {
      setError(
        e.body?.errors
          ? Object.values(e.body.errors).flat().join(" ")
          : (e.body?.message ?? e.message)
      );
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form
        onSubmit={submit}
        className="w-full max-w-md space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk"
      >
        <div className="flex items-center justify-between">
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">
            {isEdit ? `Edit ${initial.name}` : "New user"}
          </h3>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">
            ✕
          </button>
        </div>

        <Field label="Name">
          <input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className={inputCls} />
        </Field>
        <Field label="Email">
          <input required type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className={inputCls} />
        </Field>
        <Field label={isEdit ? "New password (leave blank to keep current)" : "Password"}>
          <input type="password" required={!isEdit} minLength={isEdit ? 0 : 8}
            value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} className={inputCls} />
        </Field>
        <Field label="Role">
          <select value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })} className={inputCls}>
            {ROLES.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
          </select>
        </Field>
        <Field label="Monthly target (NPR)">
          <div className="relative">
            <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-500 dark:text-slate-500">Rs.</span>
            <input
              type="number" min="0" step="100"
              value={form.monthly_target}
              onChange={(e) => setForm({ ...form, monthly_target: e.target.value })}
              className={inputCls.replace("px-3", "pl-10 pr-3")}
            />
          </div>
        </Field>
        <label className="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
          <input
            type="checkbox"
            checked={form.is_active}
            onChange={(e) => setForm({ ...form, is_active: e.target.checked })}
            className="accent-emerald-600"
          />
          Active (can sign in)
        </label>

        <div>
          <div className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
            Permissions
          </div>
          {form.role === "admin" ? (
            <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
              Admins implicitly have every permission.
            </p>
          ) : (
            <div className="mt-2 space-y-2">
              {Object.entries(catalog).map(([key, label]) => (
                <label key={key} className="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                  <input
                    type="checkbox"
                    checked={!!form.permissions?.[key]}
                    onChange={() => togglePerm(key)}
                    className="mt-0.5 accent-emerald-600"
                  />
                  <span>
                    <span className="font-medium text-slate-900 dark:text-slate-100">{label}</span>
                    <span className="ml-2 font-mono text-[10px] text-slate-500 dark:text-slate-500">{key}</span>
                  </span>
                </label>
              ))}
              {Object.keys(catalog).length === 0 && (
                <p className="text-xs text-slate-500 dark:text-slate-500">Loading permissions…</p>
              )}
            </div>
          )}
        </div>

        {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose} className="rounded-md bg-slate-100 px-4 py-2 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
            Cancel
          </button>
          <button disabled={busy} className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
            {busy ? "Saving…" : isEdit ? "Save changes" : "Create user"}
          </button>
        </div>
      </form>
    </div>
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
