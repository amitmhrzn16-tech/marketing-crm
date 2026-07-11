import { useState } from "react";
import { useAuth } from "../context/AuthContext.jsx";
import { useTheme } from "../context/ThemeContext.jsx";
import { api } from "../lib/api";
import SlackSettings from "../components/SlackSettings.jsx";
import VisitOutcomeSettings from "../components/VisitOutcomeSettings.jsx";

export default function SettingsPage() {
  const { user, logout } = useAuth();
  const { theme, setTheme } = useTheme();

  const [form, setForm] = useState({ name: user?.name ?? "", email: user?.email ?? "" });
  const [pw, setPw]     = useState({ password: "", confirm: "" });
  const [busy, setBusy] = useState(false);
  const [msg, setMsg]   = useState("");
  const [err, setErr]   = useState("");

  async function saveProfile(e) {
    e.preventDefault();
    if (!user) return;
    setBusy(true); setMsg(""); setErr("");
    try {
      await api.patch(`/admin/users/${user.id}`, { name: form.name, email: form.email });
      setMsg("Profile updated.");
    } catch (e) {
      setErr(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally {
      setBusy(false);
    }
  }

  async function savePassword(e) {
    e.preventDefault();
    if (!user) return;
    if (pw.password.length < 8)            { setErr("Password must be at least 8 characters."); return; }
    if (pw.password !== pw.confirm)        { setErr("Passwords do not match."); return; }
    setBusy(true); setMsg(""); setErr("");
    try {
      await api.patch(`/admin/users/${user.id}`, { password: pw.password });
      setPw({ password: "", confirm: "" });
      setMsg("Password updated.");
    } catch (e) {
      setErr(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="max-w-3xl space-y-6 p-4 sm:p-6">
      <header>
        <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Settings</h2>
        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">Account, appearance, and session.</p>
      </header>

      {msg && <p className="text-sm text-emerald-600 dark:text-emerald-400">{msg}</p>}
      {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}

      <Card title="Profile">
        <form onSubmit={saveProfile} className="space-y-4">
          <Field label="Name">
            <input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Email">
            <input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className={inputCls} />
          </Field>
          <div className="flex justify-end">
            <button disabled={busy} className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
              {busy ? "Saving…" : "Save profile"}
            </button>
          </div>
        </form>
      </Card>

      <Card title="Password">
        <form onSubmit={savePassword} className="space-y-4">
          <Field label="New password">
            <input type="password" value={pw.password} onChange={(e) => setPw({ ...pw, password: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Confirm password">
            <input type="password" value={pw.confirm} onChange={(e) => setPw({ ...pw, confirm: e.target.value })} className={inputCls} />
          </Field>
          <div className="flex justify-end">
            <button disabled={busy} className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
              {busy ? "Saving…" : "Change password"}
            </button>
          </div>
        </form>
      </Card>

      <Card title="Appearance">
        <div className="flex gap-2">
          {["light", "dark"].map((t) => (
            <button
              key={t}
              type="button"
              onClick={() => setTheme(t)}
              className={
                "rounded-md border px-4 py-2 text-sm capitalize transition-colors " +
                (theme === t
                  ? "border-emerald-500 bg-emerald-600 text-white"
                  : "border-slate-300 bg-white text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200")
              }
            >
              {t}
            </button>
          ))}
        </div>
      </Card>

      {user?.role === "admin" && <VisitOutcomeSettings />}

      {user?.role === "admin" && <SlackSettings />}

      <Card title="Session">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <div className="text-sm font-medium text-slate-900 dark:text-slate-100">Signed in as {user?.email}</div>
            <div className="text-xs text-slate-500 dark:text-slate-500">Role: {user?.role}</div>
          </div>
          <button
            onClick={logout}
            className="rounded-md bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-500"
          >
            Sign out
          </button>
        </div>
      </Card>
    </div>
  );
}

function Card({ title, children }) {
  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <h3 className="mb-4 text-base font-semibold text-slate-900 dark:text-slate-100">{title}</h3>
      {children}
    </section>
  );
}

function Field({ label, children }) {
  return (
    <label className="block">
      <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">{label}</span>
      <div className="mt-1">{children}</div>
    </label>
  );
}

const inputCls =
  "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none " +
  "focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/30 " +
  "dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100";
