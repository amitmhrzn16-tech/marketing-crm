import { useState } from "react";
import { api } from "../lib/api";
import { parcelOf } from "../lib/parcels.js";
import { Panel, State, wordsOf, noteCls } from "./ui.jsx";
import TellSupport from "./TellSupport.jsx";

/** A customer calls: type the number and see where the parcel is, as packrscourier.com.np shows it. */
export default function ParcelSearch() {
  const [phone, setPhone] = useState("");
  const [asked, setAsked] = useState("");
  const [r, setR] = useState(null);
  const [busy, setBusy] = useState(false);
  const [trouble, setTrouble] = useState("");
  const [tell, setTell] = useState(null);

  async function find(e) {
    e.preventDefault();
    setBusy(true); setTrouble("");
    try { setR(await api.post("/parcels/find", { phone })); setAsked(phone.trim()); } catch (x) { setR(null); setTrouble(wordsOf(x)); } finally { setBusy(false); }
  }

  return (
    <Panel title="Find a parcel" aside="From packrscourier.com.np">
      <form onSubmit={find} className="flex flex-wrap items-end gap-2.5 p-4 sm:px-5">
        <label className="min-w-0 flex-1 basis-60 font-semibold">Customer's mobile number
          <input type="tel" inputMode="tel" autoComplete="off" required maxLength={30} placeholder="98XXXXXXXX" value={phone} onChange={(e) => setPhone(e.target.value)} className="field" />
        </label>
        <button disabled={busy} className="btn-main min-h-[46px] w-full sm:w-auto">{busy ? "Looking" : "Find parcel"}</button>
      </form>
      <div role="status">
        {trouble && <p className={`px-4 pb-4 sm:px-5 ${noteCls("warn")}`}>{trouble}</p>}
        {r && r.parcels.length === 0 && <p className="soft px-4 pb-4 sm:px-5">No parcel has the number {asked}. Ask which number the shop was given.</p>}
        {r?.parcels.map((raw, i) => <Parcel key={i} p={parcelOf(raw)} onTell={r.can_tell_support ? () => setTell(parcelOf(raw)) : null} />)}
      </div>
      {tell && <TellSupport title={`Parcel from ${tell.shop}: ${tell.status}`} about={{ type: "parcel", name: tell.shop, phone: asked }} onClose={() => setTell(null)} />}
    </Panel>
  );
}

function Parcel({ p, onTell }) {
  return (
    <article className="border-t border-slate-200 px-4 py-3.5 dark:border-slate-800 sm:px-5">
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1"><h4 className="break-words font-semibold">{p.shop}</h4><State tone={p.tone}>{p.status}</State></div>
      {p.line && <p className="soft text-sm">{p.line}</p>}
      {p.why && <p className="mt-1">{p.why}</p>}
      {p.ncm.length > 0 && <dl className="mt-1.5 text-sm">{p.ncm.map(([k, v]) => <div key={k} className="flex gap-2"><dt className="soft">{k}</dt><dd className="font-medium">{v}</dd></div>)}</dl>}
      <div className="mt-2 flex flex-wrap items-start gap-x-4 gap-y-1">
        {p.steps.length > 0 && (
          <details className="min-w-0 flex-1">
            <summary className="min-h-[44px] cursor-pointer py-2.5 font-semibold text-brand-600 dark:text-brand-300">All {p.steps.length} steps</summary>
            <ol className="ml-1.5 border-l-2 border-slate-300 pl-4 dark:border-slate-700">
              {p.steps.map((s, i) => <li key={i} className="pb-2.5"><b className="font-medium">{s.words}</b>{s.at && <span className="soft ml-2 text-sm">{s.at}</span>}{s.note && <span className="soft block text-sm">{s.note}</span>}</li>)}
            </ol>
          </details>
        )}
        {onTell && <button type="button" className="btn" onClick={onTell}>Tell support</button>}
      </div>
    </article>
  );
}
