import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { HOW, MODES, SHOWS, STATES, becameOf, nextOf, numberOf, partsOf, rs, whyOf } from "../lib/followups.js";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });
const todayIso = () => new Date().toLocaleDateString("en-CA");

/** Vendors that stopped or send less: who would be written, who agreed to it, and what keeping them costs. */
export default function FollowUps() {
  const { user } = useAuth();
  const admin = user.role === "admin";
  const [show, setShow] = useState("");
  const [q, setQ] = useState("");
  const [page, setPage] = useState(1);
  const [d, setD] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [busy, setBusy] = useState("");

  const query = new URLSearchParams({ show, q, page }).toString();
  const load = useCallback(() => api.get(`/follow-ups?${query}`).then((x) => { setD(x); setTrouble(""); }).catch((e) => setTrouble(wordsOf(e))), [query]);
  useEffect(() => { const t = setTimeout(load, q ? 250 : 0); return () => clearTimeout(t); }, [load, q]);

  async function run(what, does) {
    setBusy(what); setTrouble("");
    try { await does(); await load(); return true; } catch (e) { setTrouble(wordsOf(e)); return false; } finally { setBusy(""); }
  }

  if (!d) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  return (
    <Page about="Vendors that stopped or send less get a few friendly WhatsApp messages, and only those that agreed to them.">
      <Trouble>{trouble}</Trouble>
      {admin ? <Mode d={d} busy={busy} run={run} /> : <p className="mb-5"><State tone={MODES[d.mode][0]}>{MODES[d.mode][1]}</State> <span className="soft text-sm">{MODES[d.mode][2]}</span></p>}
      {admin && <Costs d={d} busy={busy} run={run} />}

      <div className="mb-4 grid gap-2.5 sm:grid-cols-[minmax(0,1fr)_260px]">
        <input type="search" aria-label="Search vendors" placeholder="Shop or number" value={q} onChange={(e) => { setQ(e.target.value); setPage(1); }} className="field !mt-0" />
        <select aria-label="Show" value={show} onChange={(e) => { setShow(e.target.value); setPage(1); }} className="field !mt-0">
          {Object.entries(SHOWS).filter(([k]) => k === "" || k === show || d.counts[k] > 0).map(([k, w]) => <option key={k} value={k}>{w} ({d.counts[k]})</option>)}
        </select>
      </div>
      <Panel title={SHOWS[show]} aside="The most to lose first">
        {d.data.length === 0 && <Empty>{d.counts[""] === 0 ? <>No vendor to follow up. The list comes from <Link className="underline" to={`/${user.role}/vendor-activity`}>Inactive and falling</Link>.</> : "No vendor fits this."}</Empty>}
        {d.data.map((v) => <Vendor key={v.name_key} v={v} d={d} base={`/${user.role}`} busy={busy} run={run} />)}
      </Panel>
      {d.last_page > 1 && (
        <div className="mb-5 flex items-center justify-between gap-3">
          <span className="soft text-sm">Page {d.page} of {d.last_page}, {d.total} vendors</span>
          <div className="flex gap-2">
            <button className="btn" disabled={page <= 1} onClick={() => setPage(page - 1)}>Back</button>
            <button className="btn" disabled={page >= d.last_page} onClick={() => setPage(page + 1)}>Next</button>
          </div>
        </div>
      )}

      <Panel title={d.mode === "live" ? "Last messages" : "What Practice wrote down"}>
        {d.last.length === 0 && <Empty>{d.mode === "off" ? "Nothing yet. An admin can switch on Practice, which sends nothing." : "Nothing yet. It looks every half hour between 10 AM and 6 PM."}</Empty>}
        {d.last.map((f, i) => {
          const [tone, words] = becameOf(f);
          return (
            <div key={i} className="panel-row">
              <div className="min-w-0 flex-1">
                <span className="block break-words font-semibold">{f.name}</span>
                <span className="soft block text-sm">Message {f.step}, {when(f.at)}{admin && f.cost > 0 ? `, ${rs(f.cost)}` : ""}</span>
                {["skipped", "failed", "held"].includes(f.status) && f.note && <span className={`mt-1 block text-sm ${noteCls("warn")}`}>{f.note}</span>}
              </div>
              <State tone={tone}>{words}</State>
            </div>
          );
        })}
      </Panel>

      <Panel title="What they are told">
        {Object.keys(d.words).length === 0 ? <Empty>The words come from accounting, once this is on Practice or Live.</Empty>
          : Object.entries(d.words).map(([k, w]) => <p key={k} className="border-t border-slate-200 px-4 py-3.5 text-pretty text-[15px] first:border-t-0 dark:border-slate-800 sm:px-5">{w.replace("{{1}}", "(shop)")}</p>)}
      </Panel>
    </Page>
  );
}

function Mode({ d, busy, run }) {
  const pick = (mode) => (mode !== "live" || confirm(`Send real WhatsApp messages to vendors that agreed? Each costs about ${rs(d.settings.message_cost)}, at most ${rs(d.settings.month_limit ?? 0)} a month.`)) && run("mode", () => api.patch("/admin/follow-ups", { mode }));
  return (
    <Panel title="Follow-ups">
      <div className="p-4 sm:p-5">
        <div role="group" aria-label="Follow-ups are" className="flex flex-wrap gap-2">
          {Object.entries(MODES).map(([k, [, name]]) => (
            <button key={k} type="button" aria-pressed={d.mode === k} disabled={!!busy || d.mode === k} onClick={() => pick(k)} className={"btn disabled:opacity-100 " + (d.mode === k ? "!border-brand-600 !bg-sun-pale dark:!border-brand-300 dark:!bg-slate-800" : "")}>{name}</button>
          ))}
        </div>
        <p className="soft mt-2.5 text-[15px]">{MODES[d.mode][2]}{d.ran_at && d.mode !== "off" ? ` Last looked ${when(d.ran_at)}.` : ""}</p>
        {d.problem && d.mode !== "off" && <p className={`mt-2 text-[15px] ${noteCls("warn")}`}>{d.problem}</p>}
        {d.mode !== "live" && d.missing.length > 0 && (
          <div className="mt-3 text-[15px]"><span className="font-semibold">Before Live:</span>
            <ul className="soft mt-1 list-disc space-y-1 pl-5">{d.missing.map((m) => <li key={m}>{m}</li>)}</ul>
          </div>
        )}
      </div>
    </Panel>
  );
}

const BOXES = [
  ["month_limit", "Most to spend in a month, Rs", "Live stops there"],
  ["day_limit", "Most messages a day", ""],
  ["message_cost", "One message costs, Rs", "WhatsApp's price for Nepal"],
  ["least_parcels", "Only vendors with this many parcels ever", ""],
  ["stopped_within", "Stopped at most this many days ago", ""],
  ["plan_cost", "WhatChimp's plan a month, Rs", "Optional"],
  ["staff_minutes", "Minutes your team spends on one vendor", "Optional"],
  ["staff_hour_cost", "An hour of your team costs, Rs", "Optional"],
];

function Costs({ d, busy, run }) {
  const [open, setOpen] = useState(false);
  const [f, setF] = useState(d.settings);
  const c = d.costs;
  const e = d.estimate;
  const save = async (x) => {
    x.preventDefault();
    if (await run("settings", () => api.patch("/admin/follow-ups", Object.fromEntries(BOXES.map(([k]) => [k, numberOf(f[k])]))))) setOpen(false);
  };
  return (
    <Panel title="What keeping a vendor costs" aside={!open && <button type="button" className="btn-quiet" onClick={() => { setF(d.settings); setOpen(true); }}>Limits and prices</button>}>
      <dl className="space-y-1.5 px-4 py-4 text-[15px] sm:px-5">
        {partsOf(c).map(([name, n, from]) => (
          <div key={name} className="flex flex-wrap justify-between gap-x-4"><dt>{name} <span className="soft text-sm">({from})</span></dt><dd className="font-semibold tabular-nums">{n === null ? "not set" : rs(n)}</dd></div>
        ))}
      </dl>
      <p className="soft border-t border-slate-200 px-4 py-3.5 text-pretty text-[15px] dark:border-slate-800 sm:px-5">
        {c.vendors > 0
          ? `${c.vendors} ${c.vendors === 1 ? "vendor was" : "vendors were"} followed up this month, ${rs(c.each_followed)} each without rebates. ${c.came_back} ${c.came_back === 1 ? "sends" : "send"} again${c.each_back !== null ? `, ${rs(c.each_back)} each` : ""}.`
          : `Nobody was written this month. All messages to the ${e.agreed.vendors} that agreed would cost ${rs(e.agreed.most)} at most, and ${rs(e.everybody.most)} if all ${e.everybody.vendors} on the list agreed.`}
      </p>
      {open && (
        <form onSubmit={save} className="border-t border-slate-200 px-4 py-4 dark:border-slate-800 sm:px-5">
          <div className="grid gap-4 sm:grid-cols-2">
            {BOXES.map(([k, label, note]) => (
              <label key={k} className="block text-[15px] font-medium">{label}{note && <span className="soft font-normal"> ({note.toLowerCase()})</span>}
                <input type="number" min="0" step={k === "message_cost" ? "0.01" : "1"} value={f[k] ?? ""} onChange={(x) => setF({ ...f, [k]: x.target.value })} className="field" />
              </label>
            ))}
          </div>
          <div className="mt-4 flex flex-wrap gap-2.5"><button className="btn-main" disabled={!!busy}>Save</button><button type="button" className="btn" onClick={() => setOpen(false)}>Leave as it was</button></div>
        </form>
      )}
    </Panel>
  );
}

function Vendor({ v, d, base, busy, run }) {
  const [asking, setAsking] = useState(false);
  const [how, setHow] = useState("phone");
  const [on, setOn] = useState(todayIso);
  const [tone, words] = STATES[v.state];
  const next = nextOf(v, d.steps);
  const agreed = async (e) => { e.preventDefault(); if (await run("agreed", () => api.post("/follow-ups/agreed", { vendor: v.name, how, agreed_on: on }))) setAsking(false); };
  return (
    <div className="border-t border-slate-200 px-4 py-3.5 first:border-t-0 dark:border-slate-800 sm:px-5">
      <div className="flex flex-wrap items-start justify-between gap-x-5 gap-y-2">
        <div className="min-w-0 flex-1 basis-60">
          {v.client_id ? <Link to={`${base}/clients/${v.client_id}`} className="block break-words font-semibold hover:underline">{v.name}</Link> : <span className="block break-words font-semibold">{v.name}</span>}
          <span className="soft block text-sm">{whyOf(v)}</span>
          {v.agreed && <span className="soft block text-sm">Agreed {HOW[v.agreed.how]}, {v.agreed.on}{v.agreed.by ? `, noted by ${v.agreed.by}` : ""}</span>}
          {v.phone && <a href={`tel:${v.phone}`} className="inline-flex min-h-[44px] items-center text-sm font-medium text-brand-600 hover:underline dark:text-brand-300">{v.phone}</a>}
        </div>
        <div className="text-right"><State tone={tone}>{words}</State>{next && v.state === "ready" && <span className="soft block text-sm">{next}</span>}</div>
      </div>
      {asking ? (
        <form onSubmit={agreed} className="mt-2 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
          <label className="text-sm font-medium">They said yes<select value={how} onChange={(e) => setHow(e.target.value)} className="field">{d.how.map((h) => <option key={h} value={h}>{HOW[h]}</option>)}</select></label>
          <label className="text-sm font-medium">On<input type="date" required max={todayIso()} value={on} onChange={(e) => setOn(e.target.value)} className="field" /></label>
          <div className="flex gap-2.5"><button className="btn-main" disabled={!!busy}>Save</button><button type="button" className="btn" onClick={() => setAsking(false)}>Cancel</button></div>
        </form>
      ) : (
        <div className="mt-1 flex flex-wrap gap-2.5">
          {["ask", "stop"].includes(v.state) && <button type="button" className="btn" disabled={!!busy} onClick={() => setAsking(true)}>They agreed to messages</button>}
          {v.state !== "stop" && v.agreed && <button type="button" className="btn-quiet" disabled={!!busy} onClick={() => run("stop", () => api.post("/follow-ups/stop", { vendor: v.name }))}>They want no more</button>}
        </div>
      )}
    </div>
  );
}
