import { fileTrouble, sendFile } from "../../src/lib/studio.js";
import { captionHelp, byItself, clock, makerOf, scoreOf, sizeOf, videoStateOf } from "../../src/lib/videos.js";
import { cantTell, costOf, gotWords, needed, planOf, winnerOf } from "../../src/lib/adcheck.js";
import { ABOUT, STEPS, WAYS, adOf, lookOver } from "../../src/lib/adwords.js";
import { slackState } from "../../src/lib/slack.js";
import { MODES, knownOf, resultWords } from "../../src/lib/agent.js";
import { barsOf, daysAgo, pageLines, readOf, short, stopOf, whatsapp } from "../../src/lib/shops.js";
import { ago, changeWords, lineOf, readingOf as activityReading, togetherWords } from "../../src/lib/activity.js";
import { STATES, becameOf, nextOf, numberOf, partsOf, rs, whyOf } from "../../src/lib/followups.js";
import { aboutOf, matches, rateWords, rowWords, stepWords, stepsOf, sumsOf } from "../../src/lib/rebates.js";
import { notesOf } from "../../src/lib/rebates.js";
import { factsOf, readingOf } from "../../src/lib/care.js";
import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { MENU, menuFor, placeOf } from "../../src/lib/menu.js";
import { daysWords, kycOf, sayFound, stateOf, stepOf, tenDigits } from "../../src/lib/vendors.js";
import { monthly, runOf, scheduleOf, siteFactsOf, sitesOf } from "../../src/lib/search.js";

test("every tab has a page, and every page that had a link still has one", () => {
  const app = readFileSync(new URL("../../src/App.jsx", import.meta.url), "utf8");
  const pages = [...app.matchAll(/path="(\/[a-z][^"]*)"/g)].map((m) => m[1]);
  const tabs = Object.values(MENU).flat().flatMap((x) => x.tabs.map((t) => t.to));
  for (const to of tabs) assert.ok(pages.includes(to), `${to} has no page`);
  for (const page of pages.filter((p) => !p.includes(":") && !p.endsWith("/new") && p !== "/login")) assert.ok(tabs.includes(page), `${page} has no tab`);
});

test("the admin sees every page in the side menu, in nine groups", () => {
  const menu = menuFor({ role: "admin" });
  assert.equal(menu.length, 9);
  const names = menu.flatMap((x) => x.tabs.map((t) => t.label));
  for (const name of ["Dashboard", "Clients", "Leads", "Pipeline", "Omni inbox", "Messages log", "WhatsApp", "Automations", "Users", "Targets", "Email designer", "Live map",
    "Staff field reports", "Client visit reports", "Field work", "User reports", "Retention report", "Expenses", "Content review", "Content calendar", "Settings"]) assert.ok(names.includes(name), `${name} is missing`);
  assert.equal(new Set(names).size, names.length);
});

test("a person without a permission doesn't see the tab, and the section opens on what is left", () => {
  const menu = menuFor({ role: "sales_marketing", permissions: {} });
  assert.equal(menu.find((x) => x.key === "leads").to, "/sales_marketing/leads");
  assert.deepEqual(menu.find((x) => x.key === "messages").tabs.map((t) => t.label), ["Automations"]);
});

test("a page inside a tab belongs to that tab", () => {
  const menu = menuFor({ role: "admin" });
  assert.equal(placeOf(menu, "/admin/leads/7").tab.label, "Leads");
  assert.equal(placeOf(menu, "/admin/vendors/new").section.key, "vendors");
  assert.equal(placeOf(menu, "/admin").section.key, "today");
  assert.equal(placeOf(menu, "/admin/nowhere"), null);
});

test("a number is read the way both systems read it", () => {
  for (const typed of ["+977 980-0000021", "0980-0000021", "9800000021"]) assert.equal(tenDigits(typed), "9800000021");
  assert.equal(tenDigits("01-4000000"), "");
});

test("what the check found is said in words", () => {
  assert.deepEqual(sayFound({ here: { name: "Mint Leaf" } }), [["bad", "This number is already here: Mint Leaf."]]);
  const lines = sayFound({ here: null, same: { accounting: [{ name: "Mint" }] }, close: { dms: [{ name: "Mintt" }] }, unchecked: { dms: "The DMS is down." } });
  assert.deepEqual(lines.map((l) => l[0]), ["ok", "warn", "warn"]);
  assert.match(lines[0][1], /linked, not made again/);
});

test("a client from before the redesign is not shown as stopped", () => {
  assert.deepEqual(stateOf({ vendor_state: null }), ["none", "From before"]);
  assert.equal(stepOf({ vendor_steps: null }, "dms"), null);
  assert.equal(stepOf({ vendor_steps: { dms: { state: "made", note: "" } } }, "dms")[1], "Made in the DMS");
});

test("a vendor's figures: money only for whoever may see it, and late only when somebody counts it", () => {
  const f = { parcels: 40, on_the_way: 6, late: null, cancelled: 3, last_parcel_on: null };
  assert.ok(!factsOf(f, true).some(([w]) => /COD|Late/.test(w)));
  const money = factsOf({ ...f, late: 2, cod_to_pay: -700, cod_on_the_way: 0, cod_paid: 123456, charges_due: 900 }, true);
  assert.deepEqual(money.find(([w]) => w === "Charges it owes us")?.[1], "Rs 700");
  assert.equal(money.find(([w]) => w === "Marked paid in the DMS")[1], "Rs 1,23,456");
  assert.equal(money.find(([w]) => w.startsWith("Late"))[2], "warn");
});

test("the reading says what is wrong before it says when", () => {
  assert.match(readingOf({ figures_on: false, chats_on: false }, false)[1], /admin/);
  assert.equal(readingOf({ figures_on: true, figures_problem: "Accounting refused the key.", figures_read_at: "2026-12-26T00:00:00Z" }, true)[0], "warn");
});

test("what a website said: only what was asked, and what wasn't found is said", () => {
  assert.deepEqual(siteFactsOf(null), []);
  assert.deepEqual(siteFactsOf({ trouble: "The site did not open." }), [["Website", "The site did not open."]]);
  assert.deepEqual(siteFactsOf({ read: ["phone", "cod", "courier"], phone: "9800000041", already: "vendor", cod: "limited" }), [["Phone", "9800000041, a vendor already"], ["Cash on delivery", "In some places"], ["Courier named", "Not found"]]);
  assert.deepEqual(sitesOf({ waiting: 3, read: 2 }), ["run", "Reading. 3 waiting, 2 done."]);
});

test("lead search: off until all is set, and the month's most is counted from what is switched on", () => {
  const d = { key_set: false, on: false, month_limit_usd: null, searches: [] };
  assert.match(scheduleOf(d)[1], /key comes first/);
  assert.match(scheduleOf({ ...d, key_set: true })[1], /most to spend/);
  const searches = [{ on: true, every: "week", most_usd: 0.12, next_at: "2027-01-02T04:15:00Z" }, { on: false, every: "day", most_usd: 1, next_at: null }];
  const ready = { ...d, key_set: true, month_limit_usd: 5, searches };
  assert.equal(scheduleOf(ready)[1], "Off.");
  assert.equal(scheduleOf({ ...ready, on: true })[0], "ok");
  assert.equal(monthly(searches), 0.6);
  assert.deepEqual(runOf({ status: "done", created_leads: 4, duplicate_leads: 2 }), ["ok", "4 new, 2 known already"]);
});

test("a parcel's row says the step, the reason and the partner courier", async () => {
  const { parcelOf, moment } = await import("../../src/lib/parcels.js");
  const p = parcelOf({ shop: "Paper Lantern", step: "on_the_way", partner: "at_branch", status: "In Transit", since: "2026-12-25", ncm_id: "123", ncm_branch: "ILAM BAZAR", ncm_phone: "9800000009", journey: [{ step: "no_answer", at: "2026-12-25T13:10", why: "phone_off" }] });
  assert.equal(p.status, "In Transit");
  assert.deepEqual(p.ncm.at(-1), ["NCM branch", "Ilam Bazar, 9800000009"]);
  assert.deepEqual(p.steps[0], { words: "No answer from the customer", at: "25 Dec, 1:10 pm", note: "The phone was switched off." });
  assert.equal(moment("2026-12-25"), "25 Dec");
  assert.equal(parcelOf({ step: "something new" }).status, "With Packrs");
});

test("ads: what a campaign brought, costs and may spend", async () => {
  const { broughtOf, dailyOf, money, together } = await import("../../src/lib/ads.js");
  assert.deepEqual(broughtOf({ spend: 10, leads: 5, chats: 9, link_clicks: 40 }), { words: "5 leads", each: 2, one: "lead" });
  assert.equal(broughtOf({ spend: 3, leads: 0, chats: 1 }).words, "1 chat");
  assert.equal(broughtOf(undefined).each, null);
  assert.equal(money(1234567, "NPR"), "Rs 12,34,567");
  assert.equal(money(2.5, "USD"), "USD 2.50");
  assert.equal(dailyOf({ daily: null, sets: [{ on: true, daily: 3 }, { on: false, daily: 9 }] }), 3);
  assert.equal(together([{ numbers: { last_7d: { spend: 1, leads: 2, chats: 0 } } }, { numbers: {} }], "last_7d").leads, 2);
});

test("a KYC says how long it has, and what it waits for", () => {
  const k = (kyc) => kycOf({ kyc: { state: null, due_on: "2027-01-03", days_left: 7, sent: null, ...kyc } });
  assert.deepEqual(k({}), ["none", "KYC due in 7 days"]);
  assert.deepEqual(k({ days_left: 1 }), ["warn", "KYC due in 1 day"]);
  assert.deepEqual(k({ days_left: 0 }), ["warn", "KYC due today"]);
  assert.deepEqual(k({ days_left: -3 }), ["bad", "KYC 3 days late"]);
  assert.deepEqual(k({ state: "to check", days_left: -1 }), ["bad", "KYC to check, 1 day late"]);
  assert.deepEqual(k({ state: "back" }), ["warn", "KYC sent back"]);
  assert.deepEqual(k({ state: "checked", days_left: -9 }), ["ok", "KYC checked"]);
  assert.deepEqual(k({ state: "checked", sent: "done" }), ["ok", "KYC in the DMS"]);
  assert.deepEqual(k({ state: "checked", sent: "needs a person" }), ["bad", "KYC stopped at the DMS"]);
  assert.equal(k({ due_on: null, days_left: null }), null);
});

test("COD days read in the week's order", () => {
  assert.equal(daysWords(["Wednesday", "Sunday"]), "Sunday and Wednesday");
  assert.equal(daysWords([]), "");
});

test("the server's own timer runs every check of ours that is due each minute, and each can be isolated", () => {
  const read = (p) => readFileSync(new URL(`../../${p}`, import.meta.url), "utf8");
  const timer = read("scripts/timer.sh");
  const due = [...read("routes/console.php").matchAll(/Schedule::command\('(crm:[\w-]+)'\)->everyMinute\(\)/g)].map((m) => m[1]);
  assert.ok(due.length >= 5);
  for (const name of due) {
    assert.ok(timer.includes(`artisan ${name} --isolated `), `${name} is not in scripts/timer.sh`);
    const file = name.slice(4).split("-").map((w) => w[0].toUpperCase() + w.slice(1)).join("");
    assert.match(read(`app/Console/Commands/${file}.php`), /implements Isolatable/, `${name} refuses --isolated`);
  }
});

test("videos: where one is, and whether the studio computer is on, is said in words", () => {
  assert.deepEqual(videoStateOf({ state: "making", percent: 40 }), ["run", "Being made, 40%"]);
  assert.equal(videoStateOf({ state: "ready" })[0], "warn");
  const now = Date.parse("2027-01-01T10:00:00Z");
  assert.equal(makerOf({ set: false }, now)[0], "none");
  assert.equal(makerOf({ set: true, seen_at: "2027-01-01T09:59:00Z" }, now)[0], "ok");
  assert.match(makerOf({ set: true, seen_at: "2027-01-01T07:00:00Z" }, now)[1], /3 hours ago/);
  assert.equal(sizeOf(10_485_760), "10.0 MB");
  assert.equal(clock(72), "1:12");
  assert.equal(scoreOf({ start: 4, voice: 3, pictures: 5 }), null);
  assert.equal(scoreOf({ start: 4, voice: 3, pictures: 5, story: 4 }), 8);
  const can = { kind: ["story"], look: ["blox"], voice: ["people"], language: ["ne"] };
  assert.equal(byItself({ kind: "story", look: "blox", voice: "people", language: "ne" }, can), true);
  assert.equal(byItself({ kind: "song", look: "blox", voice: "people", language: "ne" }, can), false);
  assert.equal(byItself({}, null), null);
});

test("upload: goes on where the site stopped, and a refused file ends it", async () => {
  const file = new Blob(["x".repeat(2_000_000)]);
  let have = 0, lost = true;
  const seen = [];
  await sendFile(file, async (at, piece) => {
    if (at !== have) throw Object.assign(new Error(), { status: 409, body: { have } });
    have += piece.size;
    if (lost) { lost = false; throw new Error("the answer was lost"); }
    return { have };
  }, (p) => seen.push(p), async () => {});
  assert.equal(have, 2_000_000);
  assert.equal(seen.at(-1), 100);
  await assert.rejects(sendFile(file, async () => { throw Object.assign(new Error(), { status: 422 }); }, () => {}, async () => {}));
  assert.equal(fileTrouble({ name: "a.MP4", size: 5 }), "");
  assert.match(fileTrouble({ name: "a.pdf", size: 5 }), /MP4/);
  assert.match(fileTrouble({ name: "a.mov", size: 400 * 1_048_576 }), /300 MB/);
});

test("caption help: what is wrong is said, and a good caption passes", () => {
  const bad = (t) => captionHelp(t).filter(([ok]) => !ok).length;
  assert.deepEqual(captionHelp("  "), []);
  assert.equal(bad('Packrs Courier मा Rider चाहियो! तलब रु. १८,०००\n\nApply गर्न "RIDER" लेखेर DM गर्नुहोस्।\n\n#RiderJob #KathmanduJobs #नेपाल'), 0);
  assert.equal(bad(`Save this.\n${"#tag ".repeat(6)}`), 1);
  assert.equal(bad("नमस्ते साथी, save this #a"), 1);
  assert.equal(bad(`${"x".repeat(130)} save #a`), 1);
  assert.equal(bad("Save this, see https://a.com #a"), 1);
});

test("how long ago and how much less is said in words", () => {
  assert.deepEqual([ago(1), ago(45), ago(200), ago(750)], ["1 day", "45 days", "6 months", "2 years"]);
  assert.deepEqual([changeWords(-62), changeWords(15), changeWords(0), changeWords(null)], ["62% fewer", "15% more", "the same", ""]);
  assert.match(lineOf({ group: "stopped", days: 200, last_parcel_on: "2026-06-03", ever: 1 }), /3 Jun 2026, 6 months ago\. 1 parcel in all/);
  assert.match(togetherWords({ month: 4000, before: 5000, change: -20 }), /4,000 parcels in the last 30 days, 20% fewer than the 30 before/);
  assert.match(activityReading({ on: true, problem: "Accounting could not be reached.", read_at: "2026-12-20T10:00:00+05:45" }, true)[1], /reached\. These are the parcels as of 20 Dec/);
});

test("rebate amounts are checked before they go to accounting, and the sum can be followed", () => {
  const d = (from, inside, branch, home) => ({ from, inside, branch, home });
  assert.deepEqual(stepsOf([d("500", "5", "10", "20"), d("", "", "", ""), d("1000", "7", "0", "25")], "parcel"),
    { steps: [{ from: 500, inside: 5, branch: 10, home: 20 }, { from: 1000, inside: 7, branch: 0, home: 25 }], wrong: null });
  for (const bad of [[d("5", "1", "", "1")], [d("", "1", "1", "1")], [d("5", "1", "1", "1"), d("5", "2", "2", "2")], [d("5", "1", "1", "1"), d("", "2", "2", "2")], [d("1", "101", "0", "0")], [d("1.5", "1", "1", "1")]]) assert.ok(stepsOf(bad, "percent").wrong);
  const others = [{ vendor: "Old Mint", parcels: 90 }, { vendor: "Mint Leaf", parcels: 40 }, { vendor: "Kite", parcels: 5 }];
  assert.deepEqual([matches(others, " MINT ").map((o) => o.vendor), matches(others, "")], [["Mint Leaf", "Old Mint"], []]);
  assert.equal(rateWords("percent", { inside: 2.5, branch: 2.5, home: 2.5 }), "2.5% of charges");
  assert.deepEqual(stepWords({ unit: "parcel", steps: [{ from: 300, inside: 5, branch: 10, home: 20 }] }), ["From 300 parcels a month: Inside valley Rs 5, NCM branch Rs 10, NCM home Rs 20"]);
  const rupees = (n) => `Rs ${n}`;
  const r = { unit: "parcel", active: true, ready: true, next: null, reading: { of: 1100, read: 340 }, split: { inside: { parcels: 1100, charges: 99000, rate: 10, rebate: 11000 }, branch: { parcels: 0, charges: 0, rate: 5, rebate: 0 }, home: { parcels: 1, charges: 220, rate: 20, rebate: 20 } } };
  assert.deepEqual(sumsOf(r, rupees), ["Inside valley: 1,100 parcels at Rs 10 is Rs 11000", "NCM home: 1 parcel at Rs 20 is Rs 20"]);
  assert.equal(rowWords({ ...r, ready: false }), "Reading its parcels, 340 of 1,100 so far");
  assert.equal(rowWords({ ...r, active: false, next: { from: 500, more: 40, inside: 1, branch: 1, home: 1 } }), "40 more parcels to activate the rebate");
  assert.match(aboutOf({ problem: "Accounting could not be reached.", old_since: "2026-12-20T10:00:00+05:45" })[1], /once accounting answers/);
});

test("the Lead agent's page shows what it noted in the order it asks, and says a wrong price plainly", () => {
  assert.deepEqual(knownOf({ goods: "tea", shop: "Sample Tea", other: "x" }), [["Shop", "Sample Tea"], ["Sells", "tea"]]);
  assert.equal(resultWords({ chats: 60, right: 60, prices: 46, wrong_prices: 0 }), "60 of 60 chats went as they should, and all 46 prices match the price list.");
  assert.equal(resultWords({ chats: 60, right: 59, prices: 46, wrong_prices: 1 }), "59 of 60 chats went as they should, and 1 chat has a price that isn't the list's.");
  assert.deepEqual(MODES.map((x) => x.key), ["off", "practice", "test", "live"]);
});

test("shop scores: numbers are short, a hidden one is not a zero, and the link carries the words", () => {
  assert.deepEqual([short(950), short(9999), short(12400), short(120000), short(2_300_000), short(null)], ["950", "9,999", "12.4K", "120K", "2.3M", "not shown"]);
  const now = Date.parse("2027-01-10T00:00:00Z");
  assert.deepEqual([daysAgo("2027-01-09T23:00:00Z", now), daysAgo("2027-01-08T20:00:00Z", now), daysAgo("2026-12-01T00:00:00Z", now), daysAgo("2026-08-01T00:00:00Z", now)], ["today", "yesterday", "40 days ago", "5 months ago"]);
  assert.equal(whatsapp("9800000021", "Namaste & hajur\n"), "https://wa.me/9779800000021?text=Namaste%20%26%20hajur%0A");
  assert.equal(whatsapp(null, "x"), null);
  const p = { trouble: null, followers: 800, usual_views: null, usual_likes: 40, react: 5.2, posts: 12, posts_30: 3, last_post_at: null, comments_read: null };
  assert.equal(pageLines(p, now).find(([l]) => l === "People who react")[1], "5.2% of followers");
  assert.deepEqual(pageLines({ ...p, trouble: "Gone." }, now), [["Not read", "Gone."]]);
});

test("shop scores: bars go from the most, and nothing is read before the key and the limit", () => {
  assert.deepEqual(barsOf({ silent: { mentions: 2, shops: 1 }, late: { mentions: 9, shops: 4 } }, { late: "Late", silent: "Silent" }).map((b) => b[1]), ["Late", "Silent"]);
  const r = { key_set: false, month_limit_usd: null, free: { instagram: true }, waiting: { instagram: { numbers: 4, comments: 0 }, tiktok: { numbers: 2, comments: 0 } } };
  assert.equal(stopOf(r, "numbers", "instagram"), null);
  assert.match(stopOf(r, "numbers", "tiktok"), /key/);
  assert.match(stopOf({ ...r, key_set: true, month_limit_usd: 5 }, "comments", "tiktok"), /numbers first/);
  assert.deepEqual(readOf({ status: "done", kind: "comments", created_leads: 45 }), ["ok", "45 comments"]);
});

const AIMS = { chats: ["chat", "chats"], clicks: ["click", "clicks"] };

test("the ad check: results in words, and what a test costs before it starts", () => {
  assert.equal(gotWords({ aim: "chats", got: 1, each: 90 }, AIMS, "NPR"), "1 chat, Rs 90 each");
  assert.equal(gotWords({ aim: "chats", got: 0, each: null }, AIMS, "NPR"), "0 chats");
  assert.deepEqual([needed(1.5), needed(2)], [79, 24]);
  assert.deepEqual(costOf(100, 1000).map((x) => [x.total, x.days]), [[15800, 16], [4800, 7]]);
  assert.deepEqual(costOf(0, 1000), []);
  assert.equal(planOf({ change: "line", each: null, aDay: 100, cur: "NPR" }, AIMS), null);
  const p = planOf({ change: "picture", ad: "Momo", each: 100, aDay: 1000, cur: "NPR" }, AIMS);
  assert.match(p.text, /Ad A: "Momo" as it is now\.\nAd B: the same words, with another picture or video\. Nothing else changes\.\nMoney: Rs 500 a day each, Rs 16,000 in all\.\nTime: 16 days/);
  // With little money only a big difference can be seen, and with very little not even that.
  assert.deepEqual([planOf({ change: "line", each: 100, aDay: 300, cur: "NPR" }, AIMS).pick.times, planOf({ change: "line", each: 100, aDay: 100, cur: "NPR" }, AIMS).enough], [2, false]);
  assert.ok(cantTell({ aims: [{ aim: "chats" }], compared: false }).length === 3);
});

test("the ad check: a winner is only named when luck can't explain it", () => {
  const ad = (id, spend, got, aim = "chats") => ({ id, name: id, aim, spend, got });
  assert.equal(winnerOf(ad("a", 1000, 20), ad("b", 1000, 8), AIMS, "NPR")[0], "ok");
  assert.match(winnerOf(ad("a", 1000, 8), ad("b", 1000, 20), AIMS, "NPR")[1], /^"b" wins: Rs 50 for one chat, against Rs 125/);
  assert.match(winnerOf(ad("a", 1000, 25), ad("b", 1000, 0), AIMS, "NPR")[1], /against Rs 1,000 spent and none/);
  assert.equal(winnerOf(ad("a", 1000, 14), ad("b", 1000, 9), AIMS, "NPR")[0], "none");
  assert.equal(winnerOf(ad("a", 1000, 7), ad("b", 1000, 1), AIMS, "NPR")[0], "run");
  // Ten times the money and ten times the chats is the same ad.
  assert.equal(winnerOf(ad("a", 10000, 100), ad("b", 1000, 10), AIMS, "NPR")[0], "none");
  assert.match(winnerOf(ad("a", 1, 1), ad("b", 1, 1, "clicks"), AIMS, "NPR")[1], /different things/);
  assert.equal(winnerOf(ad("a", 1, 1), ad("a", 1, 1), AIMS, "NPR"), null);
});

test("the ad's words: every suggestion passes its own look-over, and a bad ad doesn't", () => {
  for (const about of Object.keys(ABOUT)) for (const way of Object.keys(WAYS)) for (const step of Object.keys(STEPS)) for (const lang of ["ne", "en"]) {
    const fix = lookOver(adOf(about, way, step)[lang]).filter(([t]) => t === "warn").map(([, w]) => w);
    assert.deepEqual(fix, way === "proof" ? ["Something in [brackets] still has to be filled in."] : [], `${about} ${way} ${step} ${lang}`);
  }
  const bad = lookOver("FASTEST DELIVERY SERVICE IN NEPAL!!! Guaranteed the best and cheapest").map(([, w]) => w).join(" ");
  for (const w of [/prove "fastest", "guaranteed", "best", "cheapest"/, /what to do next/, /spam/, /No price/]) assert.match(bad, w);
  assert.match(lookOver("Are you broke? Message us, Rs 100")[0][1], /personal/);
  assert.match(lookOver(`${"a".repeat(140)}\nMessage us, Rs 100`)[0][1], /140 letters/);
  assert.deepEqual([lookOver("  "), lookOver("Rs 100 delivery. Message us.")], [[], []]);
});

test("a Slack card says which address it uses and when a test can go out", () => {
  const shops = { channel: "shops", webhook_url: null, uses: "marketing" };
  assert.equal(slackState(shops, "").canTest, true);
  assert.match(slackState(shops, "").note, /saved for Marketing & Sales/);
  assert.deepEqual([slackState(shops, "#marketing-and-sales").canTest, slackState(shops, "#marketing-and-sales").warn], [false, true]);
  assert.match(slackState(shops, "#marketing-and-sales").note, /name or link doesn't work.*Leave it empty/);
  assert.equal(slackState(shops, "https://hooks.slack.com/services/x").note, "Save first, then send a test.");
  assert.match(slackState({ ...shops, uses: null }, "").note, /No Slack address is saved yet.*Marketing & Sales/);
  assert.equal(slackState({ channel: "content", webhook_url: "https://hooks.slack.com/a", uses: "own" }, "https://hooks.slack.com/a").canTest, true);
});

test("the button for vendors that aren't listed says what it does", async () => {
  const { buttonOf, stateOf, lineOf, whyOf } = await import("../../src/lib/vendorList.js");
  const r = { figures_on: true, read_at: "2027-01-02T10:00:00Z", problem: null, on: false, listed_at: null, add: [{}, {}] };
  assert.equal(buttonOf(r), "Add these 2 vendors, and new ones by themselves");
  assert.equal(buttonOf({ ...r, on: true }), "Add them (2)");
  assert.equal(buttonOf({ ...r, on: true, add: [] }), null);
  assert.equal(buttonOf({ ...r, listed_at: "x", add: [] }), "Go on");
  assert.equal(stateOf({ ...r, figures_on: false })[0], "warn");
  assert.match(stateOf(r)[1], /^Off\./);
  assert.equal(lineOf({ phone: null, month: 1, last_parcel_on: "2027-01-01" }), "No number in accounting · 1 parcel in 30 days · last on 1 Jan 2027");
  assert.match(whyOf({ why: "close", close: [{ name: "Sample" }] }), /Sample/);
});

test("a rebate says which parcels it leaves out, and why", () => {
  const r = { state: "open", ready: true, reading: { of: 10, read: 9, back: 2, missing: 1, failed: 1 } };
  assert.deepEqual(notesOf(r), ["2 parcels on the invoices came back, so they don't count.", "1 parcel of the invoices isn't in the DMS's list, so it doesn't count.",
    "1 parcel could not be read from the DMS, so it doesn't count yet. Press Read now in accounting to try again."]);
  assert.deepEqual(notesOf({ ...r, ready: false }), []);
  assert.deepEqual(notesOf({ ...r, state: "approved" }), []);
  assert.deepEqual(notesOf({ ...r, reading: { of: 10, read: 10 } }), []);
});

test("follow-ups: why a vendor is listed, which message is next, and a cost nobody typed is not nothing", () => {
  const steps = { stopped: [0, 7, 21], falling: [0, 10] };
  assert.equal(whyOf({ reason: "stopped", days: 40, ever: 1300 }), "No parcel for 40 days. 1,300 parcels in all");
  assert.equal(whyOf({ reason: "falling", month: 12, before: 60 }), "12 parcels in the last 30 days, 60 in the 30 before");
  assert.equal(nextOf({ reason: "stopped", due: { step: 2 }, had: 1 }, steps), "Message 2 of 3");
  assert.equal(nextOf({ reason: "stopped", due: null, had: 1 }, steps), "Had 1 message");
  assert.deepEqual(becameOf({ status: "read", came_back_on: "2027-01-09" }), ["ok", "Sends again"]);
  assert.deepEqual([rs(10.97), rs(1119.4)], ["Rs 10.97", "Rs 1,119"]);
  assert.deepEqual([numberOf(""), numberOf("0"), numberOf(null)], [null, 0, null]);
  assert.deepEqual(partsOf({ messages: 0, plan: null, staff: null, rebates: 5 }).map((x) => x[1]), [0, null, null, 5]);
  for (const k of ["ready", "ask", "wait", "rest", "stop", "number"]) assert.ok(STATES[k], k);
});

test("a fixed delivery rate says what comes back", () => {
  const split = { inside: { parcels: 9, charges: 1000, rate: 100, rebate: 140 }, branch: { parcels: 0, charges: 0, rate: 150, rebate: 0 }, home: { parcels: 1, charges: 220, rate: 0, rebate: 0 } };
  const r = { unit: "fixed", state: "open", ready: true, active: true, below: 2, reading: { of: 10, read: 10 }, split };
  assert.equal(rateWords("fixed", { inside: 100, branch: 100, home: 100 }), "Fixed rate Rs 100");
  assert.equal(rowWords(r), "Fixed rates: Inside valley Rs 100, NCM branch Rs 150, NCM home none");
  assert.deepEqual(sumsOf(r, (n) => `Rs ${n}`), ["Inside valley: 9 parcels, Rs 1000 charged. Above Rs 100 each: Rs 140", "NCM home: 1 parcel, Rs 220 charged. No fixed rate, so no rebate"]);
  assert.deepEqual(notesOf(r), ["2 parcels cost less than the fixed rate, so they give nothing back."]);
  const d = (from, inside, branch, home) => ({ from, inside, branch, home });
  assert.match(stepsOf([d("1", "100", "", "0")], "fixed").wrong, /fixed rates/);
  assert.match(stepsOf([d("1", "1001", "0", "0")], "fixed").wrong, /more than/);
  assert.equal(stepsOf([d("1", "100", "150", "0")], "fixed").wrong, null);
});
