import { useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { State, noteCls } from "./ui.jsx";
import { CaptionHelp } from "./VideoExtras.jsx";
import { Choice } from "./VideoStyle.jsx";
import { PLATFORMS, postStateOf } from "../lib/videos.js";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { weekday: "short", day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });
const local = (ms) => new Date(ms - new Date(ms).getTimezoneOffset() * 60_000).toISOString().slice(0, 16);

/** An approved video goes on Facebook and Instagram from here: now, or at a time. */
export default function VideoPost({ v, places, busy, run }) {
  const open = Object.keys(places ?? {});
  const [p, setP] = useState({ places: open, caption: v.captions[0]?.text ?? "", later: false, at: local(Date.now() + 3_600_000) });
  if (!open.length) return <p className="mt-4 max-w-prose text-pretty">Your Facebook Page and Instagram account are not connected yet. Connect them once under <Link className="font-semibold underline" to="/admin/connections">Connections</Link>, then post from here.</p>;
  const cover = v.covers.find((c) => c.id === v.cover);
  const online = v.posts.filter((x) => x.state === "posted" && x.version === v.tries && p.places.includes(x.place));
  const names = p.places.map((k) => `${PLATFORMS[k]} (${places[k]})`).join(" and ");
  const send = async (e) => {
    e.preventDefault();
    const at = p.later ? new Date(p.at) : null;
    if (!window.confirm(`${online.length ? "This video is online there already. Post it a second time?\n\n" : ""}${at ? `Post "${v.title}" on ${names}, ${when(at)}?` : `Post "${v.title}" on ${names} now?`} Everybody can see it there.`)) return;
    await run(v.id, () => api.post(`/videos/${v.id}/posts`, { places: p.places, caption: p.caption, at: at ? at.toISOString() : null, again: online.length > 0 }), at ? `It goes out ${when(at)}. You can stop it until then.` : "It goes out within a few minutes. You see here when it is online.");
  };
  return (
    <form className="mt-5 grid max-w-3xl gap-5" onSubmit={send}>
      <fieldset>
        <legend className="font-semibold">Where</legend>
        <div className="mt-2 flex flex-wrap gap-x-6 gap-y-2">{open.map((k) => <label key={k} className="flex items-center gap-2"><input type="checkbox" checked={p.places.includes(k)} onChange={(e) => setP({ ...p, places: e.target.checked ? [...p.places, k] : p.places.filter((x) => x !== k) })} />{PLATFORMS[k]}, {places[k]}</label>)}</div>
        {!places.instagram && <p className="soft mt-2 text-sm">No Instagram account is linked to this Page. Link it in Meta, then save the connection again.</p>}
        {p.places.includes("facebook") && v.seconds >= 90 && <p className="soft mt-2 text-sm">Facebook takes Reels up to 90 seconds. A longer one goes up as an ordinary video.</p>}
      </fieldset>
      <div>
        {v.captions.length > 0 && <div className="mb-3"><Choice label="Use one that is written" all={Object.fromEntries(v.captions.slice(0, 3).map((c, i) => [i, c.title]))} value={String(v.captions.findIndex((c) => c.text === p.caption))} set={(i) => setP({ ...p, caption: v.captions[i].text })} /></div>}
        <label className="font-semibold">Caption<textarea rows={Math.min(14, Math.max(4, p.caption.split("\n").length + 1))} maxLength={2200} value={p.caption} onChange={(e) => setP({ ...p, caption: e.target.value })} className="field" /></label>
        <CaptionHelp text={p.caption} />
      </div>
      <p className="text-sm">{cover ? `Thumbnail: the one you chose${cover.words ? `, with the words "${cover.words}"` : ""}.` : "Thumbnail: none is chosen, so a picture from the video is used. Choose one under Thumbnails and captions."}</p>
      <fieldset>
        <legend className="font-semibold">When</legend>
        <div className="mt-2 flex flex-wrap items-center gap-x-6 gap-y-2">
          {[[false, "Now"], [true, "At a time"]].map(([k, w]) => <label key={w} className="flex items-center gap-2"><input type="radio" name={`when-${v.id}`} checked={p.later === k} onChange={() => setP({ ...p, later: k })} />{w}</label>)}
          {p.later && <label><span className="sr-only">Day and time</span><input type="datetime-local" required min={local(Date.now())} value={p.at} onChange={(e) => setP({ ...p, at: e.target.value })} className="field !mt-0 w-auto" /></label>}
        </div>
      </fieldset>
      <div><button disabled={!!busy || !p.places.length} className="btn-main">{p.later ? "Post it at this time" : "Post it now"}</button></div>
    </form>
  );
}

/** Where this video was posted, or will be. */
export function Posts({ v, admin, busy, run }) {
  if (!v.posts.length) return null;
  return (
    <ul className="mt-3 space-y-2" aria-label={`Posts of ${v.title}`}>
      {v.posts.map((p) => {
        const [tone, word] = postStateOf(p);
        return (
          <li key={p.id} className="text-sm">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
              <span className="font-semibold">{PLATFORMS[p.place]}</span><span className="soft break-words">{p.account}</span><State tone={tone}>{word}</State>
              <span className="soft">{when(p.posted_at ?? p.due_at)}</span>
              {p.link && <a className="btn-quiet" href={p.link} target="_blank" rel="noreferrer">Open it</a>}
              {admin && p.state === "waiting" && <button type="button" disabled={!!busy} className="btn-quiet" onClick={() => run(v.id, () => api.del(`/videos/${v.id}/posts/${p.id}`), "It is stopped and does not go out.")}>Stop it</button>}
            </div>
            {p.word && <p className={`mt-0.5 break-words ${p.state === "failed" ? noteCls("bad") : "soft"}`}>{p.word}</p>}
          </li>
        );
      })}
    </ul>
  );
}
