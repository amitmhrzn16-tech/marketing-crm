/**
 * The menu: every page by the name people know it by, in groups. `tabs` are the pages of a group.
 * `module` is the permission a person needs, as before.
 */
const a = (to, label, module) => ({ to: `/admin${to}`, label, module });
const s = (to, label, module) => ({ to: `/sales_marketing${to}`, label, module });
const c = (to, label) => ({ to: `/content_creator${to}`, label });

export const MENU = {
  admin: [
    { key: "today", label: "Today", icon: "today", tabs: [a("", "Today"), a("/overview", "Dashboard")] },
    { key: "leads", label: "Leads", icon: "leads", tabs: [a("/pipeline", "Pipeline", "module_pipeline"), a("/leads", "Leads"), a("/lead-search", "Lead search"), a("/shop-scores", "Shop scores")] },
    { key: "vendors", label: "Vendors", icon: "vendors", tabs: [a("/vendors", "Vendors"), a("/vendor-care", "Parcels and COD"), a("/vendor-activity", "Inactive and falling"), a("/follow-ups", "Follow-ups"), a("/vendor-list", "Not listed yet"), a("/rebates", "Rebates"), a("/clients", "Clients")] },
    { key: "posts", label: "Posts and ads", icon: "posts", tabs: [a("/content", "Content review"), a("/calendar", "Content calendar"), a("/studio", "Ideas and scripts"), a("/videos", "Videos"), a("/ads", "Ads")] },
    { key: "messages", label: "Messages", icon: "messages", tabs: [
      a("/inbox", "Omni inbox", "module_messages"), a("/whatsapp", "WhatsApp", "module_whatsapp"), a("/messages", "Messages log", "module_messages"),
      a("/email-designer", "Email designer"), a("/automations", "Automations")] },
    { key: "agents", label: "Agents", icon: "agents", tabs: [a("/lead-agent", "Lead agent")] },
    { key: "field", label: "Field visits", icon: "field", tabs: [
      a("/map", "Live map"), a("/field", "Field work"), a("/field-reports", "Staff field reports"), a("/client-reports", "Client visit reports")] },
    { key: "reports", label: "Reports", icon: "reports", tabs: [
      a("/growth", "Growth"), a("/reports", "User reports", "module_reports"), a("/retention", "Retention report", "module_reports"),
      a("/targets", "Targets"), a("/expenses", "Expenses")] },
    { key: "connections", label: "Setup", icon: "connections", tabs: [a("/connections", "Connections"), a("/users", "Users"), a("/settings", "Settings")] },
  ],
  sales_marketing: [
    { key: "today", label: "Today", icon: "today", tabs: [s("", "Today")] },
    { key: "leads", label: "Leads", icon: "leads", tabs: [s("/pipeline", "Pipeline", "module_pipeline"), s("/leads", "Leads"), s("/scraper", "Lead search"), s("/shop-scores", "Shop scores")] },
    { key: "vendors", label: "Vendors", icon: "vendors", tabs: [s("/vendors", "Vendors"), s("/vendor-care", "Parcels and COD"), s("/vendor-activity", "Inactive and falling"), s("/follow-ups", "Follow-ups"), s("/clients", "Clients")] },
    { key: "messages", label: "Messages", icon: "messages", tabs: [
      s("/inbox", "Omni inbox", "module_messages"), s("/whatsapp", "WhatsApp", "module_whatsapp"), s("/messages", "Messages log", "module_messages"), s("/automations", "Automations")] },
    { key: "field", label: "Field work", icon: "field", tabs: [s("/field", "Field work")] },
    { key: "reports", label: "Expenses", icon: "reports", tabs: [s("/expenses", "Expenses")] },
    { key: "connections", label: "Settings", icon: "settings", tabs: [s("/settings", "Settings")] },
  ],
  content_creator: [
    { key: "today", label: "Dashboard", icon: "today", tabs: [c("", "Dashboard")] },
    { key: "posts", label: "Content", icon: "posts", tabs: [c("/content", "Content"), c("/calendar", "Calendar"), c("/studio", "Ideas and scripts"), c("/videos", "Videos"), c("/media", "Media vault")] },
    { key: "todos", label: "Daily to-dos", icon: "todos", tabs: [c("/todos", "Daily to-dos")] },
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

/** The section and tab a page is in: the longest address that fits, so /admin/leads/7 is in "Leads". */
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
