import { useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { useAuth } from "../context/AuthContext.jsx";
import { api } from "../lib/api";

/** Poll interval for birthday reminders (ms). */
const REFRESH_MS = 10 * 60 * 1000;

export default function NotificationBell() {
  const { user } = useAuth();
  const [open, setOpen] = useState(false);
  const [items, setItems] = useState([]);
  const ref = useRef(null);

  const dashboard = user?.role === "admin" ? "/admin" : `/${user?.role ?? ""}`;

  useEffect(() => {
    let alive = true;

    async function load() {
      // Birthdays are gated to admin / sales_marketing — other roles just
      // get an empty bell rather than an error.
      if (user?.role === "content_creator") return;
      const r = await api.get("/birthdays").catch(() => null);
      if (!alive || !r) return;

      const today = (r.today ?? []).map((b) => ({
        id: `birthday-${b.id}`,
        title: `🎂 ${b.name} has a birthday today`,
        body: b.already_greeted
          ? "Promotional SMS already sent."
          : `Send the promotional SMS${b.turning ? ` · turning ${b.turning}` : ""}.`,
        read: !!b.already_greeted,
      }));

      const soon = (r.upcoming ?? []).slice(0, 5).map((b) => ({
        id: `birthday-soon-${b.id}`,
        title: `${b.name} · birthday ${b.birthday_label}`,
        body: `In ${b.days_until} day${b.days_until === 1 ? "" : "s"}.`,
        read: true,
      }));

      setItems([...today, ...soon]);
    }

    load();
    const t = setInterval(load, REFRESH_MS);
    return () => { alive = false; clearInterval(t); };
  }, [user?.role]);

  useEffect(() => {
    if (!open) return;
    function close(e) { if (ref.current && !ref.current.contains(e.target)) setOpen(false); }
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, [open]);

  const unread = items.filter((i) => !i.read).length;

  return (
    <div ref={ref} className="relative">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        aria-label="Notifications"
        className="relative inline-flex h-9 w-9 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
      >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
          <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
          <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
        </svg>
        {unread > 0 && (
          <span className="absolute -right-0.5 -top-0.5 grid h-4 min-w-[16px] place-items-center rounded-full bg-rose-600 px-1 text-[10px] font-semibold text-white">
            {unread}
          </span>
        )}
      </button>

      {open && (
        <div className="absolute right-0 z-30 mt-2 w-80 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xl dark:border-slate-800 dark:bg-slate-900">
          <div className="border-b border-slate-200 px-4 py-2 text-sm font-medium text-slate-900 dark:border-slate-800 dark:text-slate-100">
            Notifications
          </div>
          {items.length === 0 ? (
            <div className="p-6 text-center text-sm text-slate-500 dark:text-slate-500">
              You're all caught up.
            </div>
          ) : (
            <ul className="max-h-80 divide-y divide-slate-200 overflow-y-auto dark:divide-slate-800">
              {items.map((n) => (
                <li key={n.id} className="px-4 py-3 text-sm text-slate-700 dark:text-slate-300">
                  <div className="font-medium text-slate-900 dark:text-slate-100">{n.title}</div>
                  {n.body && <div className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{n.body}</div>}
                </li>
              ))}
            </ul>
          )}
          {unread > 0 && (
            <Link
              to={dashboard}
              onClick={() => setOpen(false)}
              className="block border-t border-slate-200 px-4 py-2 text-center text-xs font-medium text-emerald-600 hover:bg-slate-50 dark:border-slate-800 dark:text-emerald-400 dark:hover:bg-slate-800/60"
            >
              Open birthday panel →
            </Link>
          )}
        </div>
      )}
    </div>
  );
}
