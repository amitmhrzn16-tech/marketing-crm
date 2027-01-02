/** The words and checks for vendors' rebates. Accounting works the rebate out; this only says it. */

export const monthName = (month) => new Date(`${month}-15T00:00:00`).toLocaleDateString("en-GB", { month: "long", year: "numeric" });

const plain = (n) => String(Math.round(n * 100) / 100);
const count = (n) => Number(n).toLocaleString("en-IN");

const parcels = (n) => `${count(n)} ${Number(n) === 1 ? "parcel" : "parcels"}`;
const amount = (unit, n) => (unit === "percent" ? `${plain(n)}%` : `Rs ${plain(n)}`);

/** The kinds of delivery, each with an amount of its own. */
export const KINDS = [["inside", "Inside valley"], ["branch", "NCM branch"], ["home", "NCM home"]];

/** How a rebate is worked out. A fixed delivery rate is what a parcel costs the vendor in the end: what it was charged above that comes back. */
export const UNITS = { parcel: "Rs a parcel", percent: "% of delivery charges", fixed: "Fixed delivery rate" };

/** "Inside valley Rs 5, NCM branch Rs 10, NCM home Rs 20", or one amount when all three are the same */
export function rateWords(unit, r) {
  if (KINDS.every(([k]) => r[k] === 0)) return "No rebate";
  if (unit === "fixed") return r.inside === r.branch && r.branch === r.home ? `Fixed rate Rs ${plain(r.inside)}` : `Fixed rates: ${KINDS.map(([k, name]) => `${name} ${r[k] > 0 ? amount(unit, r[k]) : "none"}`).join(", ")}`;
  if (r.inside === r.branch && r.branch === r.home) return unit === "percent" ? `${plain(r.inside)}% of charges` : `Rs ${plain(r.inside)} a parcel`;
  return KINDS.map(([k, name]) => `${name} ${amount(unit, r[k])}`).join(", ");
}

/** "From 300 parcels a month: Inside valley Rs 5, NCM branch Rs 10, NCM home Rs 20", a line for each step */
export const stepWords = (a) => a.steps.map((s) => `From ${parcels(s.from)} a month: ${rateWords(a.unit, s)}`);

export const emptyDraft = (from = "") => ({ from, inside: "", branch: "", home: "" });
export const draftOf = (s) => ({ from: String(s.from), inside: plain(s.inside), branch: plain(s.branch), home: plain(s.home) });
export const isTyped = (d) => KINDS.some(([k]) => d[k].trim() !== "");

const isCount = (t) => /^\s*\d+\s*$/.test(t) && Number(t) >= 1;

/** The three amounts as numbers, or why they can't be saved. */
export function amountsOf(d, unit) {
  const n = KINDS.map(([k]) => (d[k].trim() === "" ? NaN : Number(d[k])));
  const wrong = n.some((x) => !(x >= 0)) ? `Type all three ${unit === "fixed" ? "fixed " : ""}rates, and 0 where there is none.`
    : unit === "percent" && n.some((x) => x > 100) ? "A percentage can be 100 at most."
    : unit !== "percent" && n.some((x) => x > 1000) ? "That is more than a parcel costs to deliver." : null;
  return { rates: wrong ? null : { inside: n[0], branch: n[1], home: n[2] }, wrong };
}

/** What the form would save, or why it can't. The first line has the month's minimum; the others are for bigger months. */
export function stepsOf(draft, unit) {
  const no = (wrong) => ({ steps: [], wrong });
  const lines = draft.filter((d, i) => i === 0 || d.from.trim() !== "" || isTyped(d));
  if (!isCount(lines[0].from)) return no("Type how many parcels a month a vendor needs, 1 or more.");
  const steps = [];
  for (const d of lines) {
    if (!isCount(d.from)) return no("Each line for bigger months needs a number of parcels.");
    const { rates, wrong } = amountsOf(d, unit);
    if (wrong) return no(wrong);
    steps.push({ from: Number(d.from), ...rates });
  }
  if (steps.slice(1).some((x) => x.from <= steps[0].from)) return no("A line for bigger months has to start above the minimum.");
  if (new Set(steps.map((x) => x.from)).size < steps.length) return no("Two lines start at the same number of parcels.");
  return { steps: steps.sort((a, b) => a.from - b.from), wrong: null };
}

export const sameSteps = (a, b) => {
  const flat = (x) => JSON.stringify(x.map((s) => [s.from, s.inside, s.branch, s.home]));
  return flat(a) === flat(b);
};

/** The vendors to offer for what was typed: names that begin with it first. Those with most parcels already come first. */
export function matches(others, q, most = 6) {
  const typed = q.trim().toLowerCase();
  if (typed === "") return [];
  const at = (o) => o.vendor.toLowerCase().indexOf(typed);
  return others.filter((o) => at(o) >= 0).sort((a, b) => Number(at(a) > 0) - Number(at(b) > 0)).slice(0, most);
}

export const STATES = { open: ["none", "Open"], approved: ["run", "Approved"], given: ["ok", "Given"] };

/** What a vendor is short of: "40 more parcels to activate the rebate", or the amounts of a bigger month */
export function nextWords(r) {
  if (!r.next) return "";
  const more = `${count(r.next.more)} more ${r.next.more === 1 ? "parcel" : "parcels"}`;
  return r.active ? `${more} for ${rateWords(r.unit, r.next)}` : `${more} to activate the rebate`;
}

/** The line under a vendor's rebate: how far its reading is, what it lacks, or its amounts. */
export function rowWords(r) {
  if (!r.ready) return `Reading its parcels, ${count(r.reading.read)} of ${count(r.reading.of)} so far`;
  return r.active ? rateWords(r.unit, { inside: r.split.inside.rate, branch: r.split.branch.rate, home: r.split.home.rate }) : nextWords(r) || "No rates set";
}

/** "6 parcels at Rs 5 is Rs 30" for each kind of delivery it had, a sum a person can follow. */
export const sumsOf = (r, rupees) => KINDS.filter(([k]) => r.split[k].parcels > 0).map(([k, name]) => {
  const s = r.split[k];
  if (r.unit === "fixed") return `${name}: ${parcels(s.parcels)}, ${rupees(s.charges)} charged. ${s.rate > 0 ? `Above ${amount(r.unit, s.rate)} each: ${rupees(s.rebate)}` : "No fixed rate, so no rebate"}`;
  return `${name}: ${parcels(s.parcels)}${r.unit === "percent" ? `, ${rupees(s.charges)}` : ""} at ${amount(r.unit, s.rate)} is ${rupees(s.rebate)}`;
});

/** What to know about the parcels behind a vendor's figures. Accounting doesn't approve a month with one it could not read. */
export function notesOf(r) {
  if (r.state !== "open" || !r.ready) return [];
  const { back = 0, missing = 0, failed = 0 } = r.reading;
  const dont = (n) => (n === 1 ? "it doesn't" : "they don't");
  return [
    back > 0 && `${parcels(back)} on the invoices came back, so ${dont(back)} count.`,
    missing > 0 && `${parcels(missing)} of the invoices ${missing === 1 ? "isn't" : "aren't"} in the DMS's list, so ${dont(missing)} count.`,
    r.below > 0 && `${parcels(r.below)} cost less than the fixed rate, so ${r.below === 1 ? "it gives" : "they give"} nothing back.`,
    failed > 0 && `${parcels(failed)} could not be read from the DMS, so ${dont(failed)} count yet. Press Read now in accounting to try again.`,
  ].filter(Boolean);
}

/** What to say above the month: [colour, words]. */
export function aboutOf(b) {
  const at = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });
  if (b.problem) return ["warn", b.problem + (b.old_since ? ` Shown as it was ${at(b.old_since)}. The amounts can be changed once accounting answers.` : "")];
  if (!b.on) return ["none", "Rebates are switched off in accounting. The amounts can be set already. The month's figures come once they are switched on there."];
  if (b.reading.problem) return ["warn", b.reading.problem];
  if (!b.reading.read_at) return ["none", "Accounting is reading this month from the DMS. It shows within a few minutes."];
  return ["ok", `Worked out in accounting, from the DMS as read ${at(b.reading.read_at)}.${b.over ? "" : " The month is still running, so this grows."}`];
}
