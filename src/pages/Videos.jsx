import { useCallback, useEffect, useRef, useState } from "react";
import { useLocation } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import Copy from "../components/Copy.jsx";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";
import { ABOUT, BLANK, KINDS, LANGUAGES, LOOKS, PLATFORMS, SCORES, SECONDS, VOICES, byItself, clock, makerOf, scoreOf, sizeOf, videoStateOf } from "../lib/videos.js";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });

/** Somebody asks for a video here, the studio computer makes it, and an admin approves it. Nothing is published from here. */
export default function Videos() {
  const { user } = useAuth();
  const admin = user.role === "admin";
  const [d, setD] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [said, setSaid] = useState("");
  const [busy, setBusy] = useState("");
  const brought = useLocation().state?.ask; // an idea from the "Ideas and scripts" page
  const [asking, setAsking] = useState(!!brought);

  const load = useCallback(() => api.get("/videos").then(setD).catch((e) => setTrouble(wordsOf(e))), []);
  useEffect(() => { load(); }, [load]);
  const going = d?.videos.some((v) => v.state === "making" || v.state === "waiting");
  useEffect(() => { if (!going) return; const t = setInterval(load, 20_000); return () => clearInterval(t); }, [going, load]);

  async function run(what, does, words = "") {
    setBusy(what); setTrouble(""); setSaid("");
    try { await does(); await load(); setSaid(words); return true; } catch (e) { setTrouble(wordsOf(e)); return false; } finally { setBusy(""); }
  }

  if (!d) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  const [tone, words] = makerOf(d.maker);
  return (
    <Page about="Ask for a video. The studio computer makes it, and an admin approves it. Nothing is posted from here."
      action={!asking && <button type="button" className="btn-main w-full sm:w-auto" onClick={() => setAsking(true)}>Ask for a video</button>}>
      <Trouble>{trouble}</Trouble>
      {said && <p role="status" className="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{said}</p>}
      {asking && <Ask start={brought} can={d.maker.can} busy={busy} close={() => setAsking(false)} send={(v) => run("ask", () => api.post("/videos", v), "Your video is in the list.")} />}
      <p className="mb-4"><State tone={tone}>{words}</State></p>
      <Panel title="Videos" aside={d.videos.some((v) => v.state === "ready") ? `${d.videos.filter((v) => v.state === "ready").length} to check` : ""}>
        {d.videos.length === 0 && <Empty>No video yet. Press &quot;Ask for a video&quot; and write your idea in a few lines.</Empty>}
        {d.videos.map((v) => <One key={v.id} v={v} me={user.id} can={d.maker.can} admin={admin} busy={busy} run={run} />)}
      </Panel>
      {admin && <Maker maker={d.maker} busy={busy} run={run} />}
    </Page>
  );
}

function Ask({ start, can, busy, close, send }) {
  const [v, setV] = useState({ ...BLANK, ...start });
  const alone = byItself(v, can);
  const on = (k) => (e) => setV({ ...v, [k]: k === "seconds" ? Number(e.target.value) : e.target.value });
  const pick = (k, label, all) => (
    <label className="font-semibold">{label}<select value={v[k]} onChange={on(k)} className="field">{Object.entries(all).map(([x, w]) => <option key={x} value={x}>{w}</option>)}</select></label>
  );
  return (
    <Panel title="Ask for a video">
      <form className="grid gap-4 p-5 sm:grid-cols-2" onSubmit={async (e) => { e.preventDefault(); if (await send(v)) close(); }}>
        <label className="font-semibold sm:col-span-2">Name<input required maxLength={120} value={v.title} onChange={on("title")} className="field" placeholder="The parcel that came before the wedding" /></label>
        {pick("kind", "Kind of video", KINDS)}
        {pick("look", "How it looks", LOOKS)}
        {pick("voice", "Voice", VOICES)}
        {pick("language", "Language", LANGUAGES)}
        <label className="font-semibold">Length<select value={v.seconds} onChange={on("seconds")} className="field">{SECONDS.map((s) => <option key={s} value={s}>{s} seconds</option>)}</select></label>
        <label className="font-semibold sm:col-span-2">Your idea or script
          <textarea required rows={6} maxLength={5000} value={v.idea} onChange={on("idea")} className="field" placeholder="What happens first? What is the surprise? How does it end?" />
        </label>
        {alone !== null && <p className={`text-pretty text-sm sm:col-span-2 ${noteCls(alone ? "ok" : "warn")}`}>{alone ? "The studio computer makes this one by itself." : "The studio computer can't make this one by itself. It waits until somebody makes it by hand."}</p>}
        <div className="flex flex-wrap gap-2.5 sm:col-span-2"><button disabled={!!busy} className="btn-main">{busy === "ask" ? "Sending" : "Send it"}</button><button type="button" className="btn" onClick={close}>Cancel</button></div>
      </form>
    </Panel>
  );
}

function One({ v, me, can, admin, busy, run }) {
  const [open, setOpen] = useState("");
  const [tone, words] = videoStateOf(v);
  const [wish, setWish] = useState("");
  const flip = (x) => setOpen(open === x ? "" : x);
  const may = { change: v.state === "ready" || v.state === "failed" || (admin && v.state === "approved"), remove: v.state !== "making" && (admin || v.state !== "approved") };
  return (
    <article className="border-t border-slate-200 px-4 py-4 first:border-t-0 dark:border-slate-800 sm:px-5">
      <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
        <div className="min-w-0">
          <h4 className="break-words font-semibold">{v.title}</h4>
          <p className="soft text-sm">{KINDS[v.kind]}, {v.seconds} seconds, {LANGUAGES[v.language]}{v.asker && `, for ${v.asker}`}, {when(v.created_at)}{v.tries > 1 && `, version ${v.tries}`}</p>
        </div>
        <State tone={tone}>{words}</State>
      </div>
      {v.state === "making" && <div role="progressbar" aria-label={`How far ${v.title} is`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={v.percent} className="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div className="h-full rounded-full bg-brand-600 dark:bg-brand-300" style={{ width: `${v.percent}%` }} /></div>}
      {v.word && <p className={`mt-2 break-words text-sm ${v.state === "failed" ? noteCls("bad") : "soft"}`}>{v.word}</p>}
      {v.state === "waiting" && byItself(v, can) === false && <p className="soft mt-2 text-sm">Somebody makes this one by hand.</p>}
      {v.wish && v.state !== "approved" && v.state !== "ready" && <p className="mt-2 whitespace-pre-wrap break-words text-sm"><span className="font-semibold">To change: </span>{v.wish}</p>}
      {v.state === "approved" && v.checker && <p className="soft mt-2 text-sm">Approved by {v.checker}, {when(v.checked_at)}{scoreOf(v.score) !== null && `, ${scoreOf(v.score)} out of 10`}</p>}

      <div className="mt-3 flex flex-wrap gap-2.5">
        {v.watch && <button type="button" className={v.state === "ready" ? "btn-main" : "btn"} aria-expanded={open === "watch"} onClick={() => flip("watch")}>{open === "watch" ? "Close the video" : v.state === "ready" || v.state === "approved" ? (v.state === "ready" ? "Watch and check" : "Watch") : "Watch the old one"}</button>}
        {admin && v.state === "ready" && <button type="button" disabled={!!busy} className="btn" onClick={() => run(v.id, () => api.post(`/videos/${v.id}/approve`), `"${v.title}" is approved.`)}>Approve</button>}
        {v.state === "failed" && <button type="button" disabled={!!busy} className="btn-main" onClick={() => run(v.id, () => api.post(`/videos/${v.id}/again`))}>Try again</button>}
        {v.state === "approved" && <button type="button" className="btn" aria-expanded={open === "plan"} onClick={() => flip("plan")}>Put on the calendar</button>}
        {may.change && <button type="button" className="btn" aria-expanded={open === "wish"} onClick={() => flip("wish")}>{v.state === "ready" && v.notes.some((n) => n.round === v.tries) ? "Send back with the notes" : "Ask for a change"}</button>}
        <button type="button" className="btn-quiet" aria-expanded={open === "idea"} onClick={() => flip("idea")}>{open === "idea" ? "Hide the idea" : "Show the idea"}</button>
        {may.remove && <button type="button" disabled={!!busy} className="btn-quiet" onClick={() => window.confirm(`Remove "${v.title}"${v.watch ? " and its video" : ""}? It can't be brought back.`) && run(v.id, () => api.del(`/videos/${v.id}`))}>Remove</button>}
      </div>

      {open === "watch" && v.watch && (
        <Review v={v} me={me} admin={admin} busy={busy} run={run} />
      )}
      {open === "idea" && <p className="mt-3 max-w-prose whitespace-pre-wrap break-words rounded-xl bg-slate-50 p-4 dark:bg-slate-950">{v.idea}</p>}
      {open === "wish" && (
        <form className="mt-4" onSubmit={async (e) => { e.preventDefault(); if (await run(v.id, () => api.post(`/videos/${v.id}/change`, { wish }), "It goes back to the studio computer.")) { setOpen(""); setWish(""); } }}>
          <label className="font-semibold">{v.notes.some((n) => n.round === v.tries) ? "Your notes go with it. Anything else?" : "What should be different?"}<textarea required={!v.notes.some((n) => n.round === v.tries)} rows={3} maxLength={2000} value={wish} onChange={(e) => setWish(e.target.value)} className="field" placeholder="The voice is too fast at the start." /></label>
          <button disabled={!!busy} className="btn-main mt-3">Send it back</button>
        </form>
      )}
      {open === "plan" && <Plan busy={busy} send={(p) => run(v.id, () => api.post(`/videos/${v.id}/calendar`, p), "It is on the content calendar. Nothing is posted by itself.")} close={() => setOpen("")} />}
    </article>
  );
}

/** The video, with points for each part and notes at the moments they are about. */
function Review({ v, me, admin, busy, run }) {
  const film = useRef(null);
  // The signed address changes with every load of the list. Keeping the first one lets the video play on.
  const [src] = useState(() => api.at(v.watch));
  const [now, setNow] = useState(0);
  const [n, setN] = useState({ about: "voice", body: "" });
  const open = v.state === "ready";
  const notes = v.notes.filter((x) => !open || x.round === v.tries);
  const total = scoreOf(v.score);
  const jump = (s) => { const f = film.current; if (f) { f.currentTime = s; f.pause(); } };
  return (
    <div className="mt-4 grid gap-6 lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)]">
      <div>
        <video ref={film} controls playsInline preload="metadata" src={src} onTimeUpdate={(e) => setNow(Math.floor(e.currentTarget.currentTime))} className="max-h-[70vh] w-full rounded-xl bg-black" />
        <a className="btn mt-3" href={src} download={`video-${v.id}.mp4`}>Download, {sizeOf(v.size_bytes)}</a>
      </div>
      <div className="min-w-0 space-y-6">
        {open && (
          <section>
            <h5 className="font-semibold">How good is it?</h5>
            <div className="mt-2 space-y-2">
              {Object.entries(SCORES).map(([k, w]) => (
                <div key={k} role="group" aria-label={w} className="flex flex-wrap items-center gap-x-4 gap-y-1.5">
                  <span className="w-32 text-sm">{w}</span>
                  <span className="flex gap-1.5">{[1, 2, 3, 4, 5].map((p) => <button key={p} type="button" disabled={!!busy} aria-pressed={v.score?.[k] === p} aria-label={`${w}: ${p} of 5`} onClick={() => run(v.id, () => api.post(`/videos/${v.id}/score`, { part: k, points: p }))} className={`h-10 w-10 rounded-lg border-[1.5px] font-semibold tabular-nums ${v.score?.[k] === p ? "border-press bg-press text-onpress" : "border-slate-400 dark:border-slate-600"}`}>{p}</button>)}</span>
                </div>
              ))}
            </div>
            <p className="soft mt-2 text-sm">{total === null ? "1 is poor, 5 is very good." : `${total} out of 10.`}</p>
          </section>
        )}
        {open && (
          <form onSubmit={async (e) => { e.preventDefault(); if (await run(v.id, () => api.post(`/videos/${v.id}/notes`, { ...n, at_seconds: now }))) setN({ ...n, body: "" }); }}>
            <h5 className="font-semibold">Add a note at {clock(now)}</h5>
            <p className="soft text-sm">Stop the video where something is wrong, then write what you see or hear.</p>
            <div className="mt-2 grid gap-3 sm:grid-cols-[11rem_minmax(0,1fr)]">
              <label className="text-sm font-semibold">About<select className="field" value={n.about} onChange={(e) => setN({ ...n, about: e.target.value })}>{Object.entries(ABOUT).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></label>
              <label className="text-sm font-semibold">Note<input required maxLength={500} className="field" value={n.body} onFocus={() => film.current?.pause()} onChange={(e) => setN({ ...n, body: e.target.value })} placeholder="Maya speaks too fast here" /></label>
            </div>
            <button disabled={!!busy} className="btn mt-3">Add the note</button>
          </form>
        )}
        {notes.length > 0 && (
          <section>
            <h5 className="font-semibold">Notes</h5>
            <ul className="mt-2 space-y-2">
              {notes.map((x) => (
                <li key={x.id} className="flex items-start gap-3">
                  <button type="button" className="btn-quiet shrink-0 tabular-nums" aria-label={`Go to ${clock(x.at_seconds)}`} onClick={() => jump(x.at_seconds)}>{clock(x.at_seconds)}</button>
                  <p className="min-w-0 flex-1 break-words pt-2"><span className="font-semibold">{ABOUT[x.about]}: </span>{x.body} <span className="soft text-sm">{x.writer}{!open && `, version ${x.round}`}</span></p>
                  {open && (admin || x.user_id === me) && <button type="button" disabled={!!busy} className="btn-quiet" aria-label={`Remove the note at ${clock(x.at_seconds)}`} onClick={() => run(v.id, () => api.del(`/videos/${v.id}/notes/${x.id}`))}>Remove</button>}
                </li>
              ))}
            </ul>
          </section>
        )}
      </div>
    </div>
  );
}

function Plan({ busy, send, close }) {
  const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60_000).toISOString().slice(0, 10);
  const [p, setP] = useState({ scheduled_date: today, platforms: ["tiktok", "instagram"], caption: "" });
  return (
    <form className="mt-4 grid gap-4 sm:grid-cols-2" onSubmit={async (e) => { e.preventDefault(); if (await send(p)) close(); }}>
      <label className="font-semibold">Day<input type="date" required min={today} value={p.scheduled_date} onChange={(e) => setP({ ...p, scheduled_date: e.target.value })} className="field" /></label>
      <fieldset><legend className="font-semibold">Where</legend><div className="mt-3 flex flex-wrap gap-x-5 gap-y-2">{Object.entries(PLATFORMS).map(([k, w]) => <label key={k} className="flex items-center gap-2"><input type="checkbox" checked={p.platforms.includes(k)} onChange={(e) => setP({ ...p, platforms: e.target.checked ? [...p.platforms, k] : p.platforms.filter((x) => x !== k) })} />{w}</label>)}</div></fieldset>
      <label className="font-semibold sm:col-span-2">Caption<textarea rows={3} maxLength={2200} value={p.caption} onChange={(e) => setP({ ...p, caption: e.target.value })} className="field" /></label>
      <div className="sm:col-span-2"><button disabled={!!busy || !p.platforms.length} className="btn-main">Put it on the calendar</button></div>
    </form>
  );
}

function Maker({ maker, busy, run }) {
  const [fresh, setFresh] = useState(null);
  const make = () => (!maker.set || window.confirm("Make a new key? The old one stops working.")) && run("key", async () => setFresh(await api.post("/admin/video-maker")));
  return (
    <Panel title="The studio computer">
      <div className="space-y-4 p-4 sm:p-5">
        <p className="max-w-prose text-pretty">The computer that makes the videos calls this site with its own key. That key opens the video list and nothing else.</p>
        {fresh ? (
          <div className="space-y-4 rounded-xl border-[1.5px] border-amber-600 p-4 dark:border-amber-400">
            <p className="font-semibold">Copy the key now. It is shown only this once.</p>
            <Copy label="Address" text={fresh.address} />
            <Copy label="Key" text={fresh.key} />
            <p className="soft text-sm">Paste both on the studio computer. Never paste the key into a chat.</p>
            <button type="button" className="btn-main" onClick={() => setFresh(null)}>I have copied it</button>
          </div>
        ) : (
          <div className="flex flex-wrap gap-2.5">
            <button type="button" disabled={!!busy} className="btn" onClick={make}>{maker.set ? "Make a new key" : "Make the key"}</button>
            {maker.set && <button type="button" disabled={!!busy} className="btn" onClick={() => window.confirm("Take the key back? The studio computer can't send videos from then on.") && run("key", () => api.del("/admin/video-maker"))}>Take it back</button>}
          </div>
        )}
      </div>
    </Panel>
  );
}
