import { useCallback, useEffect, useId, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { MODES, STAGES, knownOf, resultWords, same } from "../lib/agent.js";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });
const PARTS = [["try", "Try it"], ["sop", "SOP page"], ["leads", "Website leads"], ["changes", "Changes"]];
const picked = (on) => (on ? "!border-brand-600 !bg-sun-pale dark:!border-brand-300 dark:!bg-slate-800" : "");

/** The Lead agent: its switch, a chat to try it in, its SOP page, and the cases of website leads. It sends nothing. */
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
    <Page about="It answers new shops: it asks four questions and gives the price. This is a test version, so it sends nobody anything.">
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

      {part === "try" && <Try b={b} onTrouble={setTrouble} />}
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

function Try({ b, onTrouble }) {
  const [chat, setChat] = useState(b.practice[0] ?? null);
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  const end = useRef(null);
  const count = chat?.messages.length ?? 0;
  useEffect(() => { if (end.current) end.current.scrollTop = end.current.scrollHeight; }, [count]);

  const send = async (e) => {
    e.preventDefault();
    if (!text.trim()) return;
    setBusy(true);
    try { setChat(await api.post("/admin/agents/lead/practice", { chat_id: chat?.id ?? null, text })); setText(""); onTrouble(""); } catch (x) { onTrouble(wordsOf(x)); } finally { setBusy(false); }
  };
  const known = knownOf(chat?.known);

  return (
    <div className="grid items-start gap-x-5 lg:grid-cols-[3fr_2fr]">
      <Panel title="Write as a shop would" aside={chat ? <State tone={STAGES[chat.stage][0]}>{STAGES[chat.stage][1]}</State> : ""}>
        <div ref={end} tabIndex={0} role="log" aria-label="The chat" className="h-[22rem] overflow-y-auto px-4 py-4 sm:px-5">
          <Talk messages={chat?.messages ?? []} empty={'Start with "Namaste" or "Pokhara samma kati parcha?". The agent answers below.'} />
        </div>
        <form onSubmit={send} className="flex gap-2 border-t border-slate-200 p-3 dark:border-slate-800 sm:px-5">
          <input aria-label="Your message as the shop" value={text} maxLength={1000} onChange={(e) => setText(e.target.value)} placeholder="Message" className="field !mt-0 min-w-0 flex-1" />
          <button className="btn-main" disabled={busy || !text.trim()}>{busy ? "Writing" : "Send"}</button>
        </form>
        <div className="border-t border-slate-200 px-4 py-3.5 text-[15px] dark:border-slate-800 sm:px-5">
          {chat?.why && <p className={noteCls(chat.stage === "person" ? "warn" : "")}>{chat.why}.</p>}
          {known.length > 0 && <dl className="mt-1 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">{known.map(([name, value]) => <div key={name} className="contents"><dt className="soft">{name}</dt><dd className="min-w-0 break-words">{value}</dd></div>)}</dl>}
          <div className="flex flex-wrap items-center justify-between gap-2">
            <p className="soft">Use made-up names only.</p>
            <button type="button" className="btn-quiet" disabled={busy || !chat} onClick={() => setChat(null)}>Start a new chat</button>
          </div>
        </div>
      </Panel>
      <MadeUp b={b} onTrouble={onTrouble} />
    </div>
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
        <p className="soft text-pretty">60 chats with prices, complaints, STOP and tricks. Run them after each change to the SOP page.</p>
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
      <Part title="Steps" about="It greets, asks these one at a time, and gives the price. Nepali is written in English letters, as shops write it.">
        <Both of="Greeting" value={d.greeting} can={can} onChange={(greeting) => put({ greeting })} />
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
      {!b.website_on && <p className={`border-b border-slate-200 px-4 py-3.5 dark:border-slate-800 sm:px-5 ${noteCls("warn")}`}>The website isn't connected yet, so its pickup requests don't arrive here.</p>}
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
