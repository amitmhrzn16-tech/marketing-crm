import { useLocation } from "react-router-dom";
import { useAuth } from "../context/AuthContext.jsx";
import { menuFor, placeOf } from "../lib/menu.js";
import ThemeToggle from "./ThemeToggle.jsx";
import NotificationBell from "./NotificationBell.jsx";

export default function TopBar() {
  const { user } = useAuth();
  const { pathname } = useLocation();

  return (
    <header className="z-20 flex min-h-[52px] items-center justify-between gap-2 border-b border-slate-200 bg-white px-4 pt-[env(safe-area-inset-top)] dark:border-slate-800 dark:bg-slate-900 sm:px-8">
      <h1 className="truncate font-semibold">{placeOf(menuFor(user), pathname)?.section.label ?? "Packrs marketing"}</h1>
      <div className="flex items-center gap-3">
        <NotificationBell />
        <ThemeToggle />
      </div>
    </header>
  );
}
