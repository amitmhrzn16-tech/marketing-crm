import { useCallback, useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../../lib/api";
import { useAuth } from "../../context/AuthContext.jsx";
import { MODES, daysWords, isGoing, owner, sayFound, stateOf, stepOf } from "../../lib/vendors.js";
import Icon from "../Icon.jsx";
import { State, Trouble, noteCls, wordsOf } from "../ui.jsx";
import CareBlock from "./CareBlock.jsx";
import KycBlock from "./KycBlock.jsx";
import VendorForm from "./VendorForm.jsx";

const day = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });
const DOT = { ok: "border-emerald-600 bg-emerald-600", run: "border-brand-600 bg-brand-600", warn: "border-amber-700 bg-amber-100", bad: "border-rose-700 bg-rose-100", none: "border-slate-500 bg-white dark:bg-slate-900" };

/** One vendor from the side: its details, where it is, and what somebody can do about it. */
export default function VendorPanel({ vendor, setup, onClose, onChanged }) {
  const { user } = useAuth();
  const isAdmin = user.role === "admin";
  const [v, setV] = useState(vendor);
  const [editing, setEditing] = useState(false);
  const [why, setWhy] = useState(null);
  const [found, setFound] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [busy, setBusy] = useState(false);
  const box = useRef(null);
  const waiting = v.vendor_state === "waiting";

  useEffect(() => { box.current.showModal(); }, []);
  const take = useCallback((next) => { setV(next); onChanged(next); }, [onChanged]);
  // A list holds no bank or KYC details, so they come with the vendor itself.
  const [whole, setWhole] = useState(false);
  useEffect(() => { api.get(`/vendors/${vendor.id}`).then((next) => { setV(next); setWhole(true); }).catch((e) => setTrouble(wordsOf(e))); }, [vendor.id]);

  // The admin sees what is there already before saying yes.
  useEffect(() => {
    if (!waiting || !isAdmin) { setFound(null); return; }
    api.post("/vendors/check", { name: v.name, mobile: v.mobile, id: v.id }).then(setFound).catch(() => setFound(null));
  }, [waiting, isAdmin, v.id, v.name, v.mobile]);

  // While it is on its way, look again.
  useEffect(() => {
    if (!isGoing(v) && !isGoing({ vendor_state: v.kyc?.sent })) return;
    const t = setInterval(() => api.get(`/vendors/${v.id}`).then(take).catch(() => {}), 10_000);
    return () => clearInterval(t);
  }, [v, take]);

  async function run(what) {
    setBusy(true); setTrouble("");
    try { take(await what()); setWhy(null); } catch (e) { setTrouble(wordsOf(e)); } finally { setBusy(false); }
  }

  async function save(typed) {
    const saved = await api.patch(`/vendors/${v.id}`, typed);
    take(saved); setEditing(false);
    // Correcting one that stopped is done to send it on.
    if (saved.vendor_state === "needs a person") await run(() => api.post(`/admin/vendors/${v.id}/again`));
  }

  const [tone, words] = stateOf(v);
  const mode = setup?.on ? MODES[setup.mode] : null;
  const canEdit = ["incomplete", "back", "waiting"].includes(v.vendor_state) || (isAdmin && v.vendor_state === "needs a person");
  const lines = [
    ["ok", `Asked${v.asked_by ? ` by ${v.asked_by}` : ""}`, day(v.created_at)],
    v.vendor_approved_at ? ["ok", `Approved${v.approved_by ? ` by ${v.approved_by}` : ""}`, day(v.vendor_approved_at)] : [waiting ? "warn" : "none", waiting ? "Waits for an admin's yes" : "Not approved yet", ""],
    ...["accounting", "dms"].map((p) => stepOf(v, p) ?? ["none", `Not yet in ${p === "dms" ? "the DMS" : "accounting"}`, ""]),
  ];

  return (
    <dialog ref={box} aria-label={v.name} onClose={onClose} onClick={(e) => e.target === box.current && box.current.close()}
      className="m-0 ml-auto h-full max-h-none w-[min(560px,100%)] max-w-none overflow-y-auto border-l border-slate-200 bg-white p-0 text-slate-900 backdrop:bg-slate-950/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
      <div className="grid gap-5 p-5 pb-10 pt-[max(1.25rem,env(safe-area-inset-top))]">
        <header className="flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h2 className="break-words text-xl font-semibold tracking-tight">{v.name}</h2>
            <div className="mt-1.5"><State tone={tone}>{words}</State></div>
          </div>
          <button onClick={() => box.current.close()} aria-label="Close" className="grid h-11 w-11 shrink-0 place-items-center rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800"><Icon name="close" /></button>
        </header>
        <Trouble>{trouble}</Trouble>
        {v.vendor_note && <p className="rounded-lg bg-amber-100 px-3.5 py-3 text-amber-900 dark:bg-amber-950 dark:text-amber-200">{v.vendor_note}</p>}
        {v.missing.length > 0 && <p className={noteCls("warn")}>{v.missing.join(" ")}</p>}

        {editing ? (
          <div className="panel"><VendorForm start={v} id={v.id} setup={setup} saveWords={v.vendor_state === "needs a person" ? "Save and try again" : "Send for approval"} onSave={save} onCancel={() => setEditing(false)} /></div>
        ) : (
          <>
            <dl className="grid grid-cols-[96px_minmax(0,1fr)] gap-x-3 gap-y-2 text-[15px]">
              {[["Owner", owner(v)], ["Mobile", v.mobile], ["Email", v.email], ["City", v.city], ["Branch", v.branch], ["Sells", v.business_type], ["Pickup", v.address], ["Postal code", v.postal_code], ["Second phone", v.other_phone],
                ["COD days", daysWords(v.cod_days)], ["Bank", v.bank ? [v.bank.name, v.bank.branch, v.bank.holder, v.bank.number].filter(Boolean).join(", ") : v.has_bank ? "Given. Only an admin or who added this vendor sees it." : ""]]
                .filter(([, x]) => x).map(([k, x]) => <div key={k} className="contents"><dt className="soft">{k}</dt><dd className="break-words">{x}</dd></div>)}
            </dl>

            {v.vendor_state !== null && (
              <ol className="space-y-0">
                {lines.map(([t, w, note], i) => (
                  <li key={i} className="relative pb-5 pl-8 last:pb-0">
                    {i < lines.length - 1 && <span aria-hidden="true" className="absolute -bottom-1 left-[7px] top-3 w-0.5 bg-slate-200 dark:bg-slate-700" />}
                    <span aria-hidden="true" className={`absolute left-0 top-1 h-4 w-4 rounded-full border-2 ${DOT[t]}`} />
                    <span className="font-medium">{w}</span>
                    {note && <span className="soft block text-sm">{note}</span>}
                  </li>
                ))}
              </ol>
            )}

            {whole && <KycBlock v={v} isAdmin={isAdmin} onTake={take} />}
            <CareBlock id={v.id} />

            {waiting && isAdmin && (
              <div className="space-y-1.5">
                {sayFound(found).map(([t, w]) => <p key={w} className={noteCls(t)}>{w}</p>)}
                {found && sayFound(found).length === 0 && <p className={noteCls("ok")}>Not found in accounting or the DMS, so it is new.</p>}
                {mode && <p className="soft">{mode[1]}: {mode[2]}</p>}
                {setup?.problem && <p className={noteCls("warn")}>{setup.problem} Your yes is kept, and it is handed over as soon as accounting answers.</p>}
              </div>
            )}

            {why !== null ? (
              <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); run(() => api.post(`/admin/vendors/${v.id}/back`, { why })); }}>
                <label className="block text-sm font-medium">What should be changed?
                  <textarea autoFocus required maxLength={300} rows={3} value={why} onChange={(e) => setWhy(e.target.value)} className="field" />
                </label>
                <div className="flex gap-2.5"><button className="btn-main" disabled={busy || !why.trim()}>Send back</button><button type="button" className="btn" onClick={() => setWhy(null)}>Cancel</button></div>
              </form>
            ) : (
              <div className="flex flex-wrap gap-2.5">
                {waiting && isAdmin && <button className="btn-main" disabled={busy || setup?.mode === "off" && !setup?.problem} onClick={() => run(() => api.post(`/admin/vendors/${v.id}/approve`))}>{busy ? "Sending" : "Approve"}</button>}
                {waiting && isAdmin && <button className="btn" disabled={busy} onClick={() => setWhy("")}>Send back</button>}
                {isAdmin && v.vendor_state === "needs a person" && <button className="btn-main" disabled={busy} onClick={() => run(() => api.post(`/admin/vendors/${v.id}/again`))}>Try again</button>}
                {isAdmin && v.vendor_state === "practised" && setup?.mode === "live" && <button className="btn-main" disabled={busy} onClick={() => confirm(`Make ${v.name} in accounting and the DMS now?`) && run(() => api.post(`/admin/vendors/${v.id}/again`))}>Make it for real</button>}
                {canEdit && whole && <button className={["incomplete", "back"].includes(v.vendor_state) ? "btn-main" : "btn"} onClick={() => setEditing(true)}>{v.vendor_state === "incomplete" ? "Add the details" : "Correct the details"}</button>}
                <Link className="btn-quiet" to={`/${user.role}/clients/${v.id}`}>Open the full record</Link>
              </div>
            )}
          </>
        )}
      </div>
    </dialog>
  );
}
