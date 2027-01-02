import { useEffect, useId, useRef, useState } from "react";
import { CAPTIONS, COLOURS, MIXES, MUSIC, PLACES, SIZES, STYLES, TURNS } from "../lib/videos.js";

/** A row of buttons where one is chosen. */
export function Choice({ label, all, value, set, show }) {
  const id = useId();
  return (
    <div role="group" aria-labelledby={id}>
      <span id={id} className="font-semibold">{label}</span>
      <div className="mt-1.5 flex flex-wrap gap-2">
        {Object.entries(all).map(([k, w]) => <button key={k} type="button" aria-pressed={value === k} onClick={() => set(k)} className={`btn min-w-0 !whitespace-normal text-left ${value === k ? "!border-brand-600 ring-1 ring-brand-600 dark:!border-brand-300 dark:ring-brand-300" : ""}`}>{show ? show(w) : w}</button>)}
      </div>
    </div>
  );
}

/** Every setting of a redesign, with a small picture of how it will look. */
export default function VideoStyle({ v, set }) {
  const on = (k) => (x) => set({ ...v, [k]: x });
  const words = v.caption !== "none";
  return (
    <div className="grid gap-6 md:grid-cols-[minmax(0,1fr)_12.5rem]">
      <div className="min-w-0 space-y-5">
        <div role="group" aria-label="Colours and letters">
          <span className="font-semibold">Colours and letters</span>
          <div className="mt-1.5 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
            {Object.entries(STYLES).map(([k, [name, ground, ink, accent]]) => (
              <button key={k} type="button" aria-pressed={v.style === k} onClick={() => on("style")(k)} className={`flex flex-col items-stretch justify-start overflow-hidden rounded-xl border-[1.5px] text-left ${v.style === k ? "border-brand-600 ring-2 ring-brand-600 dark:border-brand-300 dark:ring-brand-300" : "border-slate-300 dark:border-slate-700"}`}>
                <span aria-hidden="true" className="flex h-12 items-center gap-1.5 px-3 text-lg font-extrabold" style={ground ? { background: ground, color: ink } : { background: "linear-gradient(100deg,#3d1180 0 25%,#0f3d2e 25% 50%,#f7f3e8 50% 75%,#e85d5d 75%)" }}>{ground && <>नयाँ <span className="h-2 w-7 rounded-full" style={{ background: accent }} /></>}</span>
                <span className="block px-3 py-2 text-sm leading-tight">{name}</span>
              </button>
            ))}
          </div>
        </div>
        <Choice label="What is on the screen" all={MIXES} value={v.mix} set={on("mix")} />
        <Choice label="Change from scene to scene" all={TURNS} value={v.turn} set={on("turn")} />
        <Choice label="Words on the screen" all={CAPTIONS} value={v.caption} set={on("caption")} />
        {words && <div className="flex flex-wrap gap-x-8 gap-y-5">
          <Choice label="Size" all={SIZES} value={v.size} set={on("size")} />
          <Choice label="Place" all={PLACES} value={v.place} set={on("place")} />
          {(v.caption === "word" || v.caption === "box") && <Choice label="Colour of the spoken word" all={COLOURS} value={v.colour} set={on("colour")} show={([w, c]) => <><span aria-hidden="true" className="h-4 w-4 rounded border border-slate-500" style={{ background: c }} />{w}</>} />}
        </div>}
        <Choice label="Music, kept low under the voice" all={MUSIC} value={v.music} set={on("music")} />
      </div>
      <div className="md:sticky md:top-4 md:self-start"><Sample v={v} /></div>
    </div>
  );
}

const SAID = ["मासिक", "तलब", "१८,०००"];
/** A phone with the chosen style. It moves through the views and the words, unless the person asked for less motion. */
function Sample({ v }) {
  const [n, setN] = useState(0);
  const still = useRef(typeof matchMedia === "function" && matchMedia("(prefers-reduced-motion: reduce)").matches);
  useEffect(() => { if (still.current) return; const t = setInterval(() => setN((x) => x + 1), 650); return () => clearInterval(t); }, []);
  const [, ground = "#3d1180", ink = "#fff", accent = "#ffd400"] = STYLES[v.style] ?? [];
  const view = v.mix === "both" ? "both" : ["both", "full", "me"][Math.floor(n / 4) % 3];
  const high = { both: "43%", full: "100%", me: "0%" }[view];
  const at = n % 3, colour = COLOURS[v.colour]?.[1] ?? "#ffd400";
  const top = { top: "7%", mid: view === "both" ? "46%" : "44%", low: "76%" }[v.place];
  return (
    <figure>
      <div aria-hidden="true" className="relative mx-auto aspect-[9/16] w-[12.5rem] overflow-hidden rounded-3xl bg-slate-700">
        <svg viewBox="0 0 200 356" className="absolute inset-0 h-full w-full"><rect width="200" height="356" fill="#7d8fa8" /><circle cx="100" cy="222" r="38" fill="#e2b48f" /><path d="M62 214c0-52 76-52 76 0-10-20-62-22-76 0Z" fill="#2a2320" /><path d="M24 356c0-70 40-88 76-88s76 18 76 88Z" fill="#26364d" /></svg>
        <div className="absolute inset-x-0 top-0 flex items-center justify-center overflow-hidden" style={{ height: high, background: ground, color: ink, transition: v.turn === "cut" ? "none" : "height .45s ease", borderBottom: view === "both" ? `3px solid ${accent}` : 0 }}>
          <div className="text-center leading-none"><div className="text-3xl font-black" style={{ color: accent === ground ? ink : accent }}>१८,०००</div><div className="mt-2 text-sm font-bold">मासिक तलब</div></div>
        </div>
        {v.caption !== "none" && (
          <div className="absolute inset-x-2 flex flex-wrap justify-center gap-x-1.5 text-center font-black text-white" style={{ top, fontSize: { small: 15, normal: 19, large: 23 }[v.size] }}>
            <span className={v.caption === "bar" ? "flex gap-x-1.5 rounded-md bg-black/75 px-2 py-0.5" : "contents"}>
              {SAID.map((w, i) => <span key={w} style={{ textShadow: v.caption === "bar" ? "none" : "0 0 3px #000,0 0 3px #000,0 2px 3px #000", ...(i === at && v.caption === "word" ? { color: colour } : {}), ...(i === at && v.caption === "box" ? { background: colour, color: "#111", borderRadius: 6, padding: "0 5px", textShadow: "none" } : {}) }}>{w}</span>)}
            </span>
          </div>
        )}
      </div>
      <figcaption className="soft mt-2 text-center text-sm">A small example, not your video</figcaption>
    </figure>
  );
}
