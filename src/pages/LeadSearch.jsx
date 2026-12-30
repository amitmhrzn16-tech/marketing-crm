import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { EVERY, SOURCES, WANTS, dollars, monthly, runOf, scheduleOf, sitesOf } from "../lib/search.js";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const COUNTS = [10, 20, 50, 100];
const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });

/** Finds shops that could become vendors, through Apify. What it finds waits in Leads; it messages nobody. */
export default function LeadSearch() {
  const { user } = useAuth();
  const admin = user.role === "admin";
  const [d, setD] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [busy, setBusy] = useState("");

  const load = useCallback(() => api.get("/lead-searches").then(setD).catch((e) => setTrouble(wordsOf(e))), []);
  useEffect(() => { load(); }, [load]);
  const going = d?.runs.some((r) => r.status === "running") || d?.sites.waiting > 0;
  useEffect(() => { if (!going) return; const t = setInterval(load, 15_000); return () => clearInterval(t); }, [going, load]);

  async function run(what, does) {
    setBusy(what); setTrouble("");
    try { const next = await does(); if (next?.runs) setD(next); else await load(); return true; } catch (e) { setTrouble(wordsOf(e)); return false; } finally { setBusy(""); }
  }

  if (!d) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  return (
    <Page about="Finds shops that could become vendors. They wait in Leads for somebody to call, and nobody is messaged." action={<Link className="btn w-full sm:w-auto" to={`/${user.role}/leads`}>Open Leads</Link>}>
      <Trouble>{trouble}</Trouble>
      {admin && <Setup d={d} busy={busy} run={run} />}
      {d.may_search && <Now d={d} busy={busy} run={run} />}
      {d.may_search && <Sites d={d} busy={busy} run={run} />}
      <Schedule d={d} admin={admin} busy={busy} run={run} />
      <Panel title="Last searches">
        {d.runs.length === 0 && <Empty>No search yet.</Empty>}
        {d.runs.map((r) => {
          const [tone, words] = runOf(r);
          return (
            <div key={r.job_id} className="panel-row">
              <div className="min-w-0 flex-1">
                <span className="block break-words font-semibold">{r.keyword}{r.location && `, ${r.location}`}</span>
                <span className="soft block text-sm">{SOURCES[r.source]}, {when(r.created_at)}{r.lead_search_id ? ", by the schedule" : ""}{admin && r.spent_usd !== null ? `, ${dollars(r.spent_usd)}` : ""}</span>
                {tone === "warn" && <span className={`mt-1 block text-sm ${noteCls("warn")}`}>{words}</span>}
              </div>
              {tone !== "warn" && <State tone={tone}>{words}</State>}
            </div>
          );
        })}
      </Panel>
    </Page>
  );
}

function Setup({ d, busy, run }) {
  const [key, setKey] = useState("");
  const [changing, setChanging] = useState(false);
  const [limit, setLimit] = useState(d.month_limit_usd ?? "");
  const [account, setAccount] = useState(null);

  async function saveKey(e) {
    e.preventDefault();
    if (await run("key", async () => { const r = await api.put("/admin/lead-search/key", { key }); setAccount(r.account); return r; })) { setKey(""); setChanging(false); }
  }

  return (
    <Panel title="Apify and the month's limit">
      <div className="grid gap-6 p-5 sm:grid-cols-2">
        <div>
          {d.key_set && !changing ? (
            <>
              <p><State tone="ok">The key is saved</State></p>
              {account?.included_usd > 0 && <p className="soft mt-1.5 text-sm">Your Apify plan includes {dollars(account.included_usd)} a month{account.used_usd !== null && `, ${dollars(account.used_usd)} used so far`}.</p>}
              <button type="button" className="btn mt-3" onClick={() => setChanging(true)}>Change the key</button>
            </>
          ) : (
            <form onSubmit={saveKey}>
              <label className="font-semibold">Apify API token
                <input type="password" autoComplete="off" required value={key} onChange={(e) => setKey(e.target.value)} className="field" placeholder="Paste it here" />
              </label>
              <p className="soft mt-1.5 text-sm">In Apify: Settings, then API &amp; Integrations. It is tried, kept locked on the server and never shown again.</p>
              <div className="mt-3 flex flex-wrap gap-2.5">
                <button disabled={!!busy} className="btn-main">{busy === "key" ? "Trying it" : "Save the key"}</button>
                {changing && <button type="button" className="btn" onClick={() => setChanging(false)}>Keep the old one</button>}
              </div>
            </form>
          )}
        </div>
        <form onSubmit={(e) => { e.preventDefault(); run("limit", () => api.patch("/admin/lead-search", { month_limit_usd: Number(limit) })); }}>
          <label className="font-semibold">Most to spend in a month, in US dollars
            <input type="number" min="0" max="500" step="0.5" required value={limit} onChange={(e) => setLimit(e.target.value)} className="field" placeholder="5" />
          </label>
          <p className="soft mt-1.5 text-sm">Used this month: {dollars(d.spent_usd)}{d.month_limit_usd !== null && ` of ${dollars(d.month_limit_usd)}`}. A search that doesn't fit doesn't start.</p>
          <button disabled={!!busy || limit === "" || Number(limit) === d.month_limit_usd} className="btn mt-3">{busy === "limit" ? "Saving" : "Save the limit"}</button>
        </form>
      </div>
    </Panel>
  );
}

const BLANK = { source: "maps", keyword: "", location: "Kathmandu, Nepal", count: 20, wants: Object.keys(WANTS) };

function Wants({ value, set, note }) {
  return (
    <fieldset className="sm:col-span-2">
      <legend className="font-semibold">What to collect</legend>
      <div className="mt-2 flex flex-wrap gap-x-5 gap-y-2">
        {Object.entries(WANTS).map(([k, w]) => (
          <label key={k} className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={value.includes(k)} onChange={(e) => set(e.target.checked ? [...value, k] : value.filter((x) => x !== k))} />{w}
          </label>
        ))}
      </div>
      <p className="soft mt-1.5 text-sm">{note}</p>
    </fieldset>
  );
}

const AFTER = "Read on the shop's own website, if it has one, at no extra cost. Name, address and what the search itself shows always come.";

function Fields({ v, set, sources }) {
  const on = (k) => (e) => set({ ...v, [k]: k === "count" ? Number(e.target.value) : e.target.value });
  return (
    <>
      <label className="font-semibold">Kind of shop<input required maxLength={120} value={v.keyword} onChange={on("keyword")} className="field" placeholder="Clothing store" /></label>
      <label className="font-semibold">Where<input required maxLength={120} value={v.location} onChange={on("location")} className="field" /></label>
      <label className="font-semibold">Look on<select value={v.source} onChange={on("source")} className="field">{sources.map((s) => <option key={s} value={s}>{SOURCES[s]}</option>)}</select></label>
      <label className="font-semibold">How many at most<select value={v.count} onChange={on("count")} className="field">{COUNTS.map((n) => <option key={n}>{n}</option>)}</select></label>
      <Wants value={v.wants} set={(wants) => set({ ...v, wants })} note={AFTER} />
    </>
  );
}

function Now({ d, busy, run }) {
  const [v, setV] = useState(BLANK);
  const off = !d.key_set || d.month_limit_usd === null;
  return (
    <Panel title="Search now">
      <form className="grid gap-4 p-5 sm:grid-cols-2" onSubmit={async (e) => { e.preventDefault(); if (await run("now", () => api.post("/scrape", v).then(() => null))) setV({ ...v, keyword: "" }); }}>
        <Fields v={v} set={setV} sources={Object.keys(SOURCES)} />
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 sm:col-span-2">
          <button disabled={!!busy || off} className="btn-main">{busy === "now" ? "Starting" : "Search"}</button>
          <span className="soft text-sm">{off ? "Waits for Apify's key and the month's limit." : `Costs ${dollars(d.most_usd[v.source][v.count])} at most.`}</span>
        </div>
      </form>
    </Panel>
  );
}

/** Reads shops' own websites from our server: no Apify and no cost. */
function Sites({ d, busy, run }) {
  const [sites, setSites] = useState("");
  const [wants, setWants] = useState(Object.keys(WANTS));
  const [said, setSaid] = useState("");
  const [tone, words] = sitesOf(d.sites);
  const ask = (what, body) => run(what, async () => {
    const r = await api.post("/scrape/sites", { ...body, wants });
    setSaid([r.added && `${r.added} new`, r.again && `${r.again} already in Leads`, r.left_out && `${r.left_out} left out: not a shop's own website`].filter(Boolean).join(", ") || "Nothing to read.");
    return null;
  });
  return (
    <Panel title="Read shops' websites">
      <form className="grid gap-4 p-5 sm:grid-cols-2" onSubmit={async (e) => { e.preventDefault(); if (await ask("sites", { sites })) setSites(""); }}>
        <label className="font-semibold sm:col-span-2">Websites, one on each line
          <textarea rows={4} maxLength={20000} value={sites} onChange={(e) => setSites(e.target.value)} className="field" placeholder="shop.com.np" />
        </label>
        <Wants value={wants} set={setWants} note="Free, and without Apify. Instagram, TikTok and Facebook pages are not read: those sites forbid it." />
        <div className="flex flex-wrap items-center gap-2.5 sm:col-span-2">
          <button disabled={!!busy || !sites.trim() || !wants.length} className="btn-main">{busy === "sites" ? "Adding" : "Read these"}</button>
          {d.sites.unasked > 0 && <button type="button" disabled={!!busy || !wants.length} className="btn" onClick={() => ask("all", { all: true })}>Read {d.sites.unasked} already in Leads</button>}
          <State tone={tone}>{words}</State>
        </div>
        {said && <p role="status" className="soft text-sm sm:col-span-2">{said}</p>}
      </form>
    </Panel>
  );
}

function Schedule({ d, admin, busy, run }) {
  const [adding, setAdding] = useState(false);
  const [v, setV] = useState({ ...BLANK, every: "week" });
  const [tone, words] = scheduleOf(d);
  const month = monthly(d.searches);

  return (
    <Panel title="By itself">
      <div className="panel-row">
        <div className="min-w-0 flex-1">
          <State tone={tone}>{words}</State>
          {month > 0 && admin && <span className="soft mt-1 block text-sm">These can cost {dollars(month)} a month at most{d.month_limit_usd !== null && month > d.month_limit_usd ? `, more than your limit of ${dollars(d.month_limit_usd)}. It stops at the limit.` : "."}</span>}
        </div>
        {admin && <button type="button" disabled={!!busy} onClick={() => run("on", () => api.patch("/admin/lead-search", { on: !d.on }))} className={d.on ? "btn" : "btn-main"}>{d.on ? "Switch off" : "Switch on"}</button>}
      </div>
      {d.searches.map((s) => (
        <div key={s.id} className="panel-row flex-wrap">
          <div className="min-w-0 flex-1 basis-[60%] sm:basis-0">
            <span className="block break-words font-semibold">{s.keyword}, {s.location}</span>
            <span className="soft block text-sm">{SOURCES[s.source]}, up to {s.count}{admin && `, ${dollars(s.most_usd)} a time`}{!s.on && ", paused"}</span>
          </div>
          {admin ? (
            <>
              <select aria-label={`How often: ${s.keyword}`} disabled={!!busy} value={s.on ? s.every : ""} onChange={(e) => run(s.id, () => api.patch(`/admin/lead-searches/${s.id}`, e.target.value ? { every: e.target.value, on: true } : { on: false }))} className="field !mt-0 !w-40">
                {Object.entries(EVERY).map(([k, w]) => <option key={k} value={k}>{w}</option>)}<option value="">Paused</option>
              </select>
              <button type="button" disabled={!!busy} className="btn" onClick={() => run(s.id, () => api.del(`/admin/lead-searches/${s.id}`))}>Remove</button>
            </>
          ) : <span className="soft text-sm">{s.on ? EVERY[s.every] : "Paused"}</span>}
        </div>
      ))}
      {admin && (adding ? (
        <form className="grid gap-4 border-t border-slate-200 p-5 dark:border-slate-800 sm:grid-cols-2" onSubmit={async (e) => { e.preventDefault(); if (await run("add", () => api.post("/admin/lead-searches", v))) { setAdding(false); setV({ ...v, keyword: "" }); } }}>
          <Fields v={v} set={setV} sources={["maps", "instagram"]} />
          <label className="font-semibold">How often<select value={v.every} onChange={(e) => setV({ ...v, every: e.target.value })} className="field">{Object.entries(EVERY).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></label>
          <p className="soft self-end text-sm">At 10 AM. {dollars(d.most_usd[v.source][v.count])} a time at most.</p>
          <div className="flex flex-wrap gap-2.5 sm:col-span-2"><button disabled={!!busy} className="btn-main">Add it</button><button type="button" className="btn" onClick={() => setAdding(false)}>Cancel</button></div>
        </form>
      ) : <div className="border-t border-slate-200 p-5 dark:border-slate-800"><button type="button" className="btn" onClick={() => setAdding(true)}>Add a search</button></div>)}
    </Panel>
  );
}
