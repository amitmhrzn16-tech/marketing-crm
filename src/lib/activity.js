/** The words for vendors that stopped or send less, kept out of the pages so they can be tested. */

/** group => [words for one vendor, colour, words for the list] */
export const GROUPS = {
  stopped: ["Stopped", "bad", "Stopped sending"],
  falling: ["Sending less", "warn", "Sending less than before"],
  low: ["Few parcels", "warn", "Few parcels"],
  slow: ["Slow week", "warn", "Slower this week"],
  steady: ["Steady", "none", "Steady"],
  growing: ["Sending more", "ok", "Sending more"],
  new: ["New", "ok", "New in the last 30 days"],
  never: ["Never sent", "none", "Never sent one"],
};

export const SINCE = { 3: "under 3 months", 6: "3 to 6 months", 12: "6 to 12 months", more: "over a year" };

const many = (n, one, more) => `${Number(n).toLocaleString("en-IN")} ${n === 1 ? one : more}`;
export const parcels = (n) => many(n, "parcel", "parcels");

/** "12 days", "5 months", "2 years" */
export function ago(days) {
  if (days < 60) return many(days, "day", "days");
  if (days < 730) return many(Math.floor(days / 30.44), "month", "months");
  return many(Math.floor(days / 365.25), "year", "years");
}

const day = (iso, year) => new Date(`${iso}T00:00:00`).toLocaleDateString("en-GB", { day: "numeric", month: "short", ...(year ? { year: "numeric" } : {}) });

/** Under a vendor's name: when it last sent, and how much in all. */
export function lineOf(v) {
  if (v.last_parcel_on === null) return "No parcel yet";
  const last = `Last parcel ${day(v.last_parcel_on, true)}`;
  return v.group === "stopped" ? `${last}, ${ago(v.days)} ago. ${parcels(v.ever)} in all` : `${last}. ${parcels(v.ever)} in all`;
}

/** "62% fewer", "15% more", "the same", or "" when there was too little before to say. */
export function changeWords(change) {
  if (change === null || change === undefined) return "";
  return change === 0 ? "the same" : `${Math.abs(change)}% ${change < 0 ? "fewer" : "more"}`;
}

/** All vendors together: a fall here is a holiday or a slow month, not one vendor leaving. */
export function togetherWords(all) {
  const c = changeWords(all.change);
  return `All vendors together: ${parcels(all.month)} in the last 30 days${c ? `, ${c} ${c === "the same" ? "as" : "than"} the 30 before` : ""}.`;
}

/** How a vendor lands in each group, in one sentence each, with the limits as they are set. */
export const ruleWords = (l) => [
  ["Stopped", `no parcel for ${l.stopped_after} days or more.`],
  ["Sending less", `at least ${l.falling_by}% fewer in the last 30 days than in the 30 before, counted for vendors that had 10 or more.`],
  ["Few parcels", `fewer than ${l.low_under} in the last 30 days.`],
  ["Slower this week", "half of its usual week or less, counted for vendors that usually send 7 or more."],
];

/** What to say about the reading: [colour, words]. */
export function readingOf(state, admin) {
  if (!state.on) return ["none", admin ? "Parcels aren't read from accounting yet. Switch it on under Connections." : "Not switched on yet. An admin does that under Connections."];
  const at = state.read_at && new Date(state.read_at).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });
  if (state.problem) return ["warn", state.problem + (at ? ` These are the parcels as of ${at}.` : "")];
  return at ? ["ok", `From the DMS, read ${at}.`] : ["none", "The first reading is on its way."];
}
