import { Link } from "react-router-dom";
import { GROUPS, changeWords, lineOf } from "../../lib/activity.js";
import { State } from "../ui.jsx";

/** The 30 days before against the last 30, drawn to the same scale. The numbers say it too. */
export function Compare({ v, className = "" }) {
  const top = Math.max(v.before, v.month, 1);
  const bar = (n, words, tone) => (
    <span className="grid grid-cols-[minmax(0,1fr)_3.25rem] items-center gap-2">
      <span className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><span className={`block h-full rounded-full ${tone}`} style={{ width: `${n === 0 ? 0 : Math.max(3, (n / top) * 100)}%` }} /></span>
      <span className="text-right text-sm tabular-nums"><span className="sr-only">{words} </span>{n.toLocaleString("en-IN")}</span>
    </span>
  );
  return (
    <span className={`block space-y-1 ${className}`}>
      {bar(v.before, "30 days before:", "bg-slate-400 dark:bg-slate-500")}
      {bar(v.month, "Last 30 days:", v.group === "falling" || v.group === "stopped" || v.group === "low" ? "bg-amber-600 dark:bg-amber-400" : "bg-brand-600 dark:bg-brand-300")}
    </span>
  );
}

export function TrendRow({ v, base, money }) {
  const [words, tone] = GROUPS[v.group];
  const change = changeWords(v.change);
  return (
    <div className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-5 gap-y-2.5 border-t border-slate-200 px-4 py-3.5 first:border-t-0 dark:border-slate-800 sm:px-5 lg:grid-cols-[minmax(0,1fr)_15rem_9.5rem]">
      <div className="min-w-0">
        {v.client_id ? <Link to={`${base}/clients/${v.client_id}`} className="block break-words font-semibold hover:underline">{v.name}</Link> : <span className="block break-words font-semibold">{v.name}</span>}
        <span className="soft block text-sm">{lineOf(v)}{money && v.charges_ever > 0 ? `, ${money(v.charges_ever)} in charges` : ""}</span>
        {v.phone && <a href={`tel:${v.phone}`} className="inline-flex min-h-[44px] items-center text-sm font-medium text-brand-600 hover:underline dark:text-brand-300">{v.phone}</a>}
      </div>
      <div className="self-start text-right lg:order-last lg:self-center">
        <State tone={tone}>{words}</State>
        {change && v.group !== "stopped" && <span className="soft block text-sm">{change}</span>}
        {v.slow_week && <span className="block text-sm text-amber-800 dark:text-amber-300">{v.week} this week, usually {v.usual_week}</span>}
      </div>
      {(v.month > 0 || v.before > 0) ? <Compare v={v} className="col-span-2 lg:col-span-1" /> : <span className="soft hidden text-sm lg:block">None in 60 days</span>}
    </div>
  );
}
