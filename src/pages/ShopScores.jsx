import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { dollars } from "../lib/search.js";
import { BANDS, KINDS, PARTS, SITES, barsOf, daysAgo, pageLines, readOf, short, stopOf, whatsapp } from "../lib/shops.js";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const TONE = { best: "text-emerald-700 dark:text-emerald-300", good: "text-brand-600 dark:text-brand-300", later: "soft" };

/** Which shops to write to first: their public numbers, what customers say about delivery, and a message for each. */
export default function ShopScores() {
  const { user } = useAuth();
  const admin = user.role === "admin";
  const [d, setD] = useState(null);
  const [show, setShow] = useState("");
  const [about, setAbout] = useState("");
  const [q, setQ] = useState("");
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(null);
  const [trouble, setTrouble] = useState("");

  const load = useCallback(() => api.get(`/shop-scores?${new URLSearchParams({ show, about, q, page })}`).then((x) => { setD(x); setTrouble(""); }).catch((e) => setTrouble(wordsOf(e))), [show, about, q, page]);
  useEffect(() => { const t = setTimeout(load, q ? 250 : 0); return () => clearTimeout(t); }, [load, q]);
  const going = d?.reading.runs.some((r) => r.status === "running");
  useEffect(() => { if (!going) return; const t = setInterval(load, 15_000); return () => clearInterval(t); }, [going, load]);

  if (!d) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  const pick = (k) => { setShow(show === k ? "" : k); setPage(1); setOpen(null); };
  const topic = (k) => { setAbout(about === k ? "" : k); setPage(1); setOpen(null); };

  async function written(shop, on) {
    setTrouble("");
    try { await api.post(`/shop-scores/${shop.id}/written`, { written: on }); await load(); } catch (e) { setTrouble(wordsOf(e)); }
  }

  return (
    <Page about="Shops scored out of 100 by their public posts and what customers say about delivery. A person sends each message.">
      <Trouble>{trouble}</Trouble>
      {d.counts[""] === 0 ? <Panel><Empty>No shop is scored yet. Read the numbers of shops in Leads first, below.</Empty></Panel> : (
        <>
          <section aria-label="Groups of shops" className="panel mb-5 grid grid-cols-2 sm:flex">
            {Object.entries(BANDS).map(([k, label]) => (
              <button key={k} type="button" aria-pressed={show === k} onClick={() => pick(k)}
                className={"min-w-0 flex-1 border-slate-200 px-4 py-3.5 text-left odd:border-r [&:nth-child(-n+2)]:border-b dark:border-slate-800 sm:border-r sm:px-5 sm:last:border-r-0 sm:[&:nth-child(-n+2)]:border-b-0 " +
                  (show === k ? "bg-sun-pale dark:bg-slate-800" : "hover:bg-slate-50 dark:hover:bg-slate-800/60")}>
                <b className="block text-[1.65rem] font-semibold leading-tight tracking-tight">{d.counts[k].toLocaleString("en-IN")}</b>
                <span className="soft text-sm">{label}</span>
              </button>
            ))}
          </section>

          <Talk talk={d.talk} words={d.words} about={about} onPick={topic} />

          <input type="search" aria-label="Search shops" placeholder="Shop or number" value={q} onChange={(e) => { setQ(e.target.value); setPage(1); }} className="field !mt-0 mb-4" />
          <Panel title={about ? (d.words.problems[about] ?? d.words.asks[about]) : show ? BANDS[show] : "All shops"} aside={about ? <button type="button" className="btn-quiet" onClick={() => topic(about)}>Show all</button> : "Best score first"}>
            {d.data.length === 0 && <Empty>No shop fits this.</Empty>}
            {d.data.map((s) => <Shop key={s.id} s={s} open={open === s.id} onOpen={() => setOpen(open === s.id ? null : s.id)} base={`/${user.role}`} onWritten={written} />)}
          </Panel>
          {d.last_page > 1 && (
            <div className="mb-5 flex items-center justify-between gap-3">
              <span className="soft text-sm">Page {d.page} of {d.last_page}, {d.total} shops</span>
              <div className="flex gap-2">
                <button type="button" className="btn" disabled={page <= 1} onClick={() => setPage(page - 1)}>Back</button>
                <button type="button" className="btn" disabled={page >= d.last_page} onClick={() => setPage(page + 1)}>Next</button>
              </div>
            </div>
          )}
        </>
      )}
      {d.reading.may_read && <Read r={d.reading} admin={admin} onDone={load} onTrouble={setTrouble} />}
      {admin && <ToSlack ready={d.reading.slack} onTrouble={setTrouble} />}
      <p className="soft max-w-prose text-pretty text-sm">The score: {Object.values(PARTS).map(([w, n]) => `${w.toLowerCase()} ${n}`).join(", ")}. A shop that hasn't posted for 90 days gets 40 at most. Comments are counted, then dropped: who wrote them is never kept.</p>
    </Page>
  );
}

/** What customers say about delivery, as bars. Pressing one shows its shops. */
function Talk({ talk, words, about, onPick }) {
  const groups = [["What goes wrong", barsOf(talk.problems, words.problems)], ["What customers ask", barsOf(talk.asks, words.asks)]].filter(([, rows]) => rows.length);
  const most = Math.max(1, ...groups.flatMap(([, rows]) => rows.map((x) => x[2])));
  return (
    <Panel title="What customers say about delivery" aside={`${short(talk.comments_read)} comments read`}>
      {groups.length === 0 && <Empty>No comment about delivery yet.</Empty>}
      {groups.length > 0 && (
        <div className="grid gap-x-10 gap-y-6 p-4 sm:p-5 lg:grid-cols-2">
          {groups.map(([title, rows]) => (
            <div key={title}>
              <h4 className="mb-1 font-semibold">{title}</h4>
              {rows.map(([k, label, mentions, shops]) => (
                <button key={k} type="button" aria-pressed={about === k} onClick={() => onPick(k)} title={`${mentions} mentions in ${shops} ${shops === 1 ? "shop" : "shops"}`}
                  className={"-mx-2 block w-[calc(100%+1rem)] rounded-lg px-2 py-2 text-left " + (about === k ? "bg-sun-pale dark:bg-slate-800" : "hover:bg-slate-50 dark:hover:bg-slate-800/60")}>
                  <span className="flex items-baseline justify-between gap-3 text-[15px]"><span className="min-w-0">{label}</span><span className="shrink-0"><b className="font-semibold">{mentions}</b> <span className="soft text-sm">in {shops} {shops === 1 ? "shop" : "shops"}</span></span></span>
                  <span aria-hidden="true" className="mt-1.5 block h-2 overflow-hidden rounded-r bg-slate-100 dark:bg-slate-800"><span className="block h-full rounded-r bg-brand-600 dark:bg-brand-400" style={{ width: `${Math.max(2, (mentions / most) * 100)}%` }} /></span>
                </button>
              ))}
            </div>
          ))}
        </div>
      )}
    </Panel>
  );
}

function Shop({ s, open, onOpen, base, onWritten }) {
  return (
    <div className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
      <button type="button" aria-expanded={open} onClick={onOpen} className="flex w-full items-center gap-4 px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/60 sm:px-5">
        <b className={`w-10 shrink-0 text-center text-[1.45rem] font-semibold leading-none ${TONE[s.band]}`}>{s.score}</b>
        <span className="min-w-0 flex-1">
          <span className="block break-words font-semibold">{s.name}</span>
          <span className="soft block text-pretty text-sm">{s.why}</span>
          <span className="soft block text-sm">{s.pages.filter((p) => !p.trouble).map((p) => `${SITES[p.source]} ${short(p.followers)} followers`).join(", ")}</span>
        </span>
        {s.written_at ? <State tone="ok">Written</State> : <span className="hidden sm:block"><State tone={s.band === "best" ? "run" : "none"}>{BANDS[s.band]}</State></span>}
      </button>
      {open && <Detail s={s} base={base} onWritten={onWritten} />}
    </div>
  );
}

function Detail({ s, base, onWritten }) {
  return (
    <div className="grid gap-6 border-t border-slate-200 bg-slate-50 px-4 py-5 dark:border-slate-800 dark:bg-slate-950/40 sm:px-5 lg:grid-cols-2">
      <div className="min-w-0">
        <h4 className="font-semibold">Why {s.score} out of 100</h4>
        <dl className="mt-2 space-y-2.5">
          {Object.entries(PARTS).map(([k, [label, most]]) => (
            <div key={k}>
              <div className="flex justify-between gap-3 text-[15px]"><dt>{label}</dt><dd className="soft">{s.facts.points[k]} of {most}</dd></div>
              <div aria-hidden="true" className="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div className="h-full rounded-full bg-brand-600 dark:bg-brand-400" style={{ width: `${(s.facts.points[k] / most) * 100}%` }} /></div>
            </div>
          ))}
        </dl>
        {s.facts.silent && <p className={`mt-3 text-sm ${noteCls("warn")}`}>No post for more than 90 days, so 40 is the most it can get.</p>}
        {s.pages.map((p) => (
          <div key={p.source} className="mt-5">
            <h4 className="font-semibold"><a href={p.url} target="_blank" rel="noreferrer" className="text-brand-600 underline underline-offset-2 dark:text-brand-300">{SITES[p.source]} @{p.handle}</a></h4>
            <dl className="mt-1.5 grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
              {pageLines(p).map(([label, words]) => <div key={label} className="min-w-0"><dt className="soft text-sm">{label}</dt><dd className="break-words text-[15px] font-medium">{words}</dd></div>)}
            </dl>
          </div>
        ))}
        <Link to={`${base}/leads/${s.id}`} className="btn mt-5">Open the lead</Link>
      </div>
      <Message s={s} onWritten={onWritten} />
    </div>
  );
}

/** The words are ready and can be changed. WhatsApp opens with them, and a person presses Send there. */
function Message({ s, onWritten }) {
  const [text, setText] = useState(s.message.ne);
  const [opened, setOpened] = useState(false);
  const [copied, setCopied] = useState(false);
  const to = whatsapp(s.message.mobile, text);
  const page = s.pages.find((p) => !p.trouble);
  async function copy() {
    try { await navigator.clipboard.writeText(text); setCopied(true); setOpened(true); setTimeout(() => setCopied(false), 2500); } catch { /* the text can still be marked by hand */ }
  }
  return (
    <div className="min-w-0">
      <label className="font-semibold">Message to {s.name}
        <textarea rows={12} maxLength={1500} value={text} onChange={(e) => setText(e.target.value)} className="field" />
      </label>
      <p className="soft mt-2 whitespace-pre-line text-sm"><b className="font-semibold">In English:</b> {s.message.en}</p>
      <div className="mt-4 flex flex-wrap items-center gap-2.5">
        {to ? <a href={to} target="_blank" rel="noreferrer" className="btn-main" onClick={() => setOpened(true)}>Open in WhatsApp</a>
          : page && <a href={page.url} target="_blank" rel="noreferrer" className="btn-main" onClick={() => setOpened(true)}>Open their {SITES[page.source]}</a>}
        <button type="button" className="btn" onClick={copy}>{copied ? "Copied" : "Copy the message"}</button>
      </div>
      <p className="soft mt-2 text-sm">{to ? "WhatsApp opens with these words. You press Send there." : "No mobile number, so send it as a direct message there. Copy it first."}</p>
      <div className="mt-4">
        {s.written_at ? (
          <p className="flex flex-wrap items-center gap-x-3 gap-y-1"><State tone="ok">{s.written_by ?? "Somebody"} wrote {daysAgo(s.written_at)}</State><button type="button" className="btn-quiet" onClick={() => onWritten(s, false)}>Not sent after all</button></p>
        ) : <button type="button" className={opened ? "btn-main" : "btn"} onClick={() => onWritten(s, true)}>I sent it</button>}
      </div>
    </div>
  );
}

function Read({ r, admin, onDone, onTrouble }) {
  const [v, setV] = useState({ kind: "numbers", source: "instagram", shops: 10 });
  const [busy, setBusy] = useState(false);
  const stop = stopOf(r, v.kind, v.source);
  const on = (k) => (e) => setV({ ...v, [k]: k === "shops" ? Number(e.target.value) : e.target.value });
  const run = async (does) => { setBusy(true); onTrouble(""); try { await does(); await onDone(); } catch (e) { onTrouble(wordsOf(e)); } finally { setBusy(false); } };
  const most = r.most_usd[v.kind][v.source][v.shops];
  const weekly = Object.values(r.most_usd).reduce((sum, x) => sum + Object.values(x).reduce((n, y) => n + y[r.weekly], 0), 0);
  return (
    <Panel title="Read shops' pages">
      <form className="grid gap-4 p-5 sm:grid-cols-3" onSubmit={(e) => { e.preventDefault(); run(() => api.post("/shop-scores/read", v)); }}>
        <label className="font-semibold">What<select value={v.kind} onChange={on("kind")} className="field">{Object.entries(KINDS).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></label>
        <label className="font-semibold">Where<select value={v.source} onChange={on("source")} className="field">{Object.entries(SITES).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></label>
        <label className="font-semibold">How many shops<select value={v.shops} onChange={on("shops")} className="field">{[5, 10, 20, 50].map((n) => <option key={n}>{n}</option>)}</select></label>
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 sm:col-span-3">
          <button disabled={busy || !!stop} className="btn-main">Read them</button>
          <span className="soft text-sm">{stop ?? (most === 0 ? "Free, from Meta itself." : `Costs ${dollars(most)} at most.`)}{admin && r.month_limit_usd !== null && ` Used this month: ${dollars(r.spent_usd)} of ${dollars(r.month_limit_usd)}.`}</span>
        </div>
      </form>
      {admin && (
        <div className="panel-row">
          <div className="min-w-0 flex-1"><State tone={r.on ? "ok" : "none"}>{r.on ? "Reads by itself, each Monday" : "Doesn't read by itself"}</State>
            <span className="soft mt-1 block text-sm">{r.weekly} new shops from each site a week, {dollars(weekly)} at most. It stops at the month's limit.</span></div>
          <button type="button" disabled={busy} className={r.on ? "btn" : "btn-main"} onClick={() => run(() => api.patch("/admin/shop-scores", { on: !r.on }))}>{r.on ? "Switch off" : "Switch on"}</button>
        </div>
      )}
      {r.runs.map((x) => {
        const [tone, words] = readOf(x);
        return (
          <div key={x.job_id} className="panel-row">
            <div className="min-w-0 flex-1"><span className="block font-semibold">{KINDS[x.kind]}, {x.keyword}</span>
              <span className="soft block text-sm">{SITES[x.source]}, {daysAgo(x.created_at)}{admin && x.spent_usd !== null && `, ${dollars(x.spent_usd)}`}</span>
              {tone === "warn" && <span className={`mt-1 block text-sm ${noteCls("warn")}`}>{words}</span>}</div>
            {tone !== "warn" && <State tone={tone}>{words}</State>}
          </div>
        );
      })}
    </Panel>
  );
}

function ToSlack({ ready, onTrouble }) {
  const [said, setSaid] = useState("");
  const [busy, setBusy] = useState(false);
  async function tell() {
    setBusy(true); setSaid(""); onTrouble("");
    try { const { told } = await api.post("/admin/shop-scores/tell"); setSaid(told ? `${told} told.` : "Nothing new to tell, or Slack didn't take it."); } catch (e) { onTrouble(wordsOf(e)); } finally { setBusy(false); }
  }
  return (
    <Panel title="Best shops in Slack">
      <div className="panel-row flex-wrap">
        <div className="min-w-0 flex-1 basis-[60%]"><State tone={ready ? "ok" : "none"}>{ready ? "On" : "Off"}</State>
          <span className="soft mt-1 block text-sm">{ready ? "The five best shops nobody heard of, once a day at noon. Each shop is named once." : "An admin switches it on in Settings, under Slack. It goes to #marketing-and-sales."}</span></div>
        {ready ? <button type="button" disabled={busy} className="btn" onClick={tell}>Tell them now</button> : <Link className="btn" to="/admin/settings">Open Settings</Link>}
        {said && <p role="status" className="soft w-full text-sm">{said}</p>}
      </div>
    </Panel>
  );
}
