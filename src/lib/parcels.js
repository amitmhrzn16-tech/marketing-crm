/** The words for a parcel's steps, as the Packrs website says them, for the person who answers the customer. */

const STEPS = {
  booked: ["Booked", "none"], picked_up: ["Picked up", "run"], at_office: ["At our office", "run"], on_the_way: ["On the way", "run"], at_branch: ["At the branch near the customer", "run"],
  with_rider: ["Ready for delivery", "run"], out: ["Out for delivery", "run"], no_answer: ["No answer from the customer", "warn"], postponed: ["Postponed", "warn"],
  address_change: ["Address change", "warn"], cancelled: ["Cancelled", "bad"], returning: ["Going back to the shop", "bad"], delivered: ["Delivered", "ok"], with_us: ["With Packrs", "run"],
};
const WHY = {
  no_answer: "We called and got no answer.", phone_off: "The phone was switched off.", wrong_number: "The phone number didn't work.", address: "The address has to be corrected.",
  shop_hold: "The shop asked us to hold it.", away: "Nobody was there to receive it.", road: "The road was blocked.", on_hold: "It was put on hold.", by_shop: "The shop cancelled it.", by_customer: "The customer cancelled it.",
};
const PARTNER = {
  on_the_way: "The partner courier is bringing it.", at_branch: "The partner courier has it at the branch.", out: "The partner courier has it out for delivery.",
  returning: "The partner courier is sending it back.", delivered: "The partner courier says it is delivered.",
};

/** "2026-12-25" is a day in Nepal, with no clock involved. */
const day = (iso) => new Date(`${iso.slice(0, 10)}T00:00:00Z`).toLocaleDateString("en-GB", { day: "numeric", month: "short", timeZone: "UTC" });
/** "2026-12-25T13:10", already Nepal's clock, as "25 Dec, 1:10 pm". */
export function moment(at) {
  const [, h, m] = at.match(/T(\d\d):(\d\d)/) || [];
  return day(at) + (h ? `, ${h % 12 || 12}:${m} ${h < 12 ? "am" : "pm"}` : "");
}
const place = (name) => name.toLowerCase().replace(/(^|[\s(-])\p{L}/gu, (c) => c.toUpperCase());
const reason = ({ why, until }) => [WHY[why], until && `Moved to ${day(until)}.`].filter(Boolean).join(" ");

/** One parcel as a row shows it. */
export function parcelOf(p) {
  const [words, tone] = STEPS[p.partner || p.step] ?? STEPS.with_us;
  return {
    shop: p.shop || "Shop not named", tone, status: p.status || words,
    line: [p.booked_on && `Booked ${day(p.booked_on)}`, p.since && `at this step since ${day(p.since)}`].filter(Boolean).join(", "),
    why: reason(p) || PARTNER[p.partner] || "",
    ncm: p.ncm_id ? [["NCM parcel", p.ncm_id], p.ncm_status && ["NCM status", p.ncm_status + (p.ncm_on ? `, ${day(p.ncm_on)}` : "")], p.ncm_branch && ["NCM branch", place(p.ncm_branch) + (p.ncm_phone ? `, ${p.ncm_phone}` : "")]].filter(Boolean) : [],
    steps: (p.journey ?? []).map((s) => ({ words: s.status || (STEPS[s.step] ?? STEPS.with_us)[0], at: s.at ? moment(s.at) : "", note: reason(s) })),
  };
}
