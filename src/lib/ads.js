/** The words and sums for the page Ads. */

export const money = (n, currency) => `${currency === "NPR" ? "Rs" : currency} ${(Number(n) || 0).toLocaleString(currency === "NPR" ? "en-IN" : "en-US", { maximumFractionDigits: 2, minimumFractionDigits: Number(n) % 1 ? 2 : 0 })}`;

const STATES = {
  ACTIVE: ["ok", "Running"], PAUSED: ["none", "Paused"], CAMPAIGN_PAUSED: ["none", "Campaign paused"], IN_PROCESS: ["run", "Being checked"], WITH_ISSUES: ["warn", "Has a problem"],
  PENDING_REVIEW: ["run", "In review"], DISAPPROVED: ["bad", "Not approved"], PENDING_BILLING_INFO: ["warn", "Payment needed"],
};
export const stateOf = (x) => STATES[x.state] ?? ["none", x.on ? "On" : "Off"];

const GOALS = { OUTCOME_LEADS: "Leads", OUTCOME_ENGAGEMENT: "Messages and engagement", OUTCOME_TRAFFIC: "Visits", OUTCOME_AWARENESS: "Being seen", OUTCOME_SALES: "Sales", OUTCOME_APP_PROMOTION: "App installs" };
export const goalOf = (c) => GOALS[c.goal] ?? c.goal.replace(/^OUTCOME_/, "").replaceAll("_", " ").toLowerCase();

/** What it brought: the best thing it counts, and what one of them cost. */
export function broughtOf(n) {
  if (!n) return { words: "Nothing yet", each: null };
  const [count, one, many] = n.leads ? [n.leads, "lead", "leads"] : n.chats ? [n.chats, "chat", "chats"] : [n.link_clicks || 0, "link click", "link clicks"];
  return { words: `${count.toLocaleString("en-IN")} ${count === 1 ? one : many}`, each: count ? n.spend / count : null, one };
}

/** All campaigns together over "last_7d" or "last_30d". */
export const together = (campaigns, when) => campaigns.reduce((s, c) => {
  const n = c.numbers?.[when];
  return n ? { spend: s.spend + n.spend, leads: s.leads + n.leads, chats: s.chats + n.chats } : s;
}, { spend: 0, leads: 0, chats: 0 });

/** What a campaign may spend in a day: its own budget, or its running ad sets' together. */
export const dailyOf = (c) => c.daily ?? (c.sets.filter((s) => s.on).reduce((t, s) => t + (s.daily || 0), 0) || null);
