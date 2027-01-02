/** The words for where a vendor is, kept out of the pages so they can be tested. */

export const STATES = {
  incomplete: ["warn", "Needs details"],
  waiting: ["warn", "Waiting for approval"],
  back: ["warn", "Sent back"],
  approved: ["run", "On its way"],
  "trying again": ["warn", "Trying again"],
  "needs a person": ["bad", "Needs a person"],
  practised: ["ok", "Practice only"],
  done: ["ok", "In all three"],
};

const STEPS = {
  "not started": ["none", "Not yet in"], sending: ["run", "Going into"], "try again": ["warn", "Trying again:"], made: ["ok", "Made in"],
  linked: ["ok", "Already in"], "would make": ["ok", "Would be made in"], "would link": ["ok", "Already in"], "needs a person": ["bad", "Stopped at"],
};

export const PLACES = { accounting: "accounting", dms: "the DMS" };

/** [colour, words] for a client that came before this, or one on its way. */
export const stateOf = (v) => (v.vendor_state === null ? (v.added_from ? ["ok", "In the DMS"] : ["none", "From before"]) : STATES[v.vendor_state] ?? ["none", v.vendor_state]);

/** [colour, words, note] for one place, or null when nothing has gone there yet. */
export function stepOf(v, place) {
  const step = v.vendor_steps?.[place];
  if (!step) return null;
  const [tone, words] = STEPS[step.state] ?? ["none", step.state];
  return [tone, `${words} ${PLACES[place]}`, step.note ?? ""];
}

export const needsSomebody = (v) => ["needs a person", "waiting", "back", "incomplete"].includes(v.vendor_state);
/** Still moving by itself: worth looking again in a moment. */
export const isGoing = (v) => ["approved", "trying again"].includes(v.vendor_state);

export const owner = (v) => [v.owner_first_name, v.owner_middle_name, v.owner_last_name].filter(Boolean).join(" ");

/** The ten digits both systems go by, or "" when it can't be a mobile number. */
export function tenDigits(raw) {
  let d = String(raw ?? "").replace(/\D/g, "");
  if (d.length > 10 && d.startsWith("977")) d = d.slice(3);
  d = d.replace(/^0+/, "").slice(-10);
  return d.length === 10 && d[0] === "9" ? d : "";
}

const names = (rows) => rows.map((r) => r.name).join(", ");

export const DAYS = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
export const DOCUMENTS = { citizenship: "Citizenship certificate", national_id: "National ID", passport: "Passport", driving_license: "Driving license", voter_id: "Voter ID" };

const few = (n) => (n === 1 ? "1 day" : `${n} days`);

/** [colour, words] for a vendor's KYC, or null when none is asked of it. It is due seven days after the vendor was added. */
export function kycOf(v) {
  const k = v.kyc;
  if (!k || (!k.state && !k.due_on)) return null;
  if (k.state === "checked") {
    if (k.sent === "needs a person") return ["bad", "KYC stopped at the DMS"];
    return k.sent === "done" ? ["ok", "KYC in the DMS"] : ["ok", "KYC checked"];
  }
  const left = k.days_left;
  const late = left !== null && left < 0;
  const words = k.state === "to check" ? "KYC to check" : k.state === "back" ? "KYC sent back" : "KYC";
  if (k.state) return [late ? "bad" : "warn", late ? `${words}, ${few(-left)} late` : words];
  return late ? ["bad", `KYC ${few(-left)} late`] : [left <= 2 ? "warn" : "none", left === 0 ? "KYC due today" : `KYC due in ${few(left)}`];
}

/** "Sunday and Wednesday", in the week's order. */
export function daysWords(days) {
  const d = DAYS.filter((x) => days?.includes(x));
  if (d.length === 7) return "Every day";
  return d.length > 1 ? `${d.slice(0, -1).join(", ")} and ${d.at(-1)}` : d[0] ?? "";
}

/** What the check found, as lines for the form: [tone, words]. */
export function sayFound(found) {
  if (!found) return [];
  if (found.here) return [["bad", `This number is already here: ${found.here.name}.`]];
  const lines = [];
  for (const [place, name] of Object.entries(PLACES)) {
    if (found.same?.[place]?.length) lines.push(["ok", `Already in ${name} as ${names(found.same[place])}. It will be linked, not made again.`]);
    if (found.close?.[place]?.length) lines.push(["warn", `${name === "accounting" ? "Accounting" : "The DMS"} has a shop with nearly the same name: ${names(found.close[place])}. Is it the same one?`]);
    if (found.unchecked?.[place]) lines.push(["warn", `Not checked in ${name}: ${found.unchecked[place]}`]);
  }
  return lines;
}

/** How a mode of accounting's switch reads here. */
export const MODES = {
  off: ["none", "Off", "Approving is not possible until it is switched on in accounting."],
  practice: ["warn", "Practice", "An approved vendor shows what would be made. Nothing is made."],
  live: ["ok", "Live", "An approved vendor is made in accounting and the DMS."],
};
