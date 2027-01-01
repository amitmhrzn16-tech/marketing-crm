/** The words and sums for Shop scores, kept out of the page so they can be tested. */

export const SITES = { instagram: "Instagram", tiktok: "TikTok" };
export const BANDS = { best: "Write first", good: "Write next", later: "Later", written: "Written to" };
/** What the score is made of, with the most each part can give. */
export const PARTS = { fit: ["Suits a courier", 40], videos: ["Videos people watch", 25], trouble: ["Delivery trouble", 20], posting: ["Posting now", 15] };
export const KINDS = { numbers: "Followers, likes and videos", comments: "Comments about delivery" };

/** 12,400 as 12.4K. Small numbers stay whole. */
export function short(n) {
  if (n === null || n === undefined) return "not shown";
  if (n < 10_000) return n.toLocaleString("en-IN");
  const [by, unit] = n < 1_000_000 ? [1000, "K"] : [1_000_000, "M"];
  return `${(n / by).toFixed(n / by < 100 ? 1 : 0).replace(/\.0$/, "")}${unit}`;
}

export function daysAgo(iso, now = Date.now()) {
  if (!iso) return "not shown";
  const d = Math.max(0, Math.floor((now - Date.parse(iso)) / 864e5));
  return d === 0 ? "today" : d === 1 ? "yesterday" : d < 60 ? `${d} days ago` : `${Math.round(d / 30)} months ago`;
}

/** The lines of one page, as [label, words]. */
export function pageLines(p, now = Date.now()) {
  if (p.trouble) return [["Not read", p.trouble]];
  return [
    ["Followers", short(p.followers)],
    ["Usual views", short(p.usual_views)],
    ["Usual likes", short(p.usual_likes)],
    ["People who react", p.react === null ? "not shown" : `${p.react}% of ${p.usual_views === null ? "followers" : "viewers"}`],
    ["Posts", `${short(p.posts)}, ${p.posts_30 ?? 0} in 30 days`],
    ["Last post", daysAgo(p.last_post_at, now)],
    ["Comments read", p.comments_read === null ? "not yet" : short(p.comments_read)],
  ];
}

/** Opens WhatsApp with the words filled in. The person still presses Send there. */
export const whatsapp = (mobile, text) => (mobile ? `https://wa.me/977${mobile}?text=${encodeURIComponent(text)}` : null);

/** [[key, label, mentions, shops]], most first, for the bars. */
export const barsOf = (kinds, words) => Object.entries(kinds ?? {}).map(([k, v]) => [k, words[k] ?? k, v.mentions, v.shops]).sort((a, b) => b[2] - a[2]);

/** [colour, words] about one reading. */
export function readOf(r) {
  if (r.status === "failed") return ["warn", r.error || "It did not work."];
  if (r.status !== "done") return ["run", "Reading"];
  return ["ok", r.kind === "comments" ? `${short(r.created_leads)} comments` : `${r.created_leads} read`];
}

/** Why nothing can be read yet, or null. */
export function stopOf(r, kind, source) {
  if (kind === "numbers" && r.free[source]) return r.waiting[source][kind] ? null : "No shop waits.";
  if (!r.key_set || r.month_limit_usd === null) return "Waits for Apify's key and the month's limit, on Lead search.";
  return r.waiting[source][kind] ? null : kind === "comments" ? "No shop waits. Read the numbers first." : "No shop waits.";
}
