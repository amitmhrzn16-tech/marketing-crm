import { useEffect, useState } from "react";
import { api } from "./api";

// Module-level cache so pills/dropdowns across pages fetch the outcome
// dataset once per session. Settings invalidates after editing.
let cache = null;
let inflight = null;

export function invalidateOutcomes() {
  cache = null;
  inflight = null;
}

export function useOutcomes() {
  const [outcomes, setOutcomes] = useState(cache ?? []);

  useEffect(() => {
    if (cache) {
      setOutcomes(cache);
      return;
    }
    let alive = true;
    inflight ??= api.get("/visit-outcomes").then((d) => (cache = d.rows ?? []));
    inflight.then((rows) => alive && setOutcomes(rows)).catch(() => {});
    return () => { alive = false; };
  }, []);

  return {
    outcomes,                                            // full dataset (incl. inactive, for labels)
    active: outcomes.filter((o) => o.is_active),         // for checkout dropdowns
    byValue: Object.fromEntries(outcomes.map((o) => [o.value, o])),
  };
}

export const OUTCOME_PILL_CLASSES = {
  emerald: "bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300",
  sky:     "bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300",
  violet:  "bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300",
  amber:   "bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300",
  rose:    "bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300",
  slate:   "bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400",
};
