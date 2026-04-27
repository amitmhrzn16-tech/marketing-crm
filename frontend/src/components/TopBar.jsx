import { useLocation } from "react-router-dom";
import { useAuth } from "../context/AuthContext.jsx";
import ThemeToggle from "./ThemeToggle.jsx";
import NotificationBell from "./NotificationBell.jsx";

const TITLES = {
  "/admin":                      "Admin Dashboard",
  "/admin/targets":              "Daily Targets",
  "/admin/retention":            "Retention Report",
  "/admin/automations":          "Automations",
  "/admin/leads":                "Leads",
  "/admin/users":                "Users",
  "/admin/clients":              "Clients",
  "/admin/email-designer":       "Email Designer",
  "/admin/reports":              "User Reports",
  "/sales_marketing/clients":    "Clients",
  "/admin/pipeline":             "Pipeline",
  "/admin/inbox":                "Omni Inbox",
  "/admin/messages":             "Messages log",
  "/admin/whatsapp":             "WhatsApp",
  "/sales_marketing/inbox":      "Omni Inbox",
  "/admin/settings":             "Settings",
  "/admin/expenses":             "Expenses",
  "/admin/content":              "Content review",
  "/admin/calendar":             "Content Calendar",
  "/sales_marketing/expenses":   "Expenses",
  "/content_creator/expenses":   "Expenses",
  "/sales_marketing/pipeline":   "Pipeline",
  "/sales_marketing/messages":   "Messages",
  "/sales_marketing/whatsapp":   "WhatsApp",
  "/sales_marketing/settings":   "Settings",
  "/content_creator/settings":   "Settings",
  "/sales_marketing":            "Sales Dashboard",
  "/sales_marketing/leads":      "Leads",
  "/sales_marketing/scraper":    "OpenClaw Scraper",
  "/sales_marketing/automations":"Automations",
  "/content_creator":            "Creator Dashboard",
  "/content_creator/calendar":   "Content Calendar",
  "/content_creator/media":      "Media Vault",
  "/content_creator/todos":      "Daily Todos",
};

function titleFor(pathname) {
  if (TITLES[pathname]) return TITLES[pathname];
  const base = Object.keys(TITLES).find((k) => pathname.startsWith(k + "/"));
  return base ? TITLES[base] : "CRM";
}

export default function TopBar() {
  const { user } = useAuth();
  const { pathname } = useLocation();

  return (
    <header className="sticky top-0 z-20 flex h-14 items-center justify-between border-b border-slate-200 bg-white/80 px-6 backdrop-blur dark:border-slate-800 dark:bg-slate-950/70">
      <div>
        <h1 className="text-base font-semibold text-slate-900 dark:text-slate-100">
          {titleFor(pathname)}
        </h1>
      </div>
      <div className="flex items-center gap-3">
        {user && (
          <div className="hidden text-right text-xs leading-tight md:block">
            <div className="font-medium text-slate-700 dark:text-slate-200">{user.name}</div>
            <div className="text-slate-500 dark:text-slate-500 capitalize">{user.role.replace("_", " ")}</div>
          </div>
        )}
        <NotificationBell />
        <ThemeToggle />
      </div>
    </header>
  );
}
