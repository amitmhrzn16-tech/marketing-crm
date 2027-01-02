import { useCallback, useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { api } from "../lib/api";
import { broughtOf, dailyOf, goalOf, money, stateOf, together } from "../lib/ads.js";
import AdCheck from "../components/AdCheck.jsx";
import AdHelp from "../components/AdHelp.jsx";
import Icon from "../components/Icon.jsx";
import Switch from "../components/Switch.jsx";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const WHEN = { last_7d: "Last 7 days", last_30d: "Last 30 days" };

const VIEWS = { campaigns: "Campaigns", check: "Ad check", words: "Words and tests" };

/** Facebook and Instagram ads: the campaigns, which ads waste money, and help with words and tests. */
export default function Ads() {
  const [params, setParams] = useSearchParams();
  const see = VIEWS[params.get("see")] ? params.get("see") : "campaigns";
  const tabs = (
    <div className="mb-5 flex flex-wrap gap-2" role="group" aria-label="What to see">
      {Object.entries(VIEWS).map(([k, w]) => <button key={k} type="button" aria-pressed={see === k} onClick={() => setParams(k === "campaigns" ? {} : { see: k })} className={"btn " + (see === k ? "!border-press !bg-press !text-onpress" : "")}>{w}</button>)}
    </div>
  );
  return see === "campaigns" ? <Campaigns tabs={tabs} /> : <Checked see={see} tabs={tabs} />;
}

/** The two views that go by the check of single ads. */
function Checked({ see, tabs }) {
  const [d, setD] = useState(null);
  const [busy, setBusy] = useState(false);
  const [trouble, setTrouble] = useState("");
  const run = useCallback(async (does) => {
    setBusy(true); setTrouble("");
    try { setD(await does()); } catch (e) { setTrouble(wordsOf(e)); } finally { setBusy(false); }
  }, []);
  useEffect(() => { run(() => api.get("/admin/ads/check")); }, [run]);
  function send(files) {
    const form = new FormData();
    for (const f of files) form.append("files[]", f);
    run(() => api.post("/admin/ads/check/file", form));
  }
  const live = d?.connected && d.from === "meta";
  return (
    <Page about={see === "check" ? "Which ads waste money, which people are tired of, and what to fix first. It changes no ad." : "Words for your next ad, and a fair test of one change at a time. It makes no ad."}
      action={live && see === "check" && <button className="btn w-full sm:w-auto" disabled={busy} onClick={() => run(() => api.get("/admin/ads/check?fresh=1"))}>{busy ? "Asking Meta" : "Read again"}</button>}>
      {tabs}
      <Trouble>{trouble || d?.problem}</Trouble>
      {!d && !trouble && <Loading />}
      {d && see === "words" && <AdHelp d={d} />}
      {d && see === "check" && <AdCheck d={d} busy={busy} onSend={send} onDrop={() => run(() => api.del("/admin/ads/check/file"))} onFrom={(from) => run(() => api.get(`/admin/ads/check?from=${from}`))}
        onMost={(currency, aim, most) => run(() => api.patch("/admin/ads/check", { currency, aim, most, from: d.from }))} />}
    </Page>
  );
}

/** The campaigns: what they spend and bring, and what may be changed from here. */
function Campaigns({ tabs }) {
  const [d, setD] = useState(null);
  const [when, setWhen] = useState("last_7d");
  const [open, setOpen] = useState(null);
  const [busy, setBusy] = useState(false);
  const [trouble, setTrouble] = useState("");

  const run = useCallback(async (does) => {
    setBusy(true); setTrouble("");
    try { setD(await does()); return true; } catch (e) { setTrouble(wordsOf(e)); return false; } finally { setBusy(false); }
  }, []);
  useEffect(() => { run(() => api.get("/admin/ads")); }, [run]);

  if (!d) return <Page>{tabs}<Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  if (!d.connected) return <Page action={<Link className="btn-main w-full sm:w-auto" to="/admin/connections">Connect Meta ads</Link>} about="Your Facebook and Instagram campaigns, with what they spend and bring.">{tabs}<Panel><Empty>Not connected yet. It needs your ad account number and a token from Meta Business Settings. The steps are under Connections. The ad check also works without it, from a file.</Empty></Panel></Page>;

  const cur = d.account?.currency ?? "";
  const sum = together(d.campaigns, when);
  return (
    <Page about={d.account && <>{d.account.name}{!d.account.active && <span className={noteCls("warn")}>. Meta says this ad account is not active.</span>}</>}
      action={<button className="btn w-full sm:w-auto" disabled={busy} onClick={() => run(() => api.get("/admin/ads?fresh=1"))}>{busy ? "Asking Meta" : "Read again"}</button>}>
      {tabs}
      <Trouble>{trouble || d.problem}</Trouble>
      {d.account && (
        <>
          <div className="mb-3 flex gap-2" role="group" aria-label="Time">{Object.entries(WHEN).map(([k, w]) => <button key={k} aria-pressed={when === k} onClick={() => setWhen(k)} className={"btn " + (when === k ? "!border-press !bg-press !text-onpress" : "")}>{w}</button>)}</div>
          <section aria-label="All campaigns together" className="panel mb-5 grid grid-cols-2 sm:grid-cols-4">
            {[[money(sum.spend, cur), "spent"], [sum.leads.toLocaleString("en-IN"), "leads from forms"], [sum.chats.toLocaleString("en-IN"), "chats started"], [d.campaigns.filter((c) => c.on).length, "campaigns on"]].map(([v, w]) => (
              <div key={w} className="border-b border-r border-slate-200 px-4 py-3.5 dark:border-slate-800 sm:border-b-0 sm:px-5 sm:last:border-r-0"><b className="block break-words text-[1.65rem] font-semibold leading-tight tracking-tight">{v}</b><span className="soft text-sm">{w}</span></div>
            ))}
          </section>
          <Panel title="Campaigns">
            {d.campaigns.length === 0 && <Empty>No campaign in this ad account.</Empty>}
            {d.campaigns.map((c) => <Campaign key={c.id} c={c} cur={cur} when={when} open={open === c.id} onOpen={() => setOpen(open === c.id ? null : c.id)} busy={busy} may={d.settings.may_change} run={run} />)}
          </Panel>
        </>
      )}
      <Settings d={d} cur={cur} busy={busy} run={run} />
    </Page>
  );
}

function Campaign({ c, cur, when, open, onOpen, busy, may, run }) {
  const n = c.numbers?.[when];
  const b = broughtOf(n);
  const [tone, words] = stateOf(c);
  const day = dailyOf(c);
  return (
    <div className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
      <button type="button" aria-expanded={open} onClick={onOpen} className="grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-x-5 gap-y-1.5 px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/60 sm:grid-cols-[minmax(0,1fr)_150px_150px_120px_16px] sm:px-5">
        <span className="min-w-0"><span className="block break-words font-semibold">{c.name}</span><span className="soft text-sm">{goalOf(c)}{day ? `, ${money(day, cur)} a day` : c.total ? `, ${money(c.total, cur)} in all` : ""}</span></span>
        <span className="justify-self-end sm:order-3 sm:justify-self-start"><State tone={tone}>{words}</State></span>
        <span className="sm:order-1"><b className="font-semibold">{money(n?.spend ?? 0, cur)}</b><span className="soft block text-sm">spent</span></span>
        <span className="text-right sm:order-2 sm:text-left"><b className="font-semibold">{b.words}</b>{b.each !== null && <span className="soft block text-sm">{money(b.each, cur)} each</span>}</span>
        <span className={"soft order-4 hidden transition-transform sm:block " + (open ? "rotate-180" : "")}><Icon name="fold" size={16} /></span>
      </button>
      {open && (
        <div className="space-y-3 px-4 pb-5 pt-1 sm:px-5">
          {!may && <p className="soft text-sm">Only pausing works from here. Switch on changes in the ad settings below.</p>}
          <Line x={c} what="Campaign" cur={cur} busy={busy} may={may} run={run} day={day} />
          {c.sets.map((s) => <Line key={s.id} x={s} what={s.name} cur={cur} busy={busy} may={may} run={run} day={s.daily} />)}
        </div>
      )}
    </div>
  );
}

/** Pause, switch on, or another budget, for a campaign or one of its ad sets. */
function Line({ x, what, cur, busy, may, run, day }) {
  const [daily, setDaily] = useState(x.daily ?? "");
  useEffect(() => setDaily(x.daily ?? ""), [x.daily]);
  const change = (body) => run(() => api.patch(`/admin/ads/${x.id}`, body));
  const flip = () => x.on ? change({ on: false }) : window.confirm(`Switch on "${x.name}"? Meta can then spend ${day ? `up to about ${money(day, cur)} a day` : "its budget"}, charged to your ad account.`) && change({ on: true });
  return (
    <div className="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 p-3.5 dark:border-slate-800">
      <div className="min-w-0 flex-1 basis-52 self-center"><b className="block break-words font-semibold">{what}</b><State tone={stateOf(x)[0]}>{stateOf(x)[1]}</State></div>
      {x.daily !== null && may && (
        <form className="flex items-end gap-2" onSubmit={(e) => { e.preventDefault(); if (window.confirm(`Change the daily budget of "${x.name}" from ${money(x.daily, cur)} to ${money(daily, cur)}?`)) change({ daily: Number(daily) }); }}>
          <label className="text-sm font-semibold">Budget a day, {cur}<input type="number" step="0.01" min="0.5" required value={daily} onChange={(e) => setDaily(e.target.value)} className="field !mt-1 w-32" /></label>
          <button className="btn min-h-[46px]" disabled={busy || Number(daily) === x.daily || daily === ""}>Save</button>
        </form>
      )}
      <button className="btn min-h-[46px]" disabled={busy || (!x.on && !may)} onClick={flip}>{x.on ? "Pause" : "Switch on"}</button>
    </div>
  );
}

function Settings({ d, cur, busy, run }) {
  const s = d.settings;
  const [most, setMost] = useState(s.most_daily ?? "");
  return (
    <Panel title="Ad settings">
      <div className="grid gap-6 p-4 sm:grid-cols-2 sm:p-5">
        <form onSubmit={(e) => { e.preventDefault(); run(() => api.patch("/admin/ads/settings", { most_daily: Number(most) })); }}>
          <label className="font-semibold">Most a campaign may spend in a day{cur && `, ${cur}`}<input type="number" min="1" step="0.01" required value={most} onChange={(e) => setMost(e.target.value)} className="field" /></label>
          <p className="soft mt-1.5 text-sm">Holds for changes made here. What you do in Ads Manager is not touched.</p>
          <button className="btn mt-3" disabled={busy || most === "" || Number(most) === s.most_daily}>Save the limit</button>
        </form>
        <div className="flex items-start justify-between gap-4">
          <span><b id="ads-may" className="block font-semibold">Change ads from here</b><span className="soft text-pretty text-sm">Off: this page shows and pauses. On: admins can switch campaigns on and change budgets, up to the limit.</span></span>
          <Switch on={s.may_change} label="ads-may" busy={busy} onFlip={() => run(() => api.patch("/admin/ads/settings", { may_change: !s.may_change }))} />
        </div>
      </div>
      <p className="border-t border-slate-200 px-4 py-3 dark:border-slate-800 sm:px-5"><Link className="font-semibold text-brand-600 hover:underline dark:text-brand-300" to="/admin/connections">Change the ad account or the token</Link></p>
    </Panel>
  );
}
