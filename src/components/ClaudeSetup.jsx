import { useEffect, useState } from "react";
import { api } from "../lib/api";
import Copy from "./Copy.jsx";
import Switch from "./Switch.jsx";
import { Loading, Panel, Trouble, wordsOf } from "./ui.jsx";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });

/** Claude's way in: it reads as the admin who made the connector, and changes things only once that is switched on. */
export default function ClaudeSetup() {
  const [d, setD] = useState(null);
  const [name, setName] = useState("");
  const [fresh, setFresh] = useState(null);
  const [busy, setBusy] = useState(false);
  const [trouble, setTrouble] = useState("");
  useEffect(() => { api.get("/admin/claude").then(setD).catch((e) => setTrouble(wordsOf(e))); }, []);

  async function run(does) {
    setBusy(true); setTrouble("");
    try { const r = await does(); setD(r); return r; } catch (e) { setTrouble(wordsOf(e)); return null; } finally { setBusy(false); }
  }
  async function make(e) {
    e.preventDefault();
    const r = await run(() => api.post("/admin/claude", { name }));
    if (r) { setFresh(r.key); setName(""); }
  }

  return (
    <Panel title="Claude, both ways">
      <div className="space-y-4 p-4 sm:p-5">
        <p className="max-w-prose text-pretty">Claude can answer questions from this system, and with your switch also add to it. It never messages a customer, spends money, changes ads or deletes.</p>
        <Trouble>{trouble}</Trouble>
        {!d ? !trouble && <Loading /> : (
          <>
            <div className="grid gap-4 sm:grid-cols-2">
              <List title="It can read" items={d.reads} />
              <List title="With changes on, it can also" items={d.changes} />
            </div>
            {fresh ? (
              <div className="space-y-4 rounded-xl border-[1.5px] border-amber-600 p-4 dark:border-amber-400">
                <p className="font-semibold">Copy the key now. It is shown only this once.</p>
                <Copy label="Address" text={d.address} />
                <Copy label="Header value for Authorization" text={`Bearer ${fresh}`} />
                <ol className="ml-5 list-decimal space-y-1.5 marker:text-slate-500">
                  <li>In Claude, open Customize, Connectors, and add a custom connector.</li>
                  <li>Paste the address, and choose No sign-in.</li>
                  <li>Under Request headers, choose authorization and paste the header value.</li>
                </ol>
                <p className="soft text-sm">Never paste the key into a chat. Whoever has it sees what you see here.</p>
                <button type="button" className="btn-main" onClick={() => setFresh(null)}>I have copied it</button>
              </div>
            ) : (
              <form onSubmit={make} className="flex flex-wrap items-end gap-2.5">
                <label className="min-w-0 flex-1 basis-60 font-semibold">Name for a new connector<input required maxLength={60} value={name} onChange={(e) => setName(e.target.value)} placeholder="My Claude" className="field" /></label>
                <button disabled={busy} className="btn-main min-h-[46px] w-full sm:w-auto">Make the key</button>
              </form>
            )}
          </>
        )}
      </div>
      {d?.links.map((l) => (
        <div key={l.id} className="panel-row flex-wrap !border-t sm:flex-nowrap">
          <div className="min-w-0 flex-1 basis-full sm:basis-0"><span className="block break-words font-semibold">{l.name}</span><span className="soft text-sm">{l.whose}, {l.last_used_at ? `last used ${when(l.last_used_at)}` : "not used yet"}</span></div>
          <span id={`may-${l.id}`} className="text-sm">{l.may_change ? "Reads and changes" : "Only reads"}</span>
          <Switch on={l.may_change} label={`may-${l.id}`} busy={busy} onFlip={() => run(() => api.patch(`/admin/claude/${l.id}`, { may_change: !l.may_change }))} />
          <button type="button" disabled={busy} className="btn" onClick={() => window.confirm(`Take back "${l.name}"? Claude can't use it from then on.`) && run(() => api.del(`/admin/claude/${l.id}`))}>Take back</button>
        </div>
      ))}
      {d?.done.length > 0 && (
        <div className="border-t border-slate-200 p-4 dark:border-slate-800 sm:px-5">
          <h4 className="font-semibold">Last changes by Claude</h4>
          <ul className="mt-1.5 space-y-1">{d.done.map((c) => <li key={c.id} className="break-words">{c.what} <span className="soft text-sm">{when(c.created_at)}, for {c.whose}</span></li>)}</ul>
        </div>
      )}
    </Panel>
  );
}

const List = ({ title, items }) => (
  <div className="rounded-xl border border-slate-200 p-3.5 dark:border-slate-800"><h4 className="font-semibold">{title}</h4><ul className="soft mt-1 space-y-0.5 text-sm">{items.map((x) => <li key={x}>{x}</li>)}</ul></div>
);
