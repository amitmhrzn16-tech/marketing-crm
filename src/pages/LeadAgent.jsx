import { useCallback, useEffect, useId, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { MODES, STAGES, knownOf, resultWords, same } from "../lib/agent.js";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });
const PARTS = [["try", "Try it"], ["first", "First message"], ["site", "Website chat"], ["sop", "SOP page"], ["leads", "Website leads"], ["changes", "Changes"]];
const picked = (on) => (on ? "!border-brand-600 !bg-sun-pale dark:!border-brand-300 dark:!bg-slate-800" : "");

/** The Lead agent: its switches, a chat to try it in, first messages, the website chat, its SOP page and the website leads. */
export default function LeadAgent() {
  const [b, setB] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [saved, setSaved] = useState("");
  const [busy, setBusy] = useState(false);
  const [part, setPart] = useState("try");

  const load = useCallback(() => api.get("/admin/agents/lead").then((x) => { setB(x); setTrouble(""); }).catch((e) => setTrouble(wordsOf(e))), []);
  useEffect(() => { load(); }, [load]);

  const run = async (ask, words) => {
    setBusy(true); setSaved("");
    try { setB(await ask()); setTrouble(""); setSaved(words); return true; } catch (e) { setTrouble(wordsOf(e)); return false; } finally { setBusy(false); }
  };

  if (!b) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  const mode = MODES.find((x) => x.key === b.mode);

  return (
    <Page about="It jokes a little, gets to know the shop, answers what bothers it, and offers to test one parcel. On the website chat it answers by itself. On WhatsApp it only practises, so nothing is sent there.">
      <Trouble>{trouble}</Trouble>
      <p role="status" className={saved ? "mb-4 rounded-lg bg-emerald-100 px-4 py-3 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200" : "sr-only"}>{saved}</p>

      <section aria-label="The switch" className="panel mb-5 px-4 py-4 sm:px-5">
        <div role="group" aria-label="What the agent does" className="grid grid-cols-2 gap-2 sm:flex">
          {MODES.map((x) => (
            <button key={x.key} type="button" aria-pressed={b.mode === x.key} disabled={busy || !["off", "practice"].includes(x.key)} className={`btn ${picked(b.mode === x.key)}`}
              onClick={() => b.mode !== x.key && run(() => api.patch("/admin/agents/lead", { mode: x.key }), x.key === "off" ? "Switched off." : "Switched to Practice.")}>{x.name}</button>
          ))}
        </div>
        <p className="soft mt-3 text-pretty">{mode.about} Test phone and Live aren't built yet.</p>
      </section>

      <div role="group" aria-label="Parts of this page" className="mb-4 flex flex-wrap gap-2">
        {PARTS.map(([k, name]) => <button key={k} type="button" aria-pressed={part === k} onClick={() => setPart(k)} className={`btn ${picked(part === k)}`}>{name}{k === "leads" && b.cases.length > 0 ? ` (${b.cases.length})` : ""}</button>)}
      </div>

      {part === "try" && <div className="grid items-start gap-x-5 lg:grid-cols-[3fr_2fr]"><Try key="whatsapp" b={b} place="whatsapp" onTrouble={setTrouble} /><MadeUp b={b} onTrouble={setTrouble} /></div>}
      {part === "first" && <First b={b} onTrouble={setTrouble} />}
      {part === "site" && <SiteChat b={b} busy={busy} onTrouble={setTrouble} onLoad={load} onSwitch={(on) => run(() => api.patch("/admin/agents/lead/site-chat", { on }), on ? "The website chat is on." : "The website chat is off.")} />}
      {/* The page stays while another part is open, so nothing typed is lost. */}
      <div hidden={part !== "sop"}><Sop key={b.version} b={b} busy={busy} onSave={(sop) => run(() => api.put("/admin/agents/lead", { version: b.version, sop }), "Saved. The agent works with this page from now on.")} /></div>
      {part === "leads" && <Leads b={b} busy={busy} onStop={(c, on) => run(() => api.put(`/admin/agents/cases/${c.id}/stop`, { on }), on ? `STOP is marked for ${c.lead.name}.` : `STOP is taken off for ${c.lead.name}.`)} />}
      {part === "changes" && <Changes b={b} />}
    </Page>
  );
}

const SIDE = {
  in: "mr-auto rounded-bl-md bg-slate-100 dark:bg-slate-800",
  out: "ml-auto rounded-br-md bg-sun-pale text-ink dark:bg-brand-900 dark:text-slate-100",
};

function Talk({ messages, empty }) {
  if (messages.length === 0) return <p className="soft">{empty}</p>;
  return (
    <ol className="space-y-2.5">
      {messages.map((x, i) => x.way === "note"
        ? <li key={x.id ?? i} className="soft text-center text-sm">{x.text}</li>
        : <li key={x.id ?? i} className={`w-fit max-w-[85%] whitespace-pre-line break-words rounded-2xl px-3.5 py-2.5 ${SIDE[x.way]}`}><span className="sr-only">{x.way === "in" ? "Shop: " : "Agent: "}</span>{x.text}</li>)}
    </ol>
  );
}

/** A chat in which you are the shop. `start` is one that began with our first message. */
function Try({ b, place, start = null, title = "Write as a shop would", onTrouble, onChat }) {
  const [chat, setChat] = useState(start ?? b.practice.find((x) => x.place === place) ?? null);
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  const end = useRef(null);
  const count = chat?.messages.length ?? 0;
  useEffect(() => { if (end.current) end.current.scrollTop = end.current.scrollHeight; }, [count]);
  useEffect(() => { onChat?.(chat); }, [chat]); // eslint-disable-line react-hooks/exhaustive-deps

  const say = async (words) => {
    if (!words.trim()) return;
    setBusy(true);
    try { setChat(await api.post("/admin/agents/lead/practice", { chat_id: chat?.id ?? null, place, text: words })); setText(""); onTrouble(""); } catch (x) { onTrouble(wordsOf(x)); } finally { setBusy(false); }
  };
  const known = knownOf(chat?.known);

  return (
    <Panel title={title} aside={chat ? <State tone={STAGES[chat.stage][0]}>{STAGES[chat.stage][1]}</State> : ""}>
      <div ref={end} tabIndex={0} role="log" aria-label="The chat" className="h-[22rem] overflow-y-auto px-4 py-4 sm:px-5">
        <Talk messages={chat?.messages ?? []} empty={'Start with "Namaste" or "Pokhara samma kati parcha?". The agent answers below.'} />
        {chat?.taps?.length > 0 && <div role="group" aria-label="Answer with one tap" className="mt-3 flex flex-wrap gap-2">{chat.taps.map((t) => <button key={t} type="button" disabled={busy} onClick={() => say(t)} className="btn !rounded-full">{t}</button>)}</div>}
      </div>
      <form onSubmit={(e) => { e.preventDefault(); say(text); }} className="flex gap-2 border-t border-slate-200 p-3 dark:border-slate-800 sm:px-5">
        <input aria-label="Your message as the shop" value={text} maxLength={500} onChange={(e) => setText(e.target.value)} placeholder="Message" className="field !mt-0 min-w-0 flex-1" />
        <button className="btn-main" disabled={busy || !text.trim()}>{busy ? "Writing" : "Send"}</button>
      </form>
      <div className="border-t border-slate-200 px-4 py-3.5 text-[15px] dark:border-slate-800 sm:px-5">
        {chat?.why && <p className={noteCls(chat.stage === "person" ? "warn" : "")}>{chat.why}.</p>}
        {known.length > 0 && <dl className="mt-1 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">{known.map(([name, value]) => <div key={name} className="contents"><dt className="soft">{name}</dt><dd className="min-w-0 break-words">{value}</dd></div>)}</dl>}
        <div className="flex flex-wrap items-center justify-between gap-2">
          <p className="soft">Use made-up names only.</p>
          {!start && <button type="button" className="btn-quiet" disabled={busy || !chat} onClick={() => setChat(null)}>Start a new chat</button>}
        </div>
      </div>
    </Panel>
  );
}

const SITES = { instagram: "Instagram", tiktok: "TikTok", facebook: "Facebook" };

/** The first message to a shop that never wrote to us, made from what its own page shows. A person sends it. */
function First({ b, onTrouble }) {
  const [at, setAt] = useState(0);
  const [lang, setLang] = useState("ne");
  const [chat, setChat] = useState(null);
  const [copied, setCopied] = useState(false);
  const shop = b.shops[at];
  const pick = (i, l) => { setAt(i); setLang(l); setChat(null); setCopied(false); };
  const copy = () => navigator.clipboard.writeText(shop.opener[lang]).then(() => setCopied(true)).catch(() => onTrouble("The browser didn't let it copy. Select the message and copy it."));
  const reply = async () => {
    try { setChat(await api.post("/admin/agents/lead/opener", { shop: shop.name, site: shop.site, problems: shop.problems, asks: shop.asks, lang })); onTrouble(""); } catch (x) { onTrouble(wordsOf(x)); }
  };

  return (
    <div className="grid items-start gap-x-5 lg:grid-cols-[2fr_3fr]">
      <Panel title="Made-up shops" aside="What their pages show">
        <ul>
          {b.shops.map((x, i) => (
            <li key={x.name} className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
              <button type="button" aria-pressed={at === i} onClick={() => pick(i, lang)} className={`block min-h-[44px] w-full px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800 sm:px-5 ${at === i ? "bg-sun-pale dark:bg-slate-800" : ""}`}>
                <span className="font-semibold">{x.name}</span> <span className="soft text-sm">{SITES[x.site]}</span><span className="soft block text-[15px]">{x.seen}.</span>
              </button>
            </li>
          ))}
        </ul>
      </Panel>
      <div>
        <Panel title={`First message to ${shop.name}`}>
          <div className="space-y-4 px-4 py-4 sm:px-5">
            <div role="group" aria-label="Language" className="flex gap-2">{[["ne", "Nepali"], ["en", "English"]].map(([k, name]) => <button key={k} type="button" aria-pressed={lang === k} onClick={() => pick(at, k)} className={`btn ${picked(lang === k)}`}>{name}</button>)}</div>
            <p className={`w-fit max-w-[95%] whitespace-pre-line break-words rounded-2xl px-3.5 py-2.5 ${SIDE.out}`}>{shop.opener[lang]}</p>
            <div className="flex flex-wrap gap-2"><button type="button" className="btn" onClick={copy}>{copied ? "Copied" : "Copy the message"}</button>{!chat && <button type="button" className="btn-main" onClick={reply}>Reply as this shop</button>}</div>
            <p className="soft text-pretty">These shops never wrote to you, so a person sends the message by hand. It says only what the shop's page shows, and a “no” ends it.</p>
          </div>
        </Panel>
        {chat && <Try key={chat.id} b={b} place="whatsapp" start={chat} title={`You are ${shop.name}`} onTrouble={onTrouble} />}
      </div>
    </div>
  );
}

/** What the team reads in Slack when a talk on the website ends. */
function Report({ r }) {
  return (
    <div className="space-y-2.5 break-words px-4 py-4 sm:px-5">
      <p><span className="font-semibold">{r.title}</span><span className="block">{r.heat}</span></p>
      {r.serious.map((x) => <p key={x} className={noteCls("bad")}>Serious: {x}</p>)}
      {r.flags.map((x) => <p key={x} className={noteCls("warn")}>{x}</p>)}
      {r.good.map((x) => <p key={x} className={noteCls("ok")}>{x}</p>)}
      <p>{r.summary}</p>
      <p><span className="font-semibold">Next:</span> {r.next}</p>
      {r.facts.length > 0 && <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">{r.facts.map(([name, value]) => <div key={name} className="contents"><dt className="soft">{name}</dt><dd className="min-w-0">{value}</dd></div>)}</dl>}
      <details><summary className="cursor-pointer py-1 font-medium">The talk</summary><p className="whitespace-pre-line text-[15px]">{r.talk}</p></details>
      {!r.lead && <p className="soft">Somebody who only looks for a parcel isn't reported.</p>}
    </div>
  );
}

/** The website needs one link from here. It carries the key, so it is shown once. */
function Connect({ b, onTrouble }) {
  const [link, setLink] = useState("");
  const [sure, setSure] = useState(false);
  const [copied, setCopied] = useState(false);
  const make = async () => {
    try { setLink((await api.post("/admin/agents/lead/website-link")).link); setCopied(false); setSure(false); onTrouble(""); } catch (x) { onTrouble(wordsOf(x)); }
  };
  const copy = () => navigator.clipboard.writeText(link).then(() => setCopied(true)).catch(() => onTrouble("The browser didn't let it copy. Select the link and copy it."));
  return (
    <Panel title="Connect the website" aside={b.website_on ? <State tone="ok">A link is made</State> : <State tone="warn">Not yet</State>}>
      <div className="space-y-3 px-4 py-4 sm:px-5">
        <p className="max-w-prose text-pretty">Make the link here and copy it. Then paste it in the website's admin, under “Website chat”. The chat and the pickup requests both use it.</p>
        {link && <><input readOnly aria-label="The link for the website" value={link} onFocus={(e) => e.target.select()} className="field !mt-0" /><p className="soft">It is shown only now. Give it to nobody else.</p></>}
        <div className="flex flex-wrap gap-2">
          {link && <button type="button" className="btn-main" onClick={copy}>{copied ? "Copied" : "Copy the link"}</button>}
          {!link && !b.website_on && <button type="button" className="btn-main" onClick={make}>Make the link</button>}
          {!link && b.website_on && !sure && <button type="button" className="btn" onClick={() => setSure(true)}>Make a new link</button>}
          {!link && sure && <><button type="button" className="btn-main" onClick={make}>Yes, the old one stops</button><button type="button" className="btn-quiet" onClick={() => setSure(false)}>Keep the old one</button></>}
        </div>
        {!b.slack_on && <p className={noteCls("warn")}>Slack doesn't get the reports yet. In Settings, Slack, switch on the marketing channel and “Talk on the website chat”.</p>}
      </div>
    </Panel>
  );
}

function SiteChat({ b, busy, onTrouble, onLoad, onSwitch }) {
  const [chat, setChat] = useState(null);
  const [open, setOpen] = useState(null);
  return (
    <>
      <section aria-label="The website chat's switch" className="panel mb-5 flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-5">
        <p className="max-w-prose text-pretty">{b.site_chat ? "On. Visitors of the website get answers there." : "Off. Visitors of the website don't see the chat."}<span className="soft block">A talk that is quiet for 10 minutes goes to Slack as a report, a complaint after 2.</span></p>
        <button type="button" className="btn" disabled={busy} onClick={() => onSwitch(!b.site_chat)}>{b.site_chat ? "Switch it off" : "Switch it on"}</button>
      </section>
      <Connect b={b} onTrouble={onTrouble} />
      <div className="grid items-start gap-x-5 lg:grid-cols-[3fr_2fr]">
        <Try key="site" b={b} place="site" title="Write as a visitor would" onTrouble={onTrouble} onChat={setChat} />
        <Panel title="What Slack would get">{chat?.report ? <Report r={chat.report} /> : <Empty>Write in the chat, and the report builds up here.</Empty>}</Panel>
      </div>
      <Panel title="Talks on the website" aside={<button type="button" className="btn-quiet" onClick={onLoad}>Show new talks</button>}>
        {b.talks.length === 0 && <Empty>Nobody has written there yet.</Empty>}
        {b.talks.map((c) => (
          <div key={c.id} className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
            <button type="button" aria-expanded={open === c.id} onClick={() => setOpen(open === c.id ? null : c.id)} className="flex min-h-[44px] w-full items-center justify-between gap-3 px-4 py-2 text-left hover:bg-slate-50 dark:hover:bg-slate-800 sm:px-5">
              <span className="min-w-0 break-words">{c.report.title}<span className="soft block text-sm">{when(c.updated_at)}</span></span><State tone={c.report.serious.length ? "bad" : c.report.heat === "Hot" ? "ok" : ""}>{c.report.heat}</State>
            </button>
            {open === c.id && <Report r={c.report} />}
          </div>
        ))}
      </Panel>
    </>
  );
}

function MadeUp({ b, onTrouble }) {
  const [r, setR] = useState(null);
  const [busy, setBusy] = useState(false);
  const [open, setOpen] = useState(null);
  const go = async () => {
    setBusy(true);
    try { setR(await api.post("/admin/agents/lead/examples")); onTrouble(""); } catch (x) { onTrouble(wordsOf(x)); } finally { setBusy(false); }
  };
  const rows = r ? [...r.rows].sort((x, y) => y.wrong.length - x.wrong.length) : [];

  return (
    <Panel title="Made-up chats">
      <div className="space-y-3 px-4 py-4 sm:px-5">
        <p className="soft text-pretty">{b.chat_count} chats with prices, complaints, STOP, taps and tricks. Run them after each change to the SOP page.</p>
        <button type="button" className="btn-main" disabled={busy} onClick={go}>{busy ? "Running" : r ? "Run them again" : "Run the made-up chats"}</button>
        <p className={b.rates.problem ? noteCls("warn") : "soft"}>{b.rates.problem ?? `Prices of ${b.rates.places.toLocaleString("en-IN")} places, ${b.rates.at ? `read from the website ${when(b.rates.at)}` : "from the website's list"}.`}</p>
        {r && <p role="status" className={`font-semibold ${noteCls(r.right === r.chats ? "ok" : "bad")}`}>{resultWords(r)}</p>}
      </div>
      {r && (
        <ul className="max-h-[24rem] overflow-y-auto border-t border-slate-200 dark:border-slate-800">
          {rows.map((x) => (
            <li key={x.name} className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
              <button type="button" aria-expanded={open === x.name} onClick={() => setOpen(open === x.name ? null : x.name)} className="flex min-h-[44px] w-full items-center justify-between gap-3 px-4 py-2 text-left hover:bg-slate-50 dark:hover:bg-slate-800 sm:px-5">
                <span className="min-w-0">{x.name}</span><State tone={x.wrong.length ? "bad" : "ok"}>{x.wrong.length ? "Wrong" : "Right"}</State>
              </button>
              {open === x.name && <div className="space-y-3 px-4 pb-4 pt-1 sm:px-5">{x.wrong.map((w) => <p key={w} className={noteCls("bad")}>{w}.</p>)}<Talk messages={x.talk} />{x.why && <p className="soft text-sm">{x.why}.</p>}</div>}
            </li>
          ))}
        </ul>
      )}
    </Panel>
  );
}

function Field({ label, about, ...p }) {
  const id = useId();
  return <div className="min-w-0"><label htmlFor={id} className="font-medium">{label}</label>{about && <p id={`${id}-about`} className="soft text-pretty text-[15px]">{about}</p>}<input id={id} aria-describedby={about ? `${id}-about` : undefined} {...p} onChange={(e) => p.onChange(e.target.value)} className={`field ${p.className ?? ""}`} /></div>;
}

const Both = ({ of, value, can, onChange }) => (
  <div className="grid gap-x-4 gap-y-2 sm:grid-cols-2">
    <Field label={`${of}, in English`} value={value.en} maxLength={300} disabled={!can} onChange={(en) => onChange({ ...value, en })} />
    <Field label={`${of}, in Nepali`} value={value.ne} maxLength={300} disabled={!can} onChange={(ne) => onChange({ ...value, ne })} />
  </div>
);

const QUESTIONS = { shop: "The shop's name", pickup: "The pickup place", per_day: "Parcels a day", goods: "What it sells" };
const Part = ({ title, about, children }) => <Panel title={title}><div className="space-y-5 px-4 py-4 sm:px-5">{about && <p className="soft max-w-prose text-pretty">{about}</p>}{children}</div></Panel>;
const TakeOut = ({ of, can, onClick }) => <button type="button" aria-label={`Take out ${of || "this line"}`} disabled={!can} onClick={onClick} className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-xl hover:bg-slate-100 dark:hover:bg-slate-800">×</button>;

function Sop({ b, busy, onSave }) {
  const [d, setD] = useState(b.sop);
  const can = !busy;
  const put = (x) => setD({ ...d, ...x });
  const line = (key, i, x) => put({ [key]: d[key].map((y, n) => (n === i ? { ...y, ...x } : y)) });
  const out = (key, i) => put({ [key]: d[key].filter((_, n) => n !== i) });
  const number = (x) => (x === "" ? "" : Number(x.replace(/\D/g, "")));
  const changed = !same(d, b.sop);

  return (
    <form onSubmit={(e) => { e.preventDefault(); onSave(d); }}>
      <Part title="Greeting" about="Nepali is written in English letters, as shops write it.">
        <Both of="Greeting" value={d.greeting} can={can} onChange={(greeting) => put({ greeting })} />
      </Part>

      <Part title="Small talk" about="Who only says hello gets a joke and an easy question, never a guess about a problem. Who asks something gets the answer at once.">
        {d.talk.map((t, i) => (
          <details key={t.key} className="border-t border-slate-200 pt-3 first:border-t-0 first:pt-0 dark:border-slate-800">
            <summary className="min-h-[44px] cursor-pointer py-2 font-semibold">{t.name}</summary>
            <div className="space-y-4 pb-2 pt-1">
              <Both of="It writes" value={t} can={can} onChange={(x) => line("talk", i, x)} />
              {t.words !== "" && <Field label="Words a shop writes" value={t.words} maxLength={300} disabled={!can} onChange={(words) => line("talk", i, { words })} />}
            </div>
          </details>
        ))}
      </Part>

      <Part title="What bothers shops" about="Once a shop names a problem, the agent answers that one. {rs}, {kg}, {places} and {site} are filled in by themselves.">
        {d.problems.map((p, i) => (
          <details key={p.key} className="border-t border-slate-200 pt-3 first:border-t-0 first:pt-0 dark:border-slate-800">
            <summary className="min-h-[44px] cursor-pointer py-2 font-semibold">{p.name}</summary>
            <div className="space-y-4 pb-2 pt-1">
              {p.hook.ne !== "" && <Both of="First message" value={p.hook} can={can} onChange={(hook) => line("problems", i, { hook })} />}
              <Both of="Answer" value={p.answer} can={can} onChange={(answer) => line("problems", i, { answer })} />
              {p.words !== "" && <Field label="Words a shop writes" value={p.words} maxLength={300} disabled={!can} onChange={(words) => line("problems", i, { words })} />}
            </div>
          </details>
        ))}
      </Part>

      <Part title="Questions" about="Asked only after the shop says yes to a parcel. The pickup place is enough, and each one more makes it a form.">
        {d.steps.map((s, i) => (
          <fieldset key={s.key} className="border-t border-slate-200 pt-4 dark:border-slate-800">
            <legend className="sr-only">{QUESTIONS[s.key]}</legend>
            <label className="mb-2 inline-flex min-h-[44px] items-center gap-2.5 font-semibold"><input type="checkbox" checked={s.on} disabled={!can} onChange={(e) => line("steps", i, { on: e.target.checked })} className="h-5 w-5 accent-brand-600" />{i + 1}. {QUESTIONS[s.key]}</label>
            <Both of="Question" value={s} can={can} onChange={(x) => line("steps", i, x)} />
          </fieldset>
        ))}
      </Part>

      <Part title="Facts" about="What it may say besides prices. It answers with a fact when a shop writes one of its words. Put commas between the words.">
        {d.facts.map((f, i) => (
          <fieldset key={i} className="space-y-3 border-t border-slate-200 pt-4 first:border-t-0 first:pt-0 dark:border-slate-800">
            <legend className="sr-only">{f.name || "New fact"}</legend>
            <div className="flex items-end gap-2"><div className="grid min-w-0 flex-1 gap-x-4 gap-y-2 sm:grid-cols-2"><Field label="Fact" value={f.name} maxLength={60} disabled={!can} onChange={(name) => line("facts", i, { name })} /><Field label="Words a shop writes" value={f.words} maxLength={300} disabled={!can} onChange={(words) => line("facts", i, { words })} /></div><TakeOut of={f.name} can={can} onClick={() => out("facts", i)} /></div>
            <Both of="Answer" value={f} can={can} onChange={(x) => line("facts", i, x)} />
          </fieldset>
        ))}
        <button type="button" className="btn" disabled={!can || d.facts.length >= 30} onClick={() => put({ facts: [...d.facts, { name: "", words: "", en: "", ne: "" }] })}>Add a fact</button>
      </Part>

      <Part title="Prices" about="Outside the valley it uses the website's price list, so there is nothing to type. This is the price inside the valley, as on the website.">
        <div className="grid max-w-xl grid-cols-3 items-end gap-3">
          <Field label="Price, Rs" inputMode="numeric" value={d.valley.base} disabled={!can} onChange={(x) => put({ valley: { ...d.valley, base: number(x) } })} />
          <Field label="Up to, kg" inputMode="numeric" value={d.valley.up_to_kg} disabled={!can} onChange={(x) => put({ valley: { ...d.valley, up_to_kg: number(x) } })} />
          <Field label="Each extra kg, Rs" inputMode="numeric" value={d.valley.extra_kg} disabled={!can} onChange={(x) => put({ valley: { ...d.valley, extra_kg: number(x) } })} />
        </div>
      </Part>

      <Part title="Hand over to a person" about="Complaints, money, bank accounts, discounts, parcels on their way and “I want a person” always go to a person. Add more here.">
        {d.hand_over.map((h, i) => (
          <div key={i} className="flex items-end gap-2"><div className="grid min-w-0 flex-1 gap-x-4 gap-y-2 sm:grid-cols-2"><Field label="When" value={h.why} maxLength={80} disabled={!can} onChange={(why) => line("hand_over", i, { why })} /><Field label="Words a shop writes" value={h.words} maxLength={300} disabled={!can} onChange={(words) => line("hand_over", i, { words })} /></div><TakeOut of={h.why} can={can} onClick={() => out("hand_over", i)} /></div>
        ))}
        <button type="button" className="btn" disabled={!can || d.hand_over.length >= 30} onClick={() => put({ hand_over: [...d.hand_over, { why: "", words: "" }] })}>Add one</button>
        <div className="grid max-w-2xl gap-x-4 gap-y-2 border-t border-slate-200 pt-4 dark:border-slate-800 sm:grid-cols-2">
          <Field label="Who a shop can call" about="The agent gives this name and number when a person takes over." value={d.person.name} maxLength={60} disabled={!can} placeholder="Name" onChange={(name) => put({ person: { ...d.person, name } })} />
          <Field label="Their phone" about="Empty: it says only that the team answers in the chat." value={d.person.phone} maxLength={20} inputMode="tel" disabled={!can} onChange={(phone) => put({ person: { ...d.person, phone } })} />
        </div>
      </Part>

      <Part title="Hours and limits">
        <label className="inline-flex min-h-[44px] items-center gap-2.5"><input type="checkbox" checked={d.hours.always} disabled={!can} onChange={(e) => put({ hours: { ...d.hours, always: e.target.checked } })} className="h-5 w-5 accent-brand-600" />Answer day and night</label>
        {!d.hours.always && <div className="grid max-w-sm grid-cols-2 gap-3"><Field label="From" type="time" value={d.hours.from} disabled={!can} onChange={(from) => put({ hours: { ...d.hours, from } })} /><Field label="To" type="time" value={d.hours.to} disabled={!can} onChange={(to) => put({ hours: { ...d.hours, to } })} /></div>}
        <div className="max-w-sm"><Field label="Most answers in one chat" about="After that a person takes over." inputMode="numeric" value={d.most_replies} disabled={!can} onChange={(x) => put({ most_replies: number(x) })} /></div>
      </Part>

      <div className="sticky bottom-0 -mx-1 flex flex-wrap items-center gap-2.5 border-t border-slate-200 bg-white px-1 py-3 dark:border-slate-800 dark:bg-slate-950">
        <button className="btn-main" disabled={!can || !changed}>Save the SOP page</button>
        {changed && <button type="button" className="btn-quiet" disabled={!can} onClick={() => setD(b.sop)}>Undo my changes</button>}
        {!changed && !same(d, b.first) && <button type="button" className="btn-quiet" disabled={!can} onClick={() => setD(b.first)}>Fill in the starting page</button>}
        <span className="soft">{changed ? "Not saved yet" : `Version ${b.version}`}</span>
      </div>
    </form>
  );
}

function Leads({ b, busy, onStop }) {
  return (
    <Panel title="Website leads" aside="The last 30">
      {!b.website_on && <p className={`border-b border-slate-200 px-4 py-3.5 dark:border-slate-800 sm:px-5 ${noteCls("warn")}`}>The website isn't connected yet, so its pickup requests don't arrive here. Make the link under Website chat.</p>}
      {b.cases.length === 0 && <Empty>A shop that asks for a pickup on the website shows here, with the day it agreed to hear from you.</Empty>}
      {b.cases.map((c) => (
        <article key={c.id} className="space-y-3 border-t border-slate-200 px-4 py-4 first:border-t-0 dark:border-slate-800 sm:px-5">
          <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <h4 className="min-w-0 break-words font-semibold"><Link to={`/admin/leads/${c.lead.id}`} className="hover:underline">{c.lead.name}</Link></h4>
            <State tone={STAGES[c.stage][0]}>{STAGES[c.stage][1]}</State>
          </header>
          <p className="soft text-[15px]">{c.agreed_at ? `Agreed ${when(c.agreed_at)}: ${c.agreed_how}.` : "Never agreed to hear from you."}{c.why && c.stage === "person" ? ` ${c.why}.` : ""}</p>
          <Talk messages={c.messages} empty="" />
          <div className="flex flex-wrap items-center justify-between gap-2"><span className="soft text-sm">{c.messages.some((m) => m.way === "out") ? "The agent's answer was not sent." : ""}</span>
            <button type="button" className="btn" disabled={busy} onClick={() => onStop(c, !c.stopped)}>{c.stopped ? "Take STOP off" : "Mark STOP"}</button></div>
        </article>
      ))}
    </Panel>
  );
}

function Changes({ b }) {
  return (
    <Panel title="Changes" aside="Each one is kept">
      {b.changes.length === 0 && <Empty>Nothing was changed yet.</Empty>}
      {b.changes.map((c) => <div key={c.id} className="panel-row justify-between"><span>{c.what}<span className="soft block text-sm">{c.by}, {when(c.at)}</span></span><span className="soft text-sm">Version {c.version}</span></div>)}
    </Panel>
  );
}
