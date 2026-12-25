import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { useAuth } from "../context/AuthContext.jsx";
import * as m from "motion/react-m";
import logo from "../assets/packrs-logo.png";
import Scene from "../components/Scene.jsx";
import ThemeToggle from "../components/ThemeToggle.jsx";
import { arrive } from "../lib/motion.js";
import { SCENES } from "../lib/scenes.js";

export default function Login() {
  const { login } = useAuth();
  const nav = useNavigate();
  const [email, setEmail]       = useState("");
  const [password, setPassword] = useState("");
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
    <div className="grid min-h-full bg-white dark:bg-slate-950 lg:grid-cols-[minmax(0,1.35fr)_minmax(400px,1fr)]">
      <header className="band band-door" style={{ "--sky": SCENES.signIn.sky }}>
        <Scene scene={SCENES.signIn} plays />
        <m.div {...arrive} className="relative z-[2]">
          <img src={logo} alt="Packrs Courier" width="116" height="56" className="mb-5 rounded-xl bg-ink px-3 py-1.5" />
          <p className="display max-w-[21ch]">Every shop, from first hello to first parcel.</p>
        </m.div>
      </header>

      <main className="relative grid content-center px-6 py-10 sm:px-12">
        <div className="absolute right-4 top-4"><ThemeToggle /></div>
        <form onSubmit={submit} className="mx-auto grid w-full max-w-sm gap-5">
          <div>
            <h1 className="display text-[2.1rem]">Sign in</h1>
            <p className="soft mt-1.5 text-base">Packrs marketing and sales</p>
          </div>
          <label className="text-[15px] font-medium">Email
            <input type="email" required autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} className="field" />
          </label>
          <label className="text-[15px] font-medium">Password
            <input type="password" required autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} className="field" />
          </label>
          {error && <p role="alert" className="rounded-xl bg-rose-100 px-4 py-3 text-rose-800 dark:bg-rose-950 dark:text-rose-200">{error}</p>}
          <button disabled={busy} className="btn-main min-h-[50px] text-base">{busy ? "Signing in" : "Sign in"}</button>
        </form>
      </main>
    </div>
  );
}
