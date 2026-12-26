/** The words for searches for shops, kept out of the page so they can be tested. */

export const SOURCES = { maps: "Google Maps", instagram: "Instagram", facebook: "Facebook", tiktok: "TikTok", linkedin: "LinkedIn" };
export const EVERY = { day: "Every day", week: "Every week", month: "Every month" };
const TIMES = { day: 31, week: 5, month: 1 };

export const dollars = (n) => `$${(Number(n) || 0).toFixed(2)}`;

/** The most the switched-on searches can cost in a month. */
export const monthly = (searches) => Math.round(searches.filter((s) => s.on).reduce((sum, s) => sum + s.most_usd * TIMES[s.every], 0) * 100) / 100;

/** [colour, words] about the schedule. */
export function scheduleOf(d) {
  if (!d.key_set) return ["none", "Off. Apify's key comes first."];
  if (d.month_limit_usd === null) return ["none", "Off. Set the most to spend in a month."];
  const on = d.searches.filter((s) => s.on);
  if (!on.length) return ["none", d.on ? "On, with no search in it." : "Off. Add a search first."];
  if (!d.on) return ["none", "Off."];
  const next = on.map((s) => s.next_at).filter(Boolean).sort()[0];
  return ["ok", next ? `On. Next search ${new Date(next).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true })}.` : "On."];
}

/** [colour, words] about one run. */
export function runOf(r) {
  if (r.status === "failed") return ["warn", r.error || "It did not work."];
  if (r.status !== "done") return ["run", "Searching"];
  const had = r.duplicate_leads ? `, ${r.duplicate_leads} known already` : "";
  return ["ok", `${r.created_leads} new${had}`];
}
