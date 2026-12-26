/** The words for vendors' figures and chat problems, kept out of the pages so they can be tested. */

export const rupees = (n) => `Rs ${Math.round(Number(n) || 0).toLocaleString("en-IN")}`;

const day = (iso) => new Date(iso).toLocaleDateString("en-GB", { day: "numeric", month: "short" });

/** "21 Dec, 3 times" */
export const saidWhen = (p) => day(p.last) + (p.times > 1 ? `, ${p.times} times` : "") + (p.parcels?.length ? `, ${p.parcels.length > 1 ? "parcels" : "parcel"} ${p.parcels.join(", ")}` : "");

/** The facts of one vendor in the order somebody asks: [words, value, colour]. `null` late means nobody counts it. */
export function factsOf(f, cod) {
  const facts = [["Parcels this month", String(f.parcels)], ["On the way", String(f.on_the_way)]];
  if (f.late !== null && f.late !== undefined) facts.push(["Late, 2 days without a change", String(f.late), f.late > 0 ? "warn" : ""]);
  facts.push(["Cancelled", String(f.cancelled)], ["Last parcel", f.last_parcel_on ? day(f.last_parcel_on) : "None"]);
  if (cod && f.cod_to_pay !== undefined) {
    facts.push([f.cod_to_pay >= 0 ? "Not marked paid in the DMS" : "Charges it owes us", rupees(Math.abs(f.cod_to_pay)), "strong"], ["COD on the way", rupees(f.cod_on_the_way)], ["Marked paid in the DMS", rupees(f.cod_paid)], ["Delivery charges due", rupees(f.charges_due)]);
  }
  return facts;
}

/** What to say about the reading itself: [colour, words]. */
export function readingOf(state, admin) {
  if (!state.figures_on && !state.chats_on) return ["none", admin ? "Nothing is read yet. Switch it on under Connections." : "Not switched on yet. An admin does that under Connections."];
  const lines = [state.figures_on && state.figures_problem, state.chats_on && state.chats_problem].filter(Boolean);
  if (lines.length) return ["warn", lines.join(" ")];
  if (state.figures_read_at) return ["ok", `From accounting, read ${new Date(state.figures_read_at).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true })}. Counts parcels since ${day(state.figures_from)}.`];
  return ["none", "The first figures are on their way."];
}
