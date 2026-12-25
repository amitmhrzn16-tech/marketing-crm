import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { MENU, menuFor, placeOf } from "../../src/lib/menu.js";
import { sayFound, stateOf, stepOf, tenDigits } from "../../src/lib/vendors.js";

test("every tab has a page, and every page that had a link still has one", () => {
  const app = readFileSync(new URL("../../src/App.jsx", import.meta.url), "utf8");
  const pages = [...app.matchAll(/path="(\/[a-z][^"]*)"/g)].map((m) => m[1]);
  const tabs = Object.values(MENU).flat().flatMap((x) => x.tabs.map((t) => t.to));
  for (const to of tabs) assert.ok(pages.includes(to), `${to} has no page`);
  for (const page of pages.filter((p) => !p.includes(":") && !p.endsWith("/new") && p !== "/login")) assert.ok(tabs.includes(page), `${page} has no tab`);
});

test("the admin has eight things in the menu", () => {
  assert.equal(menuFor({ role: "admin" }).length, 8);
});

test("a person without a permission doesn't see the tab, and the section opens on what is left", () => {
  const menu = menuFor({ role: "sales_marketing", permissions: {} });
  assert.equal(menu.find((x) => x.key === "leads").to, "/sales_marketing/leads");
  assert.deepEqual(menu.find((x) => x.key === "messages").tabs.map((t) => t.label), ["Automatic messages"]);
});

test("a page inside a tab belongs to that tab", () => {
  const menu = menuFor({ role: "admin" });
  assert.equal(placeOf(menu, "/admin/leads/7").tab.label, "All leads");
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
