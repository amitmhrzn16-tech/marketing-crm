import { CHECKED, checkedAs } from "../lib/videos.js";
import { State } from "./ui.jsx";

const List = ({ title, items }) => items?.length > 0 && (
  <div className="min-w-0">
    <h6 className="text-sm font-semibold">{title}</h6>
    <ul className="mt-1 list-disc space-y-1 pl-5 text-sm">{items.map((t, i) => <li key={i} className="break-words">{t}</li>)}</ul>
  </div>
);

/** What the studio's checking agent said about the finished video: points, what it put right, and what it could not. */
export default function VideoCheck({ r }) {
  const [tone, words] = checkedAs(r);
  return (
    <section aria-label="Score of the studio's check" className="mt-4 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
        <p className="text-2xl font-semibold tabular-nums">{r.score}<span className="soft text-base font-normal"> out of 10</span></p>
        <State tone={tone}>{words}</State>
      </div>
      <dl className="mt-3 flex flex-wrap gap-x-6 gap-y-1.5 text-sm">
        {Object.entries(CHECKED).filter(([k]) => r.parts?.[k] !== undefined).map(([k, w]) => <div key={k} className="flex gap-1.5"><dt className="soft">{w}</dt><dd className="font-semibold tabular-nums">{r.parts[k]}</dd></div>)}
      </dl>
      <details className="mt-3">
        <summary className="cursor-pointer text-sm font-semibold">What the check found</summary>
        <div className="mt-3 grid gap-4 md:grid-cols-3">
          <List title="Good" items={r.good} />
          <List title="Put right" items={r.fixed} />
          <List title="Still not perfect" items={r.left} />
        </div>
        <p className="soft mt-3 max-w-prose text-sm">The studio checked this by itself{r.rounds > 1 ? `, and drew parts of it again (${r.rounds - 1}x)` : ""}. It can't judge the feeling in a voice, so please listen before you approve it.</p>
      </details>
    </section>
  );
}
