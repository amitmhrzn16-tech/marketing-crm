/** The words for searches for shops, kept out of the page so they can be tested. */

export const SOURCES = { maps: "Google Maps", instagram: "Instagram", facebook: "Facebook", tiktok: "TikTok", linkedin: "LinkedIn" };
/** What can be read on a shop's own website. The server has the same list. */
export const WANTS = { phone: "Phone", email: "Email", social: "Instagram, TikTok, Facebook", cod: "Cash on delivery", delivery: "Where it delivers", courier: "Courier it uses now", products: "Number of products" };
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

/** One line about websites read. */
export function sitesOf(s) {
  if (s.waiting) return ["run", `Reading. ${s.waiting} waiting, ${s.read} done.`];
  return s.read ? ["ok", `${s.read} read.`] : ["none", "None read yet."];
}

/** What a shop's website said, as [label, words]. */
export function siteFactsOf(f) {
  if (!f) return [];
  if (f.trouble) return [["Website", f.trouble]];
  const cod = { yes: "Yes", limited: "In some places", no: "No" };
  const delivery = { nepal: "All over Nepal", some: "Delivers, area not clear" };
  const asked = f.read ?? [];
  const row = (key, label, words) => (asked.includes(key) ? [[label, words || "Not found"]] : []);
  return [
    ...row("phone", "Phone", f.phone && f.phone + (f.already === "vendor" ? ", a vendor already" : f.already === "lead" ? ", on another lead too" : "")),
    ...row("email", "Email", f.email),
    ...row("cod", "Cash on delivery", cod[f.cod]),
    ...row("delivery", "Delivery", delivery[f.delivery]),
    ...row("courier", "Courier named", f.couriers?.join(", ")),
    ...row("products", "Products", f.products && (f.products >= 250 ? "250 or more" : String(f.products))),
    ...row("social", "Social pages", [f.instagram, f.tiktok, f.facebook].filter(Boolean).join(" ")),
  ];
}

/** [colour, words] about one run. */
export function runOf(r) {
  if (r.status === "failed") return ["warn", r.error || "It did not work."];
  if (r.status !== "done") return ["run", "Searching"];
  const had = r.duplicate_leads ? `, ${r.duplicate_leads} known already` : "";
  return ["ok", `${r.created_leads} new${had}`];
}
