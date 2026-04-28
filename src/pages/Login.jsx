import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { useAuth } from "../context/AuthContext.jsx";
import ThemeToggle from "../components/ThemeToggle.jsx";

export default function Login() {
  const { login } = useAuth();
  const nav = useNavigate();
  const [email, setEmail]       = useState("admin@crm.test");
  const [password, setPassword] = useState("password");
  const [error, setError]       = useState("");
  const [busy, setBusy]         = useState(false);

  async function submit(e) {
    e.preventDefault();
    setBusy(true); setError("");
    try {
      const user = await login(email, password);
      nav(`/${user.role}`, { replace: true });
    } catch (e) {
      setError(e.body?.errors?.email?.[0] ?? e.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="relative grid min-h-screen place-items-center bg-slate-50 px-4 dark:bg-slate-950">
      <div className="absolute right-4 top-4"><ThemeToggle /></div>

      <form
        onSubmit={submit}
        className="w-full max-w-sm space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900/60 dark:shadow-cardDk"
      >
        <div className="flex items-center gap-3">
          <div className="grid h-10 w-10 place-items-center rounded-lg bg-emerald-600 text-white font-semibold">C</div>
          <div>
            <h1 className="text-lg font-semibold text-slate-900 dark:text-slate-100">Sign in to PACKRS COURIER</h1>
            <p className="text-xs text-slate-500 dark:text-slate-500">Marketing & Sales Dept</p>
          </div>
        </div>

        <Field label="Email">
          <input
            type="email" required value={email} onChange={(e) => setEmail(e.target.value)}
            className={inputCls}
          />
        </Field>

        <Field label="Password">
          <input
            type="password" required value={password} onChange={(e) => setPassword(e.target.value)}
            className={inputCls}
          />
        </Field>

        {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

        <button
          disabled={busy}
          className="w-full rounded-md bg-emerald-600 py-2 text-sm font-medium text-white transition-colors hover:bg-emerald-500 disabled:opacity-60"
        >
          {busy ? "Signing in…" : "Sign in"}
        </button>

        <div className="border-t border-slate-200 pt-3 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-500">
          Demo accounts (password: <code className="rounded bg-slate-100 px-1 dark:bg-slate-800">password</code>):
          <ul className="mt-1 ml-4 list-disc space-y-0.5">
            <li>admin@crm.test</li>
            <li>sales@crm.test</li>
          </ul>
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
      <span className="text-[11px] uppercase tracking-wide text-slate-600 dark:text-slate-400">{label}</span>
      {children}
    </label>
  );
}
