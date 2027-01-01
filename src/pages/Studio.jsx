import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";
import { HELP, taskStateOf, titleOf } from "../lib/studio.js";
import { makerOf } from "../lib/videos.js";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });

/** Ideas, scripts, captions and the study of a video. The studio computer writes them. An idea goes on to the Videos page with one press. */
export default function Studio() {
  const { user } = useAuth();
  const go = useNavigate();
  const [d, setD] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [busy, setBusy] = useState("");
  const [kind, setKind] = useState("ideas");
  const [open, setOpen] = useState(null);

  const load = useCallback(() => api.get("/studio-tasks").then(setD).catch((e) => setTrouble(wordsOf(e))), []);
  useEffect(() => { load(); }, [load]);
  const going = d?.tasks.some((t) => t.state === "waiting" || t.state === "working");
  useEffect(() => { if (!going) return; const t = setInterval(load, 10_000); return () => clearInterval(t); }, [going, load]);

  async function run(what, does) {
    setBusy(what); setTrouble("");
    try { await does(); await load(); return true; } catch (e) { setTrouble(wordsOf(e)); return false; } finally { setBusy(""); }
  }

  if (!d) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  const [tone, words] = makerOf(d.maker);
  return (
    <Page about="Ask for ideas, a script or a caption, or find out why a video works. The studio computer writes the answer.">
      <Trouble>{trouble}</Trouble>
      <p className="mb-4"><State tone={tone}>{words}</State></p>
      <Panel>
        <div role="group" aria-label="What do you need?" className="flex flex-wrap gap-2.5 border-b border-slate-200 p-4 dark:border-slate-800 sm:px-5">
          {Object.entries(HELP).map(([k, h]) => <button key={k} type="button" aria-pressed={kind === k} className={kind === k ? "btn-main" : "btn"} onClick={() => setKind(k)}>{h.name}</button>)}
        </div>
        <Ask key={kind} kind={kind} busy={busy} send={(v) => run("ask", () => api.post("/studio-tasks", { kind, ...v }))} />
      </Panel>
      <Panel title="Your answers">
        {d.tasks.length === 0 && <Empty>Nothing yet. Choose what you need above and press the button.</Empty>}
        {d.tasks.map((t) => <One key={t.id} t={t} busy={busy} run={run} open={open === t.id} flip={() => setOpen(open === t.id ? null : t.id)}
          film={(v) => go(`${user.role === "admin" ? "/admin" : "/content_creator"}/videos`, { state: { ask: v } })} />)}
      </Panel>
    </Page>
  );
}

function Ask({ kind, busy, send }) {
  const h = HELP[kind];
  const [v, setV] = useState(h.blank);
  const on = (k) => (e) => setV({ ...v, [k]: e.target.value });
  const box = { required: !!h.text.must, maxLength: h.text.most, value: v[h.text.key], onChange: on(h.text.key), className: "field", placeholder: h.text.hint };
  return (
    <form className="grid gap-4 p-4 sm:grid-cols-3 sm:p-5" onSubmit={async (e) => { e.preventDefault(); if (await send(v)) setV({ ...v, [h.text.key]: "" }); }}>
      <p className="soft text-pretty sm:col-span-3">{h.about} It takes {h.takes} when the studio computer is free.</p>
      {Object.entries(h.pick).map(([k, p]) => <label key={k} className="font-semibold">{p.label}<select className="field" value={v[k]} onChange={on(k)}>{Object.entries(p.all).map(([x, w]) => <option key={x} value={x}>{w}</option>)}</select></label>)}
      <label className="font-semibold sm:col-span-3">{h.text.label}{h.text.line ? <input type="url" {...box} /> : <textarea rows={3} {...box} />}</label>
      <div className="sm:col-span-3"><button disabled={!!busy} className="btn-main">{busy === "ask" ? "Sending" : h.name}</button></div>
    </form>
  );
}

function One({ t, busy, run, open, flip, film }) {
  const [tone, words] = taskStateOf(t);
  return (
    <article className="border-t border-slate-200 px-4 py-4 first:border-t-0 dark:border-slate-800 sm:px-5">
      <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
        <div className="min-w-0 flex-1">
          <h4 className="line-clamp-2 break-words font-semibold">{titleOf(t)}</h4>
          <p className="soft text-sm">{HELP[t.kind]?.name}{t.asker && `, for ${t.asker}`}, {when(t.created_at)}</p>
        </div>
        <State tone={tone}>{words}</State>
      </div>
      {t.state === "failed" && t.word && <p className={`mt-2 break-words text-sm ${noteCls("bad")}`}>{t.word}</p>}
      <div className="mt-3 flex flex-wrap gap-2.5">
        {t.state === "done" && <button type="button" className="btn" aria-expanded={open} onClick={flip}>{open ? "Close" : "Read it"}</button>}
        {t.state === "failed" && <button type="button" disabled={!!busy} className="btn-main" onClick={() => run(t.id, () => api.post(`/studio-tasks/${t.id}/again`))}>Try again</button>}
        <button type="button" disabled={!!busy} className="btn-quiet" onClick={() => window.confirm("Remove this? It can't be brought back.") && run(t.id, () => api.del(`/studio-tasks/${t.id}`))}>Remove</button>
      </div>
      {open && t.answer && (
        <div className="mt-4 max-w-3xl space-y-3">
          {t.answer.parts.map((p, i) => <Part key={i} p={p} film={film} />)}
          {t.answer.links?.length > 0 && <div><h5 className="font-semibold">Where it comes from</h5><ul className="mt-1 space-y-1">{t.answer.links.map((l) => <li key={l.url}><a href={l.url} target="_blank" rel="noopener noreferrer nofollow" className="break-words underline">{l.name}</a></li>)}</ul></div>}
          <p className="soft text-sm">A computer wrote this. Check facts, prices and names before you post.</p>
        </div>
      )}
    </article>
  );
}

function Part({ p, film }) {
  const [done, setDone] = useState(false);
  const copy = async () => { try { await navigator.clipboard.writeText(p.text); setDone(true); setTimeout(() => setDone(false), 2500); } catch { /* the text can still be marked by hand */ } };
  return (
    <section className="rounded-xl bg-slate-50 p-4 dark:bg-slate-950">
      <h5 className="break-words font-semibold">{p.title}</h5>
      <p className="mt-1 max-w-prose whitespace-pre-wrap break-words">{p.text}</p>
      <div className="mt-3 flex flex-wrap gap-2.5">
        {p.video && <button type="button" className="btn" onClick={() => film(p.video)}>Ask for this video</button>}
        <button type="button" className="btn-quiet" onClick={copy}>{done ? "Copied" : "Copy"}</button>
      </div>
    </section>
  );
}
