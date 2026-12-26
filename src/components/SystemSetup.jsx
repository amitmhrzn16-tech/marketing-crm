import { useState } from "react";
import { api } from "../lib/api";
import Copy from "./Copy.jsx";
import Icon from "./Icon.jsx";
import Switch from "./Switch.jsx";
import { State, Trouble, noteCls, wordsOf } from "./ui.jsx";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });

/** One system on Connections: whether it has its key, and behind it the steps and the form. */
export default function SystemSetup({ s, onChanged }) {
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState("");
  const [trouble, setTrouble] = useState("");
  const [typed, setTyped] = useState({});
  const value = (f) => typed[f.key] ?? f.value ?? "";
  const [tone, word] = s.problem ? ["warn", "Has a problem"] : !s.set ? ["none", "Not connected"] : s.on === false ? ["none", "Off"] : ["ok", s.checked_at ? "Connected" : "Key is saved"];

  async function run(what, does) {
    setBusy(what); setTrouble("");
    try { onChanged(await does()); return true; } catch (e) { setTrouble(wordsOf(e)); return false; } finally { setBusy(""); }
  }
  async function save(e) {
    e.preventDefault();
    if (await run("save", () => api.put(`/admin/connections/${s.name}`, Object.fromEntries(s.fields.map((f) => [f.key, value(f)]))))) setTyped({});
  }

  return (
    <div className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
      <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className="flex w-full flex-wrap items-center gap-x-4 gap-y-1.5 px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/60 sm:flex-nowrap sm:px-5">
        <span className="min-w-0 flex-1 basis-[75%] sm:basis-0"><span className="block font-semibold">{s.title}</span><span className="soft block text-pretty text-sm">{s.what}</span></span>
        <span className="order-last sm:order-none"><State tone={tone}>{word}</State></span>
        <span className={"soft shrink-0 transition-transform " + (open ? "rotate-180" : "")}><Icon name="fold" size={16} /></span>
      </button>
      {open && (
        <div className="grid gap-x-8 gap-y-5 px-4 pb-5 pt-2 sm:px-5 lg:grid-cols-2">
          <div className="space-y-3">
            <h4 className="font-semibold">How to set it up</h4>
            <ol className="ml-5 list-decimal space-y-1.5 text-pretty marker:text-slate-500">{s.steps.map((x) => <li key={x}>{x}</li>)}</ol>
            {s.address && <Copy label="Address for new leads" text={s.address} />}
            {s.care && <p className={`text-sm ${noteCls("warn")}`}>{s.care}</p>}
          </div>
          <form onSubmit={save} className="space-y-4">
            <Trouble>{trouble}</Trouble>
            {s.problem && !trouble && <p className={noteCls("warn")}>{s.problem}</p>}
            {s.account && <p>Ad account: <b className="font-semibold">{s.account}</b></p>}
            {s.fields.map((f) => (
              <label key={f.key} className="block font-semibold">{f.label}{f.optional && <span className="soft font-normal"> (if you like)</span>}
                <input type={f.secret ? "password" : "text"} autoComplete="off" spellCheck={false} required={!f.optional && !(f.secret && f.set && s.here)} value={value(f)} onChange={(e) => setTyped({ ...typed, [f.key]: e.target.value })}
                  placeholder={f.secret && f.set ? (s.here ? "Saved. Type a new one to change it" : "Set on the server. A new one goes before it") : f.hint ?? ""} className="field" />
              </label>
            ))}
            <p className="soft text-sm">Keys are kept locked on the server and never shown again.{s.checked_at && ` Last checked ${when(s.checked_at)}.`}</p>
            <div className="flex flex-wrap gap-2.5">
              <button disabled={!!busy} className="btn-main">{busy === "save" ? "Checking" : s.set ? "Save the changes" : "Connect"}</button>
              {s.here && <button type="button" disabled={!!busy} className="btn" onClick={() => window.confirm(`Take out what is saved for ${s.title}? It stops working until a key is entered again.`) && run("forget", () => api.del(`/admin/connections/${s.name}`))}>Disconnect</button>}
            </div>
          </form>
          {s.name === "support" && s.here && <News s={s} busy={!!busy} run={run} />}
        </div>
      )}
    </div>
  );
}

function News({ s, busy, run }) {
  const flip = (k) => run("news", () => api.patch("/admin/connections/support", { events: s.events.includes(k) ? s.events.filter((x) => x !== k) : [...s.events, k] }));
  return (
    <div className="lg:col-span-2">
      <div className="flex items-center justify-between gap-4 border-t border-slate-200 pt-4 dark:border-slate-800">
        <span><b id="news-on" className="block font-semibold">Send news to support</b><span className="soft text-sm">Off: nothing goes out, and notes can't be written.</span></span>
        <Switch on={s.on} label="news-on" busy={busy} onFlip={() => run("news", () => api.patch("/admin/connections/support", { on: !s.on }))} />
      </div>
      <fieldset disabled={busy || !s.on} className="mt-3 grid gap-x-6 disabled:opacity-60 sm:grid-cols-2">
        <legend className="mb-1 font-semibold">What support hears about</legend>
        {Object.entries(s.can_tell).map(([k, words]) => (
          <label key={k} className="flex min-h-[44px] items-center gap-3"><input type="checkbox" checked={s.events.includes(k)} onChange={() => flip(k)} className="h-5 w-5 shrink-0 accent-brand-600" />{words}</label>
        ))}
      </fieldset>
    </div>
  );
}
