import { useEffect, useRef, useState } from "react";
import { api } from "../lib/api";
import { Trouble, wordsOf } from "./ui.jsx";

/** A word to the support team about a parcel or a vendor. No customer sees it. */
export default function TellSupport({ title, about, onClose }) {
  const box = useRef(null);
  const [f, setF] = useState({ title, body: "", urgent: false });
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(false);
  const [trouble, setTrouble] = useState("");
  useEffect(() => { box.current.showModal(); }, []);

  async function send(e) {
    e.preventDefault();
    setBusy(true); setTrouble("");
    try { await api.post("/support/notes", { ...f, about }); setSent(true); } catch (x) { setTrouble(wordsOf(x)); } finally { setBusy(false); }
  }

  return (
    <dialog ref={box} onClose={onClose} aria-label="Tell support" className="w-[min(480px,calc(100vw-2rem))] rounded-2xl bg-white p-5 text-slate-900 backdrop:bg-ink/60 dark:bg-slate-900 dark:text-slate-100">
      {sent ? (
        <>
          <h2 className="text-xl font-semibold">On its way to support</h2>
          <p className="soft mt-1.5">If the support system can't take it now, it is tried again for about 3 hours.</p>
          <button className="btn-main mt-4" onClick={onClose}>Close</button>
        </>
      ) : (
        <form onSubmit={send} className="space-y-4">
          <h2 className="text-xl font-semibold">Tell support</h2>
          <Trouble>{trouble}</Trouble>
          <label className="block font-semibold">What it is about<input required maxLength={200} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} className="field" /></label>
          <label className="block font-semibold">What they should know<textarea rows={4} maxLength={1900} value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })} className="field" /></label>
          <label className="flex min-h-[44px] items-center gap-3"><input type="checkbox" checked={f.urgent} onChange={(e) => setF({ ...f, urgent: e.target.checked })} className="h-5 w-5 accent-brand-600" />It is urgent</label>
          <div className="flex flex-wrap gap-2.5"><button disabled={busy} className="btn-main">{busy ? "Sending" : "Send to support"}</button><button type="button" className="btn" onClick={onClose}>Cancel</button></div>
        </form>
      )}
    </dialog>
  );
}
