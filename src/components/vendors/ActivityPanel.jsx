import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../../lib/api";
import { useAuth } from "../../context/AuthContext.jsx";
import { changeWords, ago, togetherWords } from "../../lib/activity.js";
import { Panel } from "../ui.jsx";

/** On Today and the dashboard: who stopped sending and who sends less. Nothing shows until there are figures. */
export default function ActivityPanel() {
  const { user } = useAuth();
  const [r, setR] = useState(null);
  useEffect(() => { let here = true; api.get("/vendor-activity/summary").then((x) => here && setR(x)).catch(() => {}); return () => { here = false; }; }, []);
  if (!r || r.counts[""] === 0) return null;
  const to = `/${user.role}/vendor-activity`;
  const part = (key, title, rows, say) => (
    <div className="min-w-0 border-t border-slate-200 first:border-t-0 dark:border-slate-800 sm:border-t-0 sm:[&+div]:border-l">
      <Link to={`${to}?show=${key}`} className="block px-4 pb-1.5 pt-4 hover:underline sm:px-5"><b className="text-2xl font-semibold tracking-tight">{r.counts[key]}</b> <span className="soft">{title}</span></Link>
      <ul className="px-4 pb-4 sm:px-5">
        {rows.map((v) => <li key={v.name} className="flex justify-between gap-4 py-1"><span className="min-w-0 truncate">{v.name}</span><span className="soft shrink-0 text-sm">{say(v)}</span></li>)}
      </ul>
    </div>
  );
  return (
    <Panel title="Inactive and falling vendors" aside={<Link className="btn-quiet" to={to}>See all</Link>}>
      <div className="grid sm:grid-cols-2">
        {part("stopped", "stopped sending", r.stopped, (v) => `${ago(v.days)} ago`)}
        {part("falling", "send less than before", r.falling, (v) => `${v.before} to ${v.month}, ${changeWords(v.change)}`)}
      </div>
      <p className="soft border-t border-slate-200 px-4 py-3 text-sm dark:border-slate-800 sm:px-5">{togetherWords(r.all)}{r.counts.slow > 0 && <> <Link className="font-medium text-brand-600 hover:underline dark:text-brand-300" to={`${to}?show=slow`}>{r.counts.slow} are slower this week.</Link></>}</p>
    </Panel>
  );
}
