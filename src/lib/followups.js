/** The words for follow-ups to vendors, kept out of the page so they can be tested. */
import { ago, parcels } from "./activity.js";

/** mode => [colour, name, what it does] */
export const MODES = {
  off: ["none", "Off", "Nobody is followed up."],
  practice: ["run", "Practice", "Writes down who would be written, and sends nothing."],
  live: ["ok", "Live", "Vendors that agreed get these on WhatsApp."],
};

/** state => [colour, words] */
export const STATES = {
  ready: ["run", "Next in line"],
  wait: ["none", "Waits for its next day"],
  rest: ["none", "Left alone for now"],
  ask: ["warn", "Needs their OK"],
  stop: ["none", "Asked us to stop"],
  number: ["warn", "No number in the DMS"],
};

export const SHOWS = { "": "All of them", ready: "Next in line", ask: "Needs their OK", wait: "Wait for the next message", rest: "Left alone for now", stop: "Asked us to stop", number: "No number", stopped: "Stopped sending", falling: "Sending less" };

export const HOW = { phone: "on the phone", whatsapp: "on WhatsApp", "in person": "in person", form: "on a form" };

const BECAME = { practice: ["none", "Practice"], asked: ["run", "On its way"], sent: ["ok", "Sent"], delivered: ["ok", "Delivered"], read: ["ok", "Read"], held: ["warn", "Not sent: accounting isn't on Live"], skipped: ["warn", "Not sent"], failed: ["warn", "Not sent"] };
export const becameOf = (f) => (f.came_back_on ? ["ok", "Sends again"] : BECAME[f.status] ?? ["none", f.status]);

export const rs = (n) => `Rs ${Number(n).toLocaleString("en-IN", { maximumFractionDigits: n < 100 ? 2 : 0 })}`;

/** Under a vendor's name: why it is here. */
export const whyOf = (v) => (v.reason === "stopped" ? `No parcel for ${ago(v.days)}. ${parcels(v.ever)} in all` : `${parcels(v.month)} in the last 30 days, ${v.before} in the 30 before`);

/** "Message 1 of 3", and what comes after it */
export function nextOf(v, steps) {
  if (!v.due) return v.had ? `Had ${v.had} ${v.had === 1 ? "message" : "messages"}` : "";
  return `Message ${v.due.step} of ${steps[v.reason].length}`;
}

/** What the costs add up to, a line for each part: [name, amount or null, where it comes from]. */
export const partsOf = (c) => [
  ["Messages", c.messages, "what this month's follow-ups cost at WhatsApp"],
  ["WhatChimp's plan", c.plan, "as typed below"],
  ["Your team's time", c.staff, "minutes for each vendor at what an hour costs, as typed below"],
  ["Rebates", c.rebates, "this month's, from accounting"],
];

/** An empty box is "not known", never nothing. */
export const numberOf = (t) => (String(t ?? "").trim() === "" ? null : Number(t));
