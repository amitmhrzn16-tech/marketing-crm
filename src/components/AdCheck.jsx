import { useEffect, useRef, useState } from "react";
import { AIM_WORDS, JUDGED, cantTell, daysOf, gotWords, markOf, money } from "../lib/adcheck.js";
import { Empty, Panel, State, noteCls } from "./ui.jsx";

const FEW = 12;

/** Which ads waste money, which are getting tired, and what to fix first. It only reads. */
export default function AdCheck({ d, busy, onSend, onDrop, onMost, onFrom }) {
  const c = d.check;
  return (
    <>
      {c ? <Result c={c} d={d} busy={busy} onMost={onMost} /> : !d.problem && <Panel><Empty>Nothing to check yet. Add a table from Ads Manager below. It works without connecting Meta.</Empty></Panel>}
      <Source d={d} busy={busy} onSend={onSend} onDrop={onDrop} onFrom={onFrom} />
    </>
  );
}

function Result({ c, d, busy, onMost }) {
  const cur = c.currency;
  const tiles = [
    [money(c.spent, cur), `spent, ${daysOf(c) || "in this file"}`],
    [money(c.waste, cur), c.waste > 0 ? `of it wasted, ${money(c.waste_running, cur)} by running ads` : "of it wasted"],
    [c.compared ? c.tired : "Not known", c.tired === 1 ? "ad getting tired" : "ads getting tired"],
    [money(c.unjudged, cur), "can't be judged yet"],
  ];
  return (
    <>
      <section aria-label="All ads together" className="panel mb-5 grid grid-cols-2 lg:grid-cols-4">
        {tiles.map(([v, w], i) => (
          <div key={i} className="border-slate-200 px-4 py-3.5 odd:border-r [&:nth-child(-n+2)]:border-b dark:border-slate-800 sm:px-5 lg:border-r lg:last:border-r-0 lg:[&:nth-child(-n+2)]:border-b-0">
            <b className={`block break-words text-[1.65rem] font-semibold leading-tight tracking-tight ${i === 1 && c.waste > 0 ? noteCls("bad") : ""}`}>{v}</b><span className="soft text-pretty text-sm">{w}</span>
          </div>
        ))}
      </section>

      <Panel title="Fix first" aside={c.fixes.length > 0 && "Most money first"}>
        {c.fixes.length === 0 && <Empty>{c.ads.length === 0 ? "No ad spent anything in this time." : "Nothing to fix in what can be judged."}</Empty>}
        <ol>
          {c.fixes.map((f, i) => (
            <li key={i} className="flex gap-4 border-t border-slate-200 px-4 py-4 first:border-t-0 dark:border-slate-800 sm:px-5">
              <b aria-hidden="true" className="w-6 shrink-0 text-center text-[1.45rem] font-semibold leading-none text-brand-600 dark:text-brand-300">{i + 1}</b>
              <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline justify-between gap-x-4"><b className="break-words font-semibold">{f.ad ?? f.title}</b>{f.waste > 0 && <span className={`font-semibold ${noteCls("bad")}`}>{money(f.waste, cur)} wasted</span>}</div>
                <p className="soft mt-0.5 text-pretty text-sm">{f.ad && <><span className="font-medium">{f.title}.</span> </>}{f.why}</p>
                <p className="mt-1.5 max-w-prose text-pretty">{f.do}</p>
              </div>
            </li>
          ))}
        </ol>
      </Panel>

      <Aims c={c} aims={d.aims} busy={busy} onMost={onMost} />
      <AllAds c={c} aims={d.aims} />

      <Panel title="What this can't tell">
        <ul className="list-disc space-y-1.5 py-4 pl-9 pr-4 text-pretty sm:pl-10 sm:pr-5">{cantTell(c).map((w) => <li key={w} className="max-w-prose">{w}</li>)}</ul>
        <p className="soft border-t border-slate-200 px-4 py-3 text-sm dark:border-slate-800 sm:px-5"><span className="block max-w-prose text-pretty">An ad is judged once it has spent what three results should cost. Wasted is what it spent above the price it is held against. Tired means people do less than in the weeks before, and the same person saw it twice or more in 7 days. These limits are ours, not Meta's.</span></p>
      </Panel>
    </>
  );
}

/** What the money was asked to bring, and the most to pay for one. */
function Aims({ c, aims, busy, onMost }) {
  if (c.aims.length === 0) return null;
  return (
    <Panel title="What the money went on">
      {c.aims.map((a) => (
        <div key={a.aim} className="grid gap-x-8 gap-y-3 border-t border-slate-200 px-4 py-4 first:border-t-0 dark:border-slate-800 sm:px-5 md:grid-cols-[minmax(0,1fr)_260px]">
          <div className="min-w-0">
            <div className="flex items-baseline justify-between gap-3"><b className="font-semibold">{AIM_WORDS[a.aim]}</b><span><b className="font-semibold">{money(a.spend, c.currency)}</b> <span className="soft text-sm">{a.share}%</span></span></div>
            <div aria-hidden="true" className="mt-1.5 h-2 overflow-hidden rounded-r bg-slate-100 dark:bg-slate-800"><div className="h-full rounded-r bg-brand-600 dark:bg-brand-400" style={{ width: `${Math.max(1, a.share)}%` }} /></div>
            <span className="soft mt-1.5 block text-sm">{a.ads} {a.ads === 1 ? "ad" : "ads"}{a.got !== null && `. ${gotWords(a, aims, c.currency)}`}</span>
          </div>
          {JUDGED.includes(a.aim) && <Most key={`${a.aim}${a.most}`} a={a} one={aims[a.aim][0]} cur={c.currency} busy={busy} onMost={onMost} />}
        </div>
      ))}
    </Panel>
  );
}

function Most({ a, one, cur, busy, onMost }) {
  const [v, setV] = useState(a.most ?? "");
  return (
    <form className="self-center" onSubmit={(e) => { e.preventDefault(); onMost(cur, a.aim, v === "" ? null : Number(v)); }}>
      <label className="text-sm font-semibold">Most you'd pay for one {one}, {cur === "NPR" ? "Rs" : cur}
        <span className="mt-1.5 flex gap-2"><input type="number" min="0.01" step="0.01" value={v} placeholder="Not set" onChange={(e) => setV(e.target.value)} className="field !mt-0 min-w-0 flex-1" /><button className="btn min-h-[46px]" disabled={busy || String(v) === String(a.most ?? "")}>Save</button></span>
      </label>
      <span className="soft mt-1 block text-sm">{a.most === null ? (a.ads === 1 ? "Not set, and there is no other ad to compare with." : "Not set, so ads are held against each other.") : "Ads are held against this."}</span>
    </form>
  );
}

function AllAds({ c, aims }) {
  const [all, setAll] = useState(false);
  const shown = all ? c.ads : c.ads.slice(0, FEW);
  return (
    <Panel title="Every ad" aside={`${c.ads.length} that spent`}>
      {shown.map((a) => {
        const [tone, words] = markOf(a);
        return (
          <div key={a.id} className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-5 gap-y-1.5 border-t border-slate-200 px-4 py-3 first:border-t-0 dark:border-slate-800 sm:grid-cols-[minmax(0,1fr)_130px_170px_170px] sm:px-5">
            <span className="min-w-0"><span className="block break-words font-semibold">{a.name}</span><span className="soft block break-words text-sm">{a.campaign}{a.on === false && ", off"}</span></span>
            <span className="justify-self-end sm:order-3 sm:justify-self-start"><State tone={tone}>{words}</State></span>
            <span className="sm:order-1"><b className="font-semibold">{money(a.spend, c.currency)}</b><span className="soft block text-sm">spent</span></span>
            <span className="text-right text-[15px] sm:order-2 sm:text-left">{a.got === null ? <span className="soft text-sm">{AIM_WORDS[a.aim]}</span> : gotWords(a, aims, c.currency)}{a.often !== null && <span className="soft block text-sm">Seen {a.often} times in 7 days</span>}</span>
          </div>
        );
      })}
      {c.ads.length > FEW && <div className="border-t border-slate-200 px-4 py-2 dark:border-slate-800 sm:px-5"><button type="button" className="btn-quiet" onClick={() => setAll(!all)}>{all ? "Show fewer" : `Show all ${c.ads.length}`}</button></div>}
    </Panel>
  );
}

function Source({ d, busy, onSend, onDrop, onFrom }) {
  const [files, setFiles] = useState([]);
  const box = useRef(null);
  const sentAt = d.file?.at;
  useEffect(() => { setFiles([]); if (box.current) box.current.value = ""; }, [sentAt]);
  return (
    <Panel title="Where the figures come from">
      {d.connected && (
        <div className="flex flex-wrap gap-2 border-b border-slate-200 px-4 py-3.5 dark:border-slate-800 sm:px-5" role="group" aria-label="Where from">
          {[["meta", "Your ad account"], ["file", "A file"]].map(([k, w]) => <button key={k} type="button" aria-pressed={d.from === k} disabled={busy} onClick={() => onFrom(k)} className={"btn " + (d.from === k ? "!border-press !bg-press !text-onpress" : "")}>{w}</button>)}
        </div>
      )}
      {d.from === "meta" && d.connected ? <p className="soft px-4 py-4 text-pretty sm:px-5">Read from Meta: the last 28 days, with the last 7 beside them. Nothing is changed there.</p> : (
        <div className="grid gap-6 p-4 sm:p-5 lg:grid-cols-2">
          <form onSubmit={(e) => { e.preventDefault(); onSend(files); }}>
            <label className="font-semibold">Tables from Ads Manager, one or two<input ref={box} type="file" multiple accept=".csv,.txt,.xlsx" className="field file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:font-semibold dark:file:bg-slate-800 dark:file:text-slate-100" onChange={(e) => setFiles([...e.target.files])} /></label>
            {files.length > 2 && <p role="alert" className={`mt-2 text-sm ${noteCls("warn")}`}>Two files at most: 28 days and 7 days.</p>}
            <button className="btn-main mt-3" disabled={busy || files.length === 0 || files.length > 2}>{busy ? "Reading" : "Check these ads"}</button>
            {d.file && <p className="soft mt-4 break-words text-sm">Last read: {d.file.names.join(", ")}{d.file.by && `, added by ${d.file.by}`}. <button type="button" className="font-semibold text-brand-600 hover:underline dark:text-brand-300" disabled={busy} onClick={onDrop}>Remove its figures</button></p>}
          </form>
          <div>
            <h4 className="font-semibold">How to get the tables</h4>
            <ol className="mt-1.5 list-decimal space-y-1.5 pl-5 text-pretty text-[15px]">
              <li>In Ads Manager, in English, open the tab <b className="font-semibold">Ads</b>.</li>
              <li>Choose <b className="font-semibold">Last 28 days</b>, and the columns <b className="font-semibold">Performance and clicks</b>.</li>
              <li>Press <b className="font-semibold">Export</b>, then <b className="font-semibold">Export table data</b>, as CSV or Excel.</li>
              <li>Do the same for <b className="font-semibold">Last 7 days</b>. Only with both can tired ads be seen.</li>
            </ol>
          </div>
        </div>
      )}
    </Panel>
  );
}
