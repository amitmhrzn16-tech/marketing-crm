import { useEffect, useState } from "react";
import { api } from "../../lib/api";
import { DOCUMENTS, kycOf } from "../../lib/vendors.js";
import { State, noteCls, wordsOf } from "../ui.jsx";
import KycForm from "./KycForm.jsx";

const day = (iso) => new Date(iso).toLocaleDateString("en-GB", { day: "numeric", month: "short" });
const ON_ITS_WAY = { approved: "On its way into the DMS.", "trying again": "The DMS did not answer. It is tried again by itself.", practised: "Practice: it would be made in the DMS.", done: "In the DMS, verified." };

/** A vendor's KYC in its panel: typed by sales, checked by an admin against the document. */
export default function KycBlock({ v, isAdmin, onTake }) {
  const [typing, setTyping] = useState(false);
  const [why, setWhy] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [busy, setBusy] = useState(false);
  const [doc, setDoc] = useState(null);
  useEffect(() => () => { if (doc) URL.revokeObjectURL(doc.url); }, [doc]);
  const k = v.kyc;
  if (!k) return null;
  const say = kycOf(v);
  const t = k.typed;
  const stopped = k.sent === "needs a person";
  const mayType = (!k.sent || stopped) && (!k.state || (v.may_read && (isAdmin || k.state !== "checked")));

  async function run(what) {
    setBusy(true); setTrouble("");
    try { onTake(await what()); setWhy(null); } catch (e) { setTrouble(wordsOf(e)); } finally { setBusy(false); }
  }
  // The picture shows right under the names, so both can be compared.
  async function look() {
    if (doc) { setDoc(null); return; }
    setTrouble("");
    try { const b = await api.blob(`/vendors/${v.id}/kyc/document`); setDoc({ url: URL.createObjectURL(b), pdf: b.type === "application/pdf" }); }
    catch (e) { setTrouble(e.status === 422 ? "The document can't be opened any more. Add it again." : wordsOf(e)); }
  }
  if (typing) return <div className="panel"><KycForm vendor={v} onSaved={(next) => { setTyping(false); setDoc(null); onTake(next); }} onLater={() => setTyping(false)} /></div>;
  return (
    <section aria-label="KYC" className="space-y-3 rounded-lg border border-slate-200 p-4 dark:border-slate-700">
      <div className="flex flex-wrap items-center justify-between gap-2"><h3 className="font-semibold">KYC</h3>{say && <State tone={say[0]}>{say[1]}</State>}</div>
      {trouble && <p role="alert" className={noteCls("bad")}>{trouble}</p>}
      {k.note && <p className={noteCls("warn")}>{k.note}</p>}
      {stopped && v.vendor_steps?.kyc?.note && <p className={noteCls("bad")}>{v.vendor_steps.kyc.note}</p>}
      {!k.state && <p className="soft">{k.due_on ? `Due by ${day(k.due_on)}, seven days after the vendor was added.` : "Not typed yet."}</p>}
      {k.state && !v.may_read && <p className="soft">Typed{k.by ? ` by ${k.by}` : ""}. Only they and an admin can see it.</p>}
      {t && (
        <dl className="grid grid-cols-[116px_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-[15px]">
          {[["Full name", t.full_name], ["Gender", t.gender && t.gender[0].toUpperCase() + t.gender.slice(1)], ["Father", t.father_name], ["Grandfather", t.grandfather_name], ["Nationality", t.nationality], ["Occupation", t.occupation],
            ["Permanent", t.address], ["Current", t.current_address], ["Document", [DOCUMENTS[t.document_type], t.document_number].filter(Boolean).join(", ")], ["PAN or VAT", t.pan]]
            .filter(([, x]) => x).map(([a, x]) => <div key={a} className="contents"><dt className="soft">{a}</dt><dd className="break-words">{x}</dd></div>)}
        </dl>
      )}
      {doc && (doc.pdf ? <a className="btn" href={doc.url} target="_blank" rel="noreferrer">Open the PDF</a> : <img src={doc.url} alt={`KYC document of ${v.name}`} className="max-h-[70vh] w-full rounded-lg border border-slate-200 object-contain dark:border-slate-700" />)}
      {k.state === "checked" && <p className="soft text-sm">Checked{k.checked_by ? ` by ${k.checked_by}` : ""}{k.checked_at ? ` on ${day(k.checked_at)}` : ""}. {ON_ITS_WAY[k.sent] ?? (stopped ? "" : v.vendor_state === null ? "" : "It goes to the DMS after the vendor.")}</p>}
      {why !== null ? (
        <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); run(() => api.post(`/admin/vendors/${v.id}/kyc/back`, { why })); }}>
          <label className="block text-sm font-medium">What isn't right?<textarea autoFocus required maxLength={300} rows={2} value={why} onChange={(e) => setWhy(e.target.value)} className="field" /></label>
          <div className="flex gap-2.5"><button className="btn-main" disabled={busy || !why.trim()}>Send KYC back</button><button type="button" className="btn" onClick={() => setWhy(null)}>Cancel</button></div>
        </form>
      ) : (
        <div className="flex flex-wrap gap-2.5">
          {isAdmin && (k.state === "to check" || stopped) && <button className="btn-main" disabled={busy} onClick={() => run(() => api.post(`/admin/vendors/${v.id}/kyc/check`))}>{stopped ? "Send KYC again" : "KYC is right"}</button>}
          {isAdmin && k.state === "to check" && <button className="btn" disabled={busy} onClick={() => setWhy("")}>Not right</button>}
          {k.has_document && v.may_read && <button className="btn" onClick={look}>{doc ? "Hide the document" : "Show the document"}</button>}
          {mayType && <button className="btn" onClick={() => setTyping(true)}>{k.state ? "Correct KYC" : "Add KYC"}</button>}
        </div>
      )}
    </section>
  );
}
