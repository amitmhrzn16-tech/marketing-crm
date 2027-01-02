import { useCallback, useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { GROUPS, SINCE, readingOf, ruleWords, togetherWords } from "../lib/activity.js";
import { rupees } from "../lib/care.js";
import { TrendRow } from "../components/vendors/Trend.jsx";
import { Empty, Loading, Page, Panel, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const TILES = ["stopped", "falling", "low", "slow"];
const ORDERS = { "": "Most important first", longest: "Longest without a parcel", recent: "Sent most recently", name: "By name" };

/** Vendors that stopped sending, and those whose parcels are low or falling, with the DMS's own counts. */
export default function VendorActivity() {
  const { user } = useAuth();
  const admin = user.role === "admin";
  const [at, setAt] = useSearchParams();
  const show = at.get("show") ?? "stopped";
  const [since, setSince] = useState("");
  const [order, setOrder] = useState("");
  const [q, setQ] = useState("");
  const [page, setPage] = useState(1);
  const [r, setR] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [setting, setSetting] = useState(false);

  const query = (more) => new URLSearchParams({ show, since, order, q, ...more });
  const load = useCallback(() => api.get(`/vendor-activity?${query({ page })}`).then((x) => { setR(x); setTrouble(""); }).catch((e) => setTrouble(wordsOf(e))), [show, since, order, q, page]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { const t = setTimeout(load, q ? 250 : 0); return () => clearTimeout(t); }, [load, q]);

  if (!r) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  const [tone, words] = readingOf(r.state, admin);
  const pick = (k) => { setAt(k === "stopped" ? {} : { show: k }, { replace: true }); setSince(""); setPage(1); };
  const first = (set) => (e) => { set(e.target.value); setPage(1); };
  const empty = r.counts[""] === 0;
  const save = () => api.download(`/vendor-activity/download?${query()}`, `vendors-${show || "all"}.csv`).catch(() => setTrouble("The list couldn't be downloaded. Try again."));

  return (
    <Page about={<span className={tone === "warn" ? noteCls(tone) : "soft"}>{words}</span>}
      action={!r.state.on && admin ? <Link className="btn-main w-full sm:w-auto" to="/admin/connections">Switch it on</Link> : !empty && <button type="button" className="btn w-full sm:w-auto" onClick={save}>Download the list</button>}>
      <Trouble>{trouble}</Trouble>
      {empty ? <Panel><Empty>{r.state.on ? "No vendors read yet. The DMS is read from 8 AM to 10 PM, and they come within an hour of that." : words}</Empty></Panel> : (
        <>
          <section aria-label="Groups of vendors" className="panel mb-3 grid grid-cols-2 sm:flex">
            {TILES.map((k) => (
              <button key={k} type="button" aria-pressed={show === k} onClick={() => pick(k)}
                className={"min-w-0 flex-1 border-slate-200 px-4 py-3.5 text-left odd:border-r [&:nth-child(-n+2)]:border-b dark:border-slate-800 sm:border-r sm:px-5 sm:last:border-r-0 sm:[&:nth-child(-n+2)]:border-b-0 " +
                  (show === k ? "bg-sun-pale dark:bg-slate-800" : "hover:bg-slate-50 dark:hover:bg-slate-800/60")}>
                <b className="block text-[1.65rem] font-semibold leading-tight tracking-tight">{r.counts[k].toLocaleString("en-IN")}</b>
                <span className="soft text-sm">{GROUPS[k][2]}</span>
              </button>
            ))}
          </section>
          <p className="soft mb-5 text-pretty text-[15px]">{togetherWords(r.all)}</p>

          <div className="mb-4 grid gap-2.5 sm:grid-cols-[minmax(0,1fr)_230px_230px]">
            <input type="search" aria-label="Search vendors" placeholder="Shop or number" value={q} onChange={first(setQ)} className="field !mt-0" />
            <select aria-label="Show" value={show} onChange={(e) => pick(e.target.value)} className="field !mt-0">
              {["", ...Object.keys(GROUPS)].filter((k) => k === "" || k === show || r.counts[k] > 0).map((k) => <option key={k} value={k}>{k ? GROUPS[k][2] : "All vendors"} ({r.counts[k]})</option>)}
            </select>
            <select aria-label="Order" value={order} onChange={first(setOrder)} className="field !mt-0">
              {Object.entries(ORDERS).map(([k, w]) => <option key={k} value={k}>{w}</option>)}
            </select>
          </div>
          {show === "stopped" && (
            <div role="group" aria-label="How long ago" className="mb-4 flex flex-wrap gap-2">
              {["", "3", "6", "12", "more"].map((k) => (
                <button key={k} type="button" aria-pressed={since === k} onClick={() => { setSince(k); setPage(1); }} className={"btn " + (since === k ? "!border-brand-600 !bg-sun-pale dark:!border-brand-300 dark:!bg-slate-800" : "")}>
                  {k ? `${SINCE[k][0].toUpperCase()}${SINCE[k].slice(1)} (${r.since[k]})` : "Any time"}
                </button>
              ))}
            </div>
          )}

          <Panel title={show ? GROUPS[show][2] : "All vendors"} aside={show === "stopped" ? (order === "" ? "Biggest senders first" : ORDERS[order]) : "30 days before, then last 30"}>
            {r.data.length === 0 && <Empty>No vendor fits this.</Empty>}
            {r.data.map((v) => <TrendRow key={v.name} v={v} base={`/${user.role}`} money={rupees} />)}
          </Panel>
          {r.last_page > 1 && (
            <div className="mb-5 flex items-center justify-between gap-3">
              <span className="soft text-sm">Page {r.page} of {r.last_page}, {r.total} vendors</span>
              <div className="flex gap-2">
                <button className="btn" disabled={page <= 1} onClick={() => setPage(page - 1)}>Back</button>
                <button className="btn" disabled={page >= r.last_page} onClick={() => setPage(page + 1)}>Next</button>
              </div>
            </div>
          )}

          <Panel title="How a vendor lands in a group" aside={admin && !setting && <button type="button" className="btn-quiet" onClick={() => setSetting(true)}>Change</button>}>
            <dl className="space-y-1.5 px-4 py-4 text-[15px] sm:px-5">
              {ruleWords(r.limits).map(([name, rule]) => <div key={name}><dt className="inline font-semibold">{name}: </dt><dd className="soft inline">{rule}</dd></div>)}
            </dl>
            {setting && <Limits limits={r.limits} onDone={(x) => { setSetting(false); if (x) load(); }} />}
          </Panel>
        </>
      )}
    </Page>
  );
}

function Limits({ limits, onDone }) {
  const [f, setF] = useState(limits);
  const [busy, setBusy] = useState(false);
  const [trouble, setTrouble] = useState("");
  const save = async (e) => {
    e.preventDefault();
    setBusy(true);
    try { await api.patch("/admin/vendor-activity", Object.fromEntries(Object.entries(f).map(([k, v]) => [k, Number(v)]))); onDone(true); } catch (x) { setTrouble(wordsOf(x)); setBusy(false); }
  };
  return (
    <form onSubmit={save} className="border-t border-slate-200 px-4 py-4 dark:border-slate-800 sm:px-5">
      <Trouble>{trouble}</Trouble>
      <div className="grid gap-4 sm:grid-cols-3">
        {[["stopped_after", "Stopped after days", 7, 365], ["falling_by", "Sending less by percent", 10, 90], ["low_under", "Few parcels: fewer than", 1, 500]].map(([k, label, min, max]) => (
          <label key={k} className="block text-[15px] font-medium">{label}<input type="number" required min={min} max={max} value={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.value })} className="field" /></label>
        ))}
      </div>
      <div className="mt-4 flex flex-wrap gap-2.5"><button className="btn-main" disabled={busy}>Save</button><button type="button" className="btn" onClick={() => onDone(false)}>Leave as it was</button></div>
    </form>
  );
}
