import { factsOf, readingOf } from "../../src/lib/care.js";
import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { MENU, menuFor, placeOf } from "../../src/lib/menu.js";
import { sayFound, stateOf, stepOf, tenDigits } from "../../src/lib/vendors.js";
import { monthly, runOf, scheduleOf } from "../../src/lib/search.js";

test("every tab has a page, and every page that had a link still has one", () => {
  const app = readFileSync(new URL("../../src/App.jsx", import.meta.url), "utf8");
  const pages = [...app.matchAll(/path="(\/[a-z][^"]*)"/g)].map((m) => m[1]);
  const tabs = Object.values(MENU).flat().flatMap((x) => x.tabs.map((t) => t.to));
  for (const to of tabs) assert.ok(pages.includes(to), `${to} has no page`);
  for (const page of pages.filter((p) => !p.includes(":") && !p.endsWith("/new") && p !== "/login")) assert.ok(tabs.includes(page), `${page} has no tab`);
});

test("the admin sees every page in the side menu, in eight groups", () => {
  const menu = menuFor({ role: "admin" });
  assert.equal(menu.length, 8);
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
