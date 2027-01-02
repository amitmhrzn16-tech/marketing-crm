/** The words for vendors that the DMS has and marketing hasn't, kept out of the page so they can be tested. */
import { parcels } from "./activity.js";

export const WITHIN = { 30: "30 days", 90: "3 months", 180: "6 months", 365: "a year", 3650: "any time" };

const shops = (n) => `${n.toLocaleString("en-IN")} ${n === 1 ? "vendor" : "vendors"}`;
const day = (iso) => new Date(`${iso}T00:00:00`).toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" });

/** Under a name: its number, its parcels and its last one. */
export const lineOf = (v) => [v.phone ?? "No number in accounting", `${parcels(v.month)} in 30 days`, v.last_parcel_on && `last on ${day(v.last_parcel_on)}`].filter(Boolean).join(" · ");

/** [colour, words] for the top of the page. */
export function stateOf(r) {
  if (!r.figures_on) return ["warn", "Parcels and COD from accounting is switched off under Connections, so nobody is read."];
  if (!r.read_at) return ["warn", r.problem ?? "The DMS's list hasn't been read yet. It comes within the hour."];
  if (r.problem) return ["warn", r.problem];
  if (r.on) return ["ok", "New vendors in the DMS are listed here by themselves, within half an hour."];
  return ["none", r.listed_at ? "Paused. Nobody is added." : "Off. Nobody is added until you press the button."];
}

/** What the one button says, or null when there is nothing to press. */
export function buttonOf(r) {
  if (!r.read_at || (r.on && r.add.length === 0)) return null;
  if (r.add.length === 0) return r.listed_at ? "Go on" : "Add new ones by themselves";
  return r.on ? `Add them (${r.add.length})` : `Add these ${shops(r.add.length)}, and new ones by themselves`;
}

export const whyOf = (a) => (a.why === "odd" ? "The name doesn't look like a shop." : a.close.length === 1 ? `Looks like ${a.close[0].name}, which is here already.` : "Looks like more than one that is here already.");
