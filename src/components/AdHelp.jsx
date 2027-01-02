import { useEffect, useMemo, useState } from "react";
import { AIM_WORDS, CHANGES, JUDGED, costOf, money, planOf, winnerOf } from "../lib/adcheck.js";
import { ABOUT, STEPS, WAYS, adOf, lookOver } from "../lib/adwords.js";
import { Empty, Panel, State } from "./ui.jsx";

/** Help with an ad's words and with testing one thing at a time. Makes no ad. */
export default function AdHelp({ d }) {
  return (
    <>
      <Words />
      <PlanTest d={d} />
      {d.check && <Winner c={d.check} aims={d.aims} />}
    </>
  );
}

const Pick = ({ label, value, onChange, of }) => (
  <label className="min-w-0 font-semibold">{label}<select value={value} onChange={(e) => onChange(e.target.value)} className="field">{Object.entries(of).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></label>
);
const labels = (of) => Object.fromEntries(Object.entries(of).map(([k, x]) => [k, x.label]));

function CopyIt({ text, children }) {
  const [done, setDone] = useState(false);
  async function copy() {
    try { await navigator.clipboard.writeText(text); setDone(true); setTimeout(() => setDone(false), 2500); } catch { /* the text can still be marked by hand */ }
  }
  return <button type="button" className="btn" onClick={copy}>{done ? "Copied" : children}</button>;
}

function Words() {
  const [v, setV] = useState({ about: "late", way: "problem", step: "chats" });
  const ad = useMemo(() => adOf(v.about, v.way, v.step), [v]);
  const [text, setText] = useState(ad.ne);
  useEffect(() => setText(ad.ne), [ad]);
  const says = lookOver(text);
  const on = (k) => (x) => setV({ ...v, [k]: x });
  return (
    <Panel title="Words for an ad to shops">
      <div className="grid gap-4 border-b border-slate-200 p-4 dark:border-slate-800 sm:grid-cols-3 sm:p-5">
        <Pick label="What shops struggle with" value={v.about} onChange={on("about")} of={labels(ABOUT)} />
        <Pick label="How to build it" value={v.way} onChange={on("way")} of={labels(WAYS)} />
        <Pick label="What they should do" value={v.step} onChange={on("step")} of={labels(STEPS)} />
      </div>
      <div className="grid gap-6 p-4 sm:p-5 lg:grid-cols-2">
        <div className="min-w-0">
          <label className="font-semibold">The ad. Change it, or paste one of yours<textarea rows={9} maxLength={2200} value={text} onChange={(e) => setText(e.target.value)} className="field" /></label>
          <div className="mt-3 flex flex-wrap gap-2.5"><CopyIt text={text}>Copy the words</CopyIt>{text !== ad.ne && <button type="button" className="btn-quiet" onClick={() => setText(ad.ne)}>Back to the suggestion</button>}</div>
          <p className="soft mt-3 text-pretty text-sm">{WAYS[v.way].when}</p>
        </div>
        <div className="min-w-0 space-y-5">
          <div>
            <h4 className="font-semibold">Before you pay for it</h4>
            <ul aria-live="polite" className="mt-1.5 space-y-2">
              {says.length === 0 && <li><State tone={text.trim() ? "ok" : "none"}>{text.trim() ? "Nothing found to fix" : "No words yet"}</State></li>}
              {says.map(([tone, words]) => <li key={words} className="flex items-start gap-2.5 text-[15px]"><span className="mt-px w-16 shrink-0"><State tone={tone === "warn" ? "warn" : "none"}>{tone === "warn" ? "Fix" : "Check"}</State></span><span className="min-w-0 text-pretty">{words}</span></li>)}
            </ul>
          </div>
          <dl className="space-y-3 text-[15px]">
            <div><dt className="font-semibold">Headline</dt><dd>{ad.head[0]} <span className="soft block text-sm">{ad.head[1]}</span></dd></div>
            {ad.ready && <div><dt className="font-semibold">Ready first message in the chat</dt><dd>{ad.ready[0]} <span className="soft block text-sm">{ad.ready[1]}</span></dd></div>}
            <div><dt className="font-semibold">The suggestion in English</dt><dd className="soft whitespace-pre-line text-sm">{ad.en}</dd></div>
          </dl>
        </div>
      </div>
    </Panel>
  );
}

function PlanTest({ d }) {
  const c = d.check;
  const cur = c?.currency ?? "NPR";
  const ads = c ? c.ads.filter((a) => JUDGED.includes(a.aim)) : [];
  const [v, setV] = useState({ change: "line", ad: "", each: "", aDay: "" });
  const on = (k) => (e) => setV({ ...v, [k]: e.target.value });
  const ad = ads.find((a) => a.id === v.ad);
  const aim = ad?.aim ?? "chats";
  const known = ad?.each ?? c?.aims.find((a) => a.aim === aim)?.each ?? null;
  const each = v.each === "" ? known : Number(v.each);
  const plan = planOf({ change: v.change, ad: ad?.name, each, aDay: Number(v.aDay), cur, aim }, d.aims);
  const one = d.aims[aim][0];
  return (
    <Panel title="Plan a test">
      <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-4">
        {ads.length > 0 && <label className="min-w-0 font-semibold">Ad to beat<select value={v.ad} onChange={on("ad")} className="field"><option value="">Any ad</option>{ads.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</select></label>}
        <label className="min-w-0 font-semibold">What to change<select value={v.change} onChange={on("change")} className="field">{Object.entries(CHANGES).map(([k, [w]]) => <option key={k} value={k}>{w}</option>)}</select></label>
        <label className="font-semibold">One {one} costs now, {cur === "NPR" ? "Rs" : cur}<input type="number" min="0.01" step="0.01" value={v.each} placeholder={known ? String(Math.round(known * 100) / 100) : "For example 120"} onChange={on("each")} className="field" /></label>
        <label className="font-semibold">Money a day for both, {cur === "NPR" ? "Rs" : cur}<input type="number" min="1" step="0.01" value={v.aDay} placeholder="For example 1000" onChange={on("aDay")} className="field" /></label>
      </div>
      {!plan && <Empty>Fill in the price and the money a day, and the plan appears here.</Empty>}
      {plan && (
        <div className="grid gap-6 border-t border-slate-200 p-4 dark:border-slate-800 sm:p-5 lg:grid-cols-2">
          <div className="min-w-0">
            <h4 className="font-semibold">The plan</h4>
            <p className="mt-1.5 whitespace-pre-line break-words text-pretty text-[15px]">{plan.text}</p>
            <div className="mt-3"><CopyIt text={plan.text}>Copy the plan</CopyIt></div>
          </div>
          <div className="min-w-0">
            <h4 className="font-semibold">What a clear answer costs</h4>
            <dl className="mt-1.5 space-y-2">
              {costOf(each, Number(v.aDay)).map((x) => <div key={x.times} className="flex flex-wrap items-baseline justify-between gap-x-4 border-b border-slate-200 pb-2 text-[15px] last:border-b-0 dark:border-slate-800"><dt>{x.times === 2 ? "To see that B is twice as good" : "To see that B is 50% better"}</dt><dd><b className="font-semibold">{money(x.total, cur)}</b> <span className="soft text-sm">in {x.days} days</span></dd></div>)}
            </dl>
            {!plan.enough && <p className="mt-3 text-pretty text-sm"><State tone="warn">Too little money a day</State> <span className="mt-1 block">It would take {plan.pick.days} days, and ads change in that time. Use more money a day, or don't test and simply run the better idea.</span></p>}
            <p className="soft mt-3 text-pretty text-sm">Small differences can't be seen with little money. So test a really different idea, not another colour.</p>
          </div>
        </div>
      )}
    </Panel>
  );
}

function Winner({ c, aims }) {
  const ads = c.ads.filter((a) => JUDGED.includes(a.aim));
  const [pair, setPair] = useState(["", ""]);
  const [a, b] = pair.map((id) => ads.find((x) => x.id === id));
  const said = winnerOf(a, b, aims, c.currency);
  if (ads.length < 2) return null;
  return (
    <Panel title="Which of two ads won">
      <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5">
        {[0, 1].map((i) => <label key={i} className="min-w-0 font-semibold">{i ? "Against" : "This ad"}<select value={pair[i]} onChange={(e) => setPair(pair.map((x, j) => (j === i ? e.target.value : x)))} className="field"><option value="">Choose an ad</option>{ads.map((x) => <option key={x.id} value={x.id} disabled={x.id === pair[1 - i]}>{x.name}, {AIM_WORDS[x.aim].toLowerCase()}</option>)}</select></label>)}
        <p role="status" className="sm:col-span-2">{said ? <><State tone={said[0]}>{{ ok: "A winner", run: "Wait", none: "No winner" }[said[0]]}</State> <span className="mt-1 block max-w-prose break-words text-pretty">{said[1]}</span></> : <span className="soft">Over the whole time in the figures above it. Both should have run on the same days.</span>}</p>
      </div>
    </Panel>
  );
}
