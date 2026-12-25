import { SCENES } from "../lib/scenes.js";

/** The few pieces the new pages share. Colour never stands alone: each state has its words. */

const TONES = {
  ok: ["", "bg-emerald-600 dark:bg-emerald-400"],
  none: ["text-slate-600 dark:text-slate-400", "ring-[1.5px] ring-inset ring-slate-500"],
  run: ["text-brand-600 dark:text-brand-300", "bg-current motion-safe:animate-pulse"],
  warn: ["rounded-full bg-amber-100 px-2.5 py-0.5 font-medium text-amber-900 dark:bg-amber-950 dark:text-amber-200", "bg-current"],
  bad: ["rounded-full bg-rose-100 px-2.5 py-0.5 font-medium text-rose-800 dark:bg-rose-950 dark:text-rose-200", "bg-current"],
};

export function State({ tone, children }) {
  const [text, dot] = TONES[tone] ?? TONES.none;
  return (
    <span className={`inline-flex items-center gap-1.5 whitespace-nowrap text-sm ${text}`}>
      <span aria-hidden="true" className={`h-2 w-2 shrink-0 rounded-full ${dot}`} />
      {children}
    </span>
  );
}

const NOTE = { ok: "text-emerald-700 dark:text-emerald-300", warn: "text-amber-800 dark:text-amber-300", bad: "text-rose-700 dark:text-rose-300" };
export const noteCls = (tone) => NOTE[tone] ?? "soft";

export function Page({ title, about, action, children }) {
  return (
    <div className="mx-auto w-full max-w-6xl px-4 pb-10 pt-6 sm:px-8">
      {(title || about || action) && <header className="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          {title && <h2 className="display text-balance text-[1.7rem]">{title}</h2>}
          {about && <p className="soft mt-1 text-pretty text-base">{about}</p>}
        </div>
        {action}
      </header>}
      {children}
    </div>
  );
}

export function Panel({ title, aside, children, className = "" }) {
  return (
    <section className={`panel mb-5 ${className}`}>
      {title && (
        <header className="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-800 sm:px-5">
          <h3 className="font-semibold">{title}</h3>
          {aside && <span className="soft text-sm">{aside}</span>}
        </header>
      )}
      {children}
    </section>
  );
}

/** Nothing here, said by the small box that lost its way. */
export const Empty = ({ children }) => (
  <div className="flex items-center gap-4 px-5 py-6">
    <img src={SCENES.lost.picture} alt="" width="100" height="80" className="lost h-16 w-20 shrink-0 rounded-xl object-cover" />
    <p className="soft max-w-prose text-pretty">{children}</p>
  </div>
);

export const Loading = () => (
  <div role="status" className="space-y-3 p-5">
    <span className="sr-only">Loading</span>
    {[0, 1, 2].map((i) => <div key={i} className="h-10 rounded-lg bg-slate-100 motion-safe:animate-pulse dark:bg-slate-800" />)}
  </div>
);

export const Trouble = ({ children }) => (children ? <p role="alert" className="mb-4 rounded-lg bg-rose-100 px-4 py-3 text-rose-800 dark:bg-rose-950 dark:text-rose-200">{children}</p> : null);

/** What went wrong, in the server's own words when it has them. */
export const wordsOf = (e) => (e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : e.body?.message || "That didn't work. Check the connection and try again.");
