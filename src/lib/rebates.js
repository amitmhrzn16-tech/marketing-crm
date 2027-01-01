/** The words and checks for vendors' rebates. Accounting works the rebate out; this only says it. */

export const monthName = (month) => new Date(`${month}-15T00:00:00`).toLocaleDateString("en-GB", { month: "long", year: "numeric" });

const plain = (n) => String(Math.round(n * 100) / 100);
const count = (n) => Number(n).toLocaleString("en-IN");

/** "Rs 10 a parcel", "5% of charges" or "No rebate" */
export const rateWords = (r) => (r.rate === 0 ? "No rebate" : r.unit === "percent" ? `${plain(r.rate)}% of charges` : `Rs ${plain(r.rate)} a parcel`);

export const draftOf = (steps) => steps.map((s) => ({ from: String(s.from), rate: plain(s.rate) }));

/** What the form would save, or why it can't. Empty lines are left out. */
export function stepsOf(draft, unit) {
  const lines = draft.filter((d) => d.from.trim() !== "" || d.rate.trim() !== "");
  const steps = lines.map((d) => ({ from: Number(d.from), rate: Number(d.rate) })).sort((a, b) => a.from - b.from);
  const bad = (d) => d.from.trim() === "" || d.rate.trim() === "" || !Number.isInteger(Number(d.from)) || Number(d.from) < 1 || !(Number(d.rate) >= 0);
  const wrong = lines.some(bad) ? "Each line needs a number of parcels and an amount."
    : new Set(steps.map((s) => s.from)).size < steps.length ? "Two lines start at the same number of parcels."
    : unit === "percent" && steps.some((s) => s.rate > 100) ? "A percentage can be 100 at most."
    : unit === "parcel" && steps.some((s) => s.rate > 1000) ? "That is more than a parcel costs to deliver." : null;
  return { steps, wrong };
}

/** One vendor's own amount as typed, or null while it can't be saved. */
export function ownOf(rate, unit) {
  const n = Number(rate);
  return rate.trim() !== "" && n >= 0 && n <= (unit === "percent" ? 100 : 1000) ? { unit, rate: n } : null;
}

export const STATES = { open: ["none", "Open"], approved: ["run", "Approved"], given: ["ok", "Given"] };

/** "1,100 parcels x Rs 10 = Rs 11,000", the sum a person can follow. */
export function sumWords(r, rupees) {
  if (r.rebate === 0 && r.rate === 0) return r.next ? "Below the first amount of the list" : "No rebate is set for it";
  const sum = r.unit === "percent" ? `${rupees(r.charges)} at ${plain(r.rate)}%` : `${count(r.parcels)} parcels at Rs ${plain(r.rate)}`;
  return `${sum} is ${rupees(r.rebate)}${r.capped ? ", held at the delivery charges" : ""}`;
}

/** "40 more parcels for Rs 10 a parcel" */
export const nextWords = (r) => (r.next ? `${count(r.next.more)} more ${r.next.more === 1 ? "parcel" : "parcels"} for ${rateWords({ unit: r.unit, rate: r.next.rate })}` : "");

/** What to say above the month: [colour, words]. */
export function aboutOf(b) {
  const at = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });
  if (b.problem) return ["warn", b.problem + (b.old_since ? ` Shown as it was ${at(b.old_since)}. The amounts can be changed once accounting answers.` : "")];
  if (!b.on) return ["none", "Rebates are switched off in accounting. The amounts can be set already. The month's figures come once they are switched on there."];
  if (b.reading.problem) return ["warn", b.reading.problem];
  if (!b.reading.read_at) return ["none", "Accounting is reading this month from the DMS. It shows within a few minutes."];
  return ["ok", `Worked out in accounting, from the DMS as read ${at(b.reading.read_at)}.${b.over ? "" : " The month is still running, so this grows."}`];
}
