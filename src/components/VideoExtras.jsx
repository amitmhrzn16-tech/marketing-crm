import { useState } from "react";
import { api } from "../lib/api";
import { State, noteCls } from "./ui.jsx";
import { COLOURS, DESIGNS, LANGUAGES, PLATFORMS, WAYS, captionHelp } from "../lib/videos.js";

const busyWith = (t) => t?.state === "waiting" || t?.state === "working";
const Going = ({ t, words }) => (busyWith(t) ? <p className="mt-2"><State tone="run">{t.state === "working" ? words : "Waiting for the studio computer"}</State></p> : t?.state === "failed" ? <p className={`mt-2 text-sm ${noteCls("bad")}`}>{t.word}</p> : null);

/** Thumbnails for a finished video: see them, choose one, make others. */
export function Covers({ v, busy, run }) {
  const [a, setA] = useState({ design: "mix", colour: v.settings?.colour ?? "yellow", words: "" });
  const own = v.kind === "redesign"; // a film is drawn with its own characters, so the designs differ by themselves
  const on = (k) => (e) => setA({ ...a, [k]: e.target.value });
  return (
    <section>
      <h5 className="font-semibold">Thumbnails</h5>
      {v.covers.length > 0 && (
        <ul className="mt-2 grid grid-cols-2 gap-4 sm:grid-cols-3">
          {v.covers.map((c) => <Cover key={c.id} c={c} v={v} busy={busy} run={run} />)}
        </ul>
      )}
      <Going t={v.cover_task} words="Making three thumbnails" />
      {!busyWith(v.cover_task) && (
        <form className="mt-3 grid gap-3 sm:grid-cols-3" onSubmit={(e) => { e.preventDefault(); run(v.id, () => api.post("/studio-tasks", { kind: "cover", video: v.id, ...a }), "Three thumbnails come in a few minutes."); }}>
          {own && <label className="text-sm font-semibold">Design<select className="field" value={a.design} onChange={on("design")}>{Object.entries(DESIGNS).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></label>}
          <label className="text-sm font-semibold">Colour of the main word<select className="field" value={a.colour} onChange={on("colour")}>{Object.entries(COLOURS).map(([k, [w]]) => <option key={k} value={k}>{w}</option>)}</select></label>
          <label className="text-sm font-semibold">Your words, 1 to 3<input className="field" maxLength={40} value={a.words} onChange={on("words")} placeholder="Empty: the studio writes them" /></label>
          <div className="sm:col-span-3"><button disabled={!!busy} className="btn">{v.covers.length ? "Make three more" : "Make three thumbnails"}</button></div>
        </form>
      )}
    </section>
  );
}

function Cover({ c, v, busy, run }) {
  const [src] = useState(() => api.at(c.src)); // the signed address changes with every load
  const mine = v.cover === c.id;
  return (
    <li className="min-w-0">
      <img src={src} alt={c.words ? `Thumbnail with the words: ${c.words}` : "Thumbnail without words"} loading="lazy" className={`w-full rounded-xl bg-slate-200 object-cover dark:bg-slate-800 ${c.up ? "aspect-[9/16]" : "aspect-video"} ${mine ? "ring-4 ring-brand-600 dark:ring-brand-300" : ""}`} />
      {c.why && <p className="soft mt-1.5 text-pretty text-sm">{c.why}</p>}
      <div className="mt-1.5 flex flex-wrap gap-2">
        <button type="button" disabled={!!busy || mine} aria-pressed={mine} className="btn" onClick={() => run(v.id, () => api.post(`/videos/${v.id}/cover`, { id: c.id }))}>{mine ? "Chosen" : "Choose"}</button>
        <a className="btn-quiet" href={src} download={`thumbnail-${v.id}-${c.id}.jpg`}>Download</a>
      </div>
    </li>
  );
}

/** Captions for a finished video, written from what is said in it. */
export function Captions({ v, busy, run }) {
  const [a, setA] = useState({ platform: "instagram", language: v.language, way: "mix" });
  const on = (k) => (e) => setA({ ...a, [k]: e.target.value });
  const pick = (k, label, all) => <label className="text-sm font-semibold">{label}<select className="field" value={a[k]} onChange={on(k)}>{Object.entries(all).map(([x, w]) => <option key={x} value={x}>{w}</option>)}</select></label>;
  return (
    <section>
      <h5 className="font-semibold">Captions for the post</h5>
      <div className="mt-2 space-y-4">{v.captions.map((c, i) => <Caption key={`${i}${c.text.slice(0, 30)}`} c={c} />)}</div>
      <Going t={v.caption_task} words="Writing three captions" />
      {!busyWith(v.caption_task) && (
        <form className="mt-3 grid gap-3 sm:grid-cols-3" onSubmit={(e) => { e.preventDefault(); run(v.id, () => api.post("/studio-tasks", { kind: "caption", video: v.id, ...a }), "Three captions come in about a minute."); }}>
          {pick("way", "How it begins", WAYS)}{pick("platform", "Where", PLATFORMS)}{pick("language", "Language", LANGUAGES)}
          <div className="sm:col-span-3"><button disabled={!!busy} className="btn">{v.captions.length ? "Write three more" : "Write three captions"}</button></div>
        </form>
      )}
      {v.captions.length > 0 && <p className="soft mt-3 text-sm">A computer wrote these. Check prices, names and how people can reach you before you post.</p>}
    </section>
  );
}

function Caption({ c }) {
  const [text, setText] = useState(c.text);
  const [done, setDone] = useState(false);
  const copy = async () => { try { await navigator.clipboard.writeText(text); setDone(true); setTimeout(() => setDone(false), 2500); } catch { /* the text can still be marked by hand */ } };
  return (
    <div>
      <label className="text-sm font-semibold">{c.title}<textarea rows={Math.min(14, text.split("\n").length + 2)} maxLength={2200} value={text} onChange={(e) => setText(e.target.value)} className="field" /></label>
      <CaptionHelp text={text} />
      <button type="button" className="btn mt-2" onClick={copy}>{done ? "Copied" : "Copy"}</button>
    </div>
  );
}

/** Checks a caption while somebody writes it. */
export function CaptionHelp({ text }) {
  const all = captionHelp(text);
  const bad = all.filter(([ok]) => !ok);
  if (!all.length) return null;
  return (
    <ul aria-live="polite" className="mt-2 space-y-1 text-sm">
      {bad.length === 0 && <li className={noteCls("ok")}>Good to post. {all[0][1]}</li>}
      {bad.map(([, w]) => <li key={w} className={noteCls("warn")}>{w}</li>)}
    </ul>
  );
}
