/**
 * The menu: eight things for an admin instead of twenty-one links. A page that
 * was there keeps its address and is a tab inside its section.
 * `module` is the permission a person needs, as before.
 */
const a = (to, label, module) => ({ to: `/admin${to}`, label, module });
const s = (to, label, module) => ({ to: `/sales_marketing${to}`, label, module });
const c = (to, label) => ({ to: `/content_creator${to}`, label });

export const MENU = {
  admin: [
    { key: "today", label: "Today", icon: "today", tabs: [a("", "Today")] },
    { key: "leads", label: "Leads", icon: "leads", tabs: [a("/pipeline", "Board", "module_pipeline"), a("/leads", "All leads")] },
    { key: "vendors", label: "Vendors", icon: "vendors", tabs: [a("/vendors", "Vendors"), a("/clients", "Client records")] },
    { key: "posts", label: "Posts", icon: "posts", tabs: [a("/content", "To review"), a("/calendar", "Calendar")] },
    { key: "messages", label: "Messages", icon: "messages", tabs: [
      a("/inbox", "Inbox", "module_messages"), a("/whatsapp", "WhatsApp", "module_whatsapp"), a("/messages", "Sent", "module_messages"),
      a("/email-designer", "Email designs"), a("/automations", "Automatic messages")] },
    { key: "field", label: "Field visits", icon: "field", tabs: [
      a("/map", "Who is out"), a("/field", "My visits"), a("/field-reports", "By staff"), a("/client-reports", "By shop")] },
    { key: "reports", label: "Reports", icon: "reports", tabs: [
      a("/growth", "Growth"), a("/overview", "Overview"), a("/reports", "By person", "module_reports"), a("/retention", "Cost per lead", "module_reports"),
      a("/targets", "Targets"), a("/expenses", "Expenses")] },
    { key: "connections", label: "Connections", icon: "connections", tabs: [a("/connections", "Connections"), a("/users", "People"), a("/settings", "Settings")] },
  ],
  sales_marketing: [
    { key: "today", label: "Today", icon: "today", tabs: [s("", "Today")] },
    { key: "leads", label: "Leads", icon: "leads", tabs: [s("/pipeline", "Board", "module_pipeline"), s("/leads", "All leads"), s("/scraper", "Find shops")] },
    { key: "vendors", label: "Vendors", icon: "vendors", tabs: [s("/vendors", "Vendors"), s("/clients", "Client records")] },
    { key: "messages", label: "Messages", icon: "messages", tabs: [
      s("/inbox", "Inbox", "module_messages"), s("/whatsapp", "WhatsApp", "module_whatsapp"), s("/messages", "Sent", "module_messages"), s("/automations", "Automatic messages")] },
    { key: "field", label: "Field visits", icon: "field", tabs: [s("/field", "My visits")] },
    { key: "reports", label: "Expenses", icon: "reports", tabs: [s("/expenses", "Expenses")] },
    { key: "connections", label: "Settings", icon: "settings", tabs: [s("/settings", "Settings")] },
  ],
  content_creator: [
    { key: "today", label: "Today", icon: "today", tabs: [c("", "Today")] },
    { key: "posts", label: "Posts", icon: "posts", tabs: [c("/content", "My posts"), c("/calendar", "Calendar"), c("/media", "Pictures and videos")] },
    { key: "todos", label: "To do", icon: "todos", tabs: [c("/todos", "To do")] },
    { key: "reports", label: "Expenses", icon: "reports", tabs: [c("/expenses", "Expenses")] },
    { key: "connections", label: "Settings", icon: "settings", tabs: [c("/settings", "Settings")] },
  ],
};

/** What this person sees. A section with nothing left in it is gone. */
export function menuFor(user) {
  const may = (t) => !t.module || user.role === "admin" || user.permissions?.[t.module] === true;
  return (MENU[user.role] ?? [])
    .map((section) => ({ ...section, tabs: section.tabs.filter(may) }))
    .filter((section) => section.tabs.length > 0)
    .map((section) => ({ ...section, to: section.tabs[0].to }));
}

/** The section and tab a page is in: the longest address that fits, so /admin/leads/7 is in "All leads". */
export function placeOf(menu, pathname) {
  let best = null;
  for (const section of menu) {
    for (const tab of section.tabs) {
      const fits = pathname === tab.to || (tab.to.split("/").length > 2 && pathname.startsWith(`${tab.to}/`));
      if (fits && (!best || tab.to.length > best.tab.to.length)) best = { section, tab };
    }
  }
  return best;
}
