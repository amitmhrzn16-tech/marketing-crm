const MAP = {
  Low:    "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300",
  Medium: "bg-sky-100 text-sky-700 dark:bg-sky-700/30 dark:text-sky-300",
  High:   "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",
  Urgent: "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-200",
};

export const PRIORITIES = ["Low", "Medium", "High", "Urgent"];

export default function PriorityPill({ value }) {
  return (
    <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${MAP[value] ?? MAP.Medium}`}>
      {value}
    </span>
  );
}
