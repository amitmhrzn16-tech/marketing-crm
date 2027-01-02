/** The words and sums for the ad check and for planning a test. The judging itself is the server's (app/Support/AdCheck.php). */
import { money as exact } from "./ads.js";

/** Whole rupees, and whole anything from a hundred up: nobody decides by 91 paisa. */
export const money = (n, cur) => exact(cur === "NPR" || n >= 100 ? Math.round(n) : n, cur);

export const JUDGED = ["chats", "leads", "calls", "site"];

/** What an ad aims for, for a person. */
export const AIM_WORDS = { chats: "Chats", leads: "Leads from forms", calls: "Calls", site: "Results on the website", clicks: "Taps on a link", seen: "Being seen", other: "Reactions", unknown: "Not known" };

const MARKS = {
  good: ["ok", "Good"], nothing: ["bad", "Brought nothing"], dear: ["bad", "Too expensive"], tired: ["warn", "Getting tired"], slipping: ["warn", "Getting weaker"], silent: ["warn", "Few write"],
  often: ["run", "Seen very often"], early: ["none", "Too early to say"], unset: ["none", "Nothing to compare"], "not judged": ["none", "Not judged"], unknown: ["none", "Aim not known"],
};
export const markOf = (ad) => MARKS[ad.mark] ?? MARKS.unknown;

/** "40 chats, Rs 75 each" */
export function gotWords(x, aims, cur) {
  if (x.got === null || x.got === undefined) return "";
  const [one, many] = aims[x.aim];
  return `${x.got.toLocaleString("en-IN")} ${x.got === 1 ? one : many}${x.each === null ? "" : `, ${money(x.each, cur)} each`}`;
}

const day = (iso) => new Date(`${iso}T00:00:00Z`).toLocaleDateString("en-GB", { day: "numeric", month: "short", timeZone: "UTC" });

/** "28 Nov to 25 Dec" */
export const daysOf = (c) => (c.from && c.to ? `${day(c.from)} to ${day(c.to)}` : "");

/** What the figures can't show, for what is in front of the person now. */
export function cantTell(c) {
  const has = (aim) => c.aims.some((a) => a.aim === aim);
  return [
    has("chats") && "Whether a chat became a vendor. Meta counts a chat as soon as somebody writes.",
    has("calls") && "Whether somebody answered a call.",
    has("site") && "Whether your website reports its results to Meta correctly. Look at Events Manager for that.",
    has("unknown") && "What some ads aim for. Their file has no \"Result indicator\" for them.",
    !c.compared && "Which ads are getting tired. That needs the last 7 days beside the weeks before, with 1,000 views in each.",
    "Whether a picture or a line is good. It only sees what people did.",
  ].filter(Boolean);
}

/**
 * How many results the first ad needs before a second one that is `times` as good can be told from luck:
 * 80 times in 100, with 5 in 100 wrong. Both ads get the same money.
 */
export const needed = (times) => Math.ceil((7.85 * (1 + times)) / (times - 1) ** 2);

/** What a test costs: [{ times, results, total, days }] for a difference of half as much again, and of double. */
export function costOf(each, aDay) {
  if (!(each > 0) || !(aDay > 0)) return [];
  return [1.5, 2].map((times) => {
    const total = needed(times) * each * 2;
    return { times, results: needed(times), total, days: Math.max(7, Math.ceil(total / aDay)) };
  });
}

export const CHANGES = {
  line: ["The first line", "the same picture and offer, with another first line"],
  picture: ["The picture or video", "the same words, with another picture or video"],
  offer: ["The offer", "the same picture, with another offer in the words"],
  ready: ["The ready first message", "the same ad, with another ready message in the chat"],
  people: ["Who sees it", "the same ad, shown to other people"],
};

/** The plan in words, to copy. */
export function planOf({ change, ad, each, aDay, cur, aim = "chats" }, aims) {
  const [one, many] = aims[aim];
  const sums = costOf(each, aDay);
  const pick = sums[0]?.days <= 28 ? sums[0] : sums[1];
  if (!pick) return null;
  const half = Math.ceil(aDay / 2);
  return {
    enough: pick.days <= 28, pick,
    text: [
      `Test: ${CHANGES[change][0].toLowerCase()}`,
      `Ad A: ${ad ? `"${ad}"` : "your ad"} as it is now.`,
      `Ad B: ${CHANGES[change][1]}. Nothing else changes.`,
      `Money: ${money(half, cur)} a day each, ${money(half * 2 * pick.days, cur)} in all.`,
      `Time: ${pick.days} days. Don't change or stop either ad before that.`,
      `Set it up with "A/B test" in Ads Manager, so that both get the same money.`,
      `B wins if it brings ${pick.times === 2 ? "twice as many" : "at least 50% more"} ${many} for the same money. If they are close, keep A and test something bigger.`,
      `Count ${many}, not likes. One ${one} now costs ${money(each, cur)}.`,
    ].join("\n"),
  };
}

/** Two ads with the same aim: does one bring more for its money, or can that be luck? */
export function winnerOf(a, b, aims, cur) {
  if (!a || !b || a.id === b.id) return null;
  if (a.aim !== b.aim) return ["none", "These two aim at different things, so they can't be compared."];
  if (a.got === null || b.got === null) return ["none", "How much these ads brought isn't known."];
  const [one, many] = aims[a.aim];
  const n = a.got + b.got;
  const share = a.spend / (a.spend + b.spend);
  const sure = (a.got - n * share) / Math.sqrt(n * share * (1 - share));
  if (n < 20 || Math.min(share, 1 - share) * n < 5) return ["run", `Too early to say. Together they brought ${n} ${n === 1 ? one : many}. Wait for at least 20, with money on both.`];
  if (Math.abs(sure) < 1.96) return ["none", `No clear winner. ${money(a.spend / Math.max(1, a.got), cur)} and ${money(b.spend / Math.max(1, b.got), cur)} for one ${one} are close enough to be luck.`];
  const [win, lose] = sure > 0 ? [a, b] : [b, a];
  return ["ok", `"${win.name}" wins: ${money(win.spend / win.got, cur)} for one ${one}, against ${lose.got ? money(lose.spend / lose.got, cur) : `${money(lose.spend, cur)} spent and none`}. Luck alone would do this less than 5 times in 100.`];
}
