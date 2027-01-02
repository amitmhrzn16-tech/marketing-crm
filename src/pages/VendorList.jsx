import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { WITHIN, buttonOf, lineOf, stateOf, whyOf } from "../lib/vendorList.js";
import { Empty, Loading, Page, Panel, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const FIRST = 50;

/** Vendors that send parcels but have no record here: who is added, and the few a person has to settle. */
export default function VendorList() {
  const [r, setR] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [busy, setBusy] = useState(false);
  const [all, setAll] = useState(false);

  const load = useCallback(() => api.get("/admin/vendor-list").then(setR).catch((e) => setTrouble(wordsOf(e))), []);
  useEffect(() => { load(); }, [load]);

  async function run(what) {
    setBusy(true); setTrouble("");
    try { setR(await what()); } catch (e) { const words = wordsOf(e); await load(); setTrouble(words); } finally { setBusy(false); }
  }

  if (!r) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  return <VendorListView r={r} trouble={trouble} busy={busy} run={run} all={all} onAll={() => setAll(true)} />;
}

/** The page once its list is there. */
export function VendorListView({ r, trouble, busy, run, all, onAll }) {
  const [tone, words] = stateOf(r);
  const press = buttonOf(r);
  const settle = (name, as, client_id) => run(() => api.post("/admin/vendor-list/settle", { name, as, client_id }));
  const go = () => run(() => api.post("/admin/vendor-list", { count: r.add.length }));
  const shown = all ? r.add : r.add.slice(0, FIRST);

  return (
    <Page about={<span className={tone === "none" ? "soft" : noteCls(tone)}>{words}</span>}
      action={<div className="flex w-full flex-wrap gap-2.5 sm:w-auto">
        {press && <button type="button" className="btn-main w-full whitespace-normal sm:w-auto" disabled={busy} onClick={go}>{busy ? "Working" : press}</button>}
        {r.on && <button type="button" className="btn w-full sm:w-auto" disabled={busy} onClick={() => run(() => api.patch("/admin/vendor-list", { on: false }))}>Pause</button>}
      </div>}>
      <Trouble>{trouble}</Trouble>
      <p className="soft mb-4 max-w-prose text-pretty text-[15px]">These vendors send parcels already but have no record here, so their chats aren't read and nobody can note a visit. Adding them sends no message and makes nothing in accounting or the DMS.</p>
      <label className="mb-5 block max-w-xs text-[15px] font-medium">Vendors with a parcel in the last
        <select className="field" value={r.within} disabled={busy} onChange={(e) => run(() => api.patch("/admin/vendor-list", { within: Number(e.target.value) }))}>
          {r.within_all.map((d) => <option key={d} value={d}>{WITHIN[d]}</option>)}
        </select>
      </label>

      {r.ask.length > 0 && (
        <Panel title="Settle these yourself" aside={r.ask.length}>
          {r.ask.map((a) => (
            <div key={a.name} className="panel-row flex-wrap">
              <div className="min-w-0 flex-1 basis-64">
                <span className="block break-words font-semibold">{a.name}</span>
                <span className="soft block text-sm">{lineOf(a)}</span>
                <span className={`mt-0.5 block text-pretty text-sm ${noteCls("warn")}`}>{whyOf(a)}</span>
              </div>
              <div className="flex flex-wrap gap-2">
                {a.close.filter((c) => c.id).map((c) => <button key={c.id} type="button" className="btn whitespace-normal" disabled={busy} onClick={() => settle(a.name, "same", c.id)}>Same as {c.name} ({c.mobile})</button>)}
                <button type="button" className="btn" disabled={busy} onClick={() => settle(a.name, "own")}>A shop of its own</button>
                <button type="button" className="btn-quiet" disabled={busy} onClick={() => settle(a.name, "out")}>Leave out</button>
              </div>
            </div>
          ))}
        </Panel>
      )}

      <Panel title={r.on ? "Added next" : "Would be added"} aside={r.add.length}>
        {r.add.length === 0 && <Empty>Everybody with a parcel in this time is listed.</Empty>}
        {shown.map((v) => (
          <div key={v.name} className="panel-row flex-wrap">
            <div className="min-w-0 flex-1 basis-64">
              <span className="block break-words font-semibold">{v.name}</span>
              <span className="soft block text-sm">{lineOf(v)}</span>
            </div>
            <button type="button" className="btn-quiet" disabled={busy} onClick={() => settle(v.name, "out")}>Leave out</button>
          </div>
        ))}
        {!all && r.add.length > FIRST && <div className="panel-row"><button type="button" className="btn" onClick={onAll}>Show all {r.add.length}</button></div>}
      </Panel>

      {r.shared.length > 0 && (
        <Panel title="Same number as another" aside="One record for both">
          {r.shared.map((v) => <div key={v.name} className="panel-row"><p className="min-w-0 flex-1 break-words"><b className="font-semibold">{v.name}</b> <span className="soft">goes with {v.with}, which has the same number.</span></p></div>)}
        </Panel>
      )}

      {(r.listed > 0 || r.out.length > 0 || r.older > 0) && (
        <Panel title="Beside these">
          <div className="space-y-1.5 px-4 py-4 text-pretty text-[15px] sm:px-5">
            {r.listed > 0 && <p>{r.listed.toLocaleString("en-IN")} listed so far. <Link className="font-medium underline" to="/admin/vendors?show=listed">See them</Link></p>}
            {r.older > 0 && <p className="soft">{r.older.toLocaleString("en-IN")} sent their last parcel longer ago, or never sent one. Each is added the day it sends again.</p>}
            {r.out.length > 0 && <p className="soft break-words">Left out: {r.out.join(", ")}.</p>}
          </div>
        </Panel>
      )}
    </Page>
  );
}
