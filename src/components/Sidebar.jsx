import { NavLink } from "react-router-dom";
import { useAuth } from "../context/AuthContext.jsx";

function svg(path) {
  return function Icon() {
    return (
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
        {path}
      </svg>
    );
  };
}
const IconHome     = svg(<><path d="M3 10.5 12 3l9 7.5" /><path d="M5 9.5V21h14V9.5" /></>);
const IconTarget   = svg(<><circle cx="12" cy="12" r="9" /><circle cx="12" cy="12" r="5" /><circle cx="12" cy="12" r="1" /></>);
const IconReport   = svg(<><path d="M4 4h12l4 4v12H4z" /><path d="M8 12h8M8 16h5M8 8h4" /></>);
const IconBolt     = svg(<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2" />);
const IconUsers    = svg(<><circle cx="9" cy="8" r="4" /><path d="M1 21c0-4 4-7 8-7s8 3 8 7" /><circle cx="17" cy="7" r="3" /><path d="M22 21c0-3-2-5-5-5" /></>);
const IconSearch   = svg(<><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></>);
const IconCalendar = svg(<><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></>);
const IconCheck    = svg(<><path d="M20 6 9 17l-5-5" /></>);
const IconImage    = svg(<><rect x="3" y="3" width="18" height="18" rx="2" /><circle cx="9" cy="9" r="2" /><path d="m21 15-5-5L5 21" /></>);
const IconPipeline = svg(<><path d="M3 4h18l-7 8v7l-4 2v-9z" /></>);
const IconChat     = svg(<><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" /></>);
const IconInbox    = svg(<><path d="M22 12h-6l-2 3h-4l-2-3H2" /><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z" /></>);
const IconMapPin   = svg(<><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z" /><circle cx="12" cy="10" r="3" /></>);
const IconSettings = svg(<><circle cx="12" cy="12" r="3" /><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.01a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.01a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" /></>);

const LINKS = {
  admin: [
    { to: "/admin",              label: "Dashboard",        icon: IconHome },
    { to: "/admin/clients",      label: "Clients",          icon: IconUsers },
    { to: "/admin/leads",        label: "Leads (marketing)",icon: IconUsers },
    { to: "/admin/pipeline",     label: "Pipeline",         icon: IconPipeline,  module: "module_pipeline" },
    { to: "/admin/inbox",        label: "Omni Inbox",       icon: IconInbox,     module: "module_messages" },
    { to: "/admin/messages",     label: "Messages log",     icon: IconInbox,     module: "module_messages" },
    { to: "/admin/whatsapp",     label: "WhatsApp",         icon: IconChat,      module: "module_whatsapp" },
    { to: "/admin/automations",  label: "Automations",      icon: IconBolt },
    { to: "/admin/users",        label: "Users",            icon: IconUsers },
    { to: "/admin/targets",      label: "Targets",          icon: IconTarget },
    { to: "/admin/email-designer", label: "Email Designer", icon: IconBolt },
    { to: "/admin/map",             label: "Live Map",        icon: IconMapPin },
    { to: "/admin/field-reports",   label: "Staff Field Reports",  icon: IconMapPin },
    { to: "/admin/client-reports",  label: "Client Visit Reports", icon: IconReport },
    { to: "/admin/field",           label: "Field Work",      icon: IconMapPin },
    { to: "/admin/reports",      label: "User Reports",     icon: IconReport,    module: "module_reports" },
    { to: "/admin/retention",    label: "Retention Report", icon: IconReport,    module: "module_reports" },
    { to: "/admin/expenses",     label: "Expenses",         icon: IconReport },
    { to: "/admin/content",      label: "Content review",   icon: IconCalendar },
    { to: "/admin/calendar",     label: "Content Calendar", icon: IconCalendar },
    { to: "/admin/settings",     label: "Settings",         icon: IconSettings },
  ],
  sales_marketing: [
    { to: "/sales_marketing",             label: "Dashboard",        icon: IconHome },
    { to: "/sales_marketing/field",       label: "Field Work",       icon: IconMapPin },
    { to: "/sales_marketing/clients",     label: "Clients",          icon: IconUsers },
    { to: "/sales_marketing/leads",       label: "Leads (marketing)",icon: IconUsers },
    { to: "/sales_marketing/pipeline",    label: "Pipeline",         icon: IconPipeline, module: "module_pipeline" },
    { to: "/sales_marketing/inbox",       label: "Omni Inbox",       icon: IconInbox,    module: "module_messages" },
    { to: "/sales_marketing/messages",    label: "Messages log",     icon: IconInbox,    module: "module_messages" },
    { to: "/sales_marketing/whatsapp",    label: "WhatsApp",         icon: IconChat,     module: "module_whatsapp" },
    { to: "/sales_marketing/scraper",     label: "OpenClaw Scraper", icon: IconSearch },
    { to: "/sales_marketing/automations", label: "Automations",      icon: IconBolt },
    { to: "/sales_marketing/expenses",    label: "Expenses",         icon: IconReport },
    { to: "/sales_marketing/settings",    label: "Settings",         icon: IconSettings },
  ],
  content_creator: [
    { to: "/content_creator",          label: "Dashboard",   icon: IconHome },
    { to: "/content_creator/content",  label: "Content",     icon: IconImage },
    { to: "/content_creator/calendar", label: "Calendar",    icon: IconCalendar },
    { to: "/content_creator/todos",    label: "Daily Todos", icon: IconCheck },
    { to: "/content_creator/media",    label: "Media Vault", icon: IconImage },
    { to: "/content_creator/expenses", label: "Expenses",    icon: IconReport },
    { to: "/content_creator/settings", label: "Settings",    icon: IconSettings },
  ],
};

export default function Sidebar({ open = false, onClose = () => {} }) {
  const { user, logout } = useAuth();
  if (!user) return null;

  const isAdmin = user.role === "admin";
  const perms = user.permissions ?? {};
  const links = (LINKS[user.role] ?? []).filter(
    (l) => !l.module || isAdmin || perms[l.module] === true
  );

  return (
    <>
      {/* Mobile backdrop */}
      <div
        onClick={onClose}
        className={
          "fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-sm transition-opacity lg:hidden " +
          (open ? "opacity-100" : "pointer-events-none opacity-0")
        }
        aria-hidden="true"
      />
      <aside
        className={
          "fixed inset-y-0 left-0 z-50 flex w-72 max-w-[82vw] shrink-0 flex-col border-r border-slate-800 bg-slate-900 p-4 pt-[max(1rem,env(safe-area-inset-top))] text-slate-300 transition-transform duration-200 ease-out " +
          "lg:static lg:z-auto lg:w-64 lg:max-w-none lg:translate-x-0 lg:pt-4 " +
          (open ? "translate-x-0" : "-translate-x-full lg:translate-x-0")
        }
      >
        {/* Mobile close button */}
        <button
          onClick={onClose}
          className="absolute right-3 top-3 grid h-8 w-8 place-items-center rounded-md text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden"
          aria-label="Close menu"
        >
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M18 6 6 18M6 6l12 12" /></svg>
        </button>
      <div className="mb-6 flex items-center gap-3 px-2">
        <div className="grid h-9 w-9 place-items-center rounded-lg bg-emerald-600 text-white">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18" /><polyline points="17 6 23 6 23 12" /></svg>
        </div>
        <div>
          <div className="text-sm font-bold tracking-tight text-white">PACKRS COURIER</div>
          <div className="text-[11px] text-slate-400">Marketing & Sales Dept</div>
        </div>
      </div>

      <nav className="flex-1 space-y-1">
        {links.map(({ to, label, icon: Icon }) => (
          <NavLink
            key={to}
            to={to}
            end
            className={({ isActive }) =>
              "flex items-center gap-2.5 rounded-md px-3 py-2 text-sm transition-colors " +
              (isActive
                ? "bg-emerald-600/20 text-emerald-200 border border-emerald-700/40"
                : "text-slate-300 hover:bg-slate-800 hover:text-white")
            }
          >
            <Icon />
            <span>{label}</span>
          </NavLink>
        ))}
      </nav>

      <div className="mt-4 border-t border-slate-800 pt-4 text-xs">
        <div className="truncate font-medium text-slate-200">{user.name}</div>
        <div className="truncate text-slate-500">{user.email}</div>
        <button
          onClick={logout}
          className="mt-2 w-full rounded-md bg-slate-800 py-1.5 text-slate-200 hover:bg-slate-700"
        >
          Sign out
        </button>
      </div>
      </aside>
    </>
  );
}
