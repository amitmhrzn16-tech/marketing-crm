import { Link, useLocation } from "react-router-dom";
import { useAuth } from "../context/AuthContext.jsx";
import { menuFor, placeOf } from "../lib/menu.js";
import Icon from "./Icon.jsx";

function Mark() {
  return (
    <svg width="34" height="34" viewBox="0 0 34 34" aria-hidden="true" className="shrink-0">
      <rect width="34" height="34" rx="9" className="fill-brand-600" />
      <path d="M9 12.5 17 8.5l8 4v9l-8 4-8-4zM9 12.5l8 4 8-4M17 16.5v9" fill="none" stroke="#fff" strokeWidth="1.8" strokeLinejoin="round" />
    </svg>
  );
}

function Item({ section, on, waiting }) {
  return (
    <Link
      to={section.to}
      aria-current={on ? "page" : undefined}
      className={"flex min-h-[42px] items-center gap-3 rounded-lg px-2.5 text-[15px] font-medium " +
        (on ? "bg-brand-50 text-brand-600 dark:bg-brand-400/15 dark:text-brand-300" : "hover:bg-slate-100 dark:hover:bg-slate-800")}
    >
      <Icon name={section.icon} />
      {section.label}
      {waiting > 0 && <Count n={waiting} />}
    </Link>
  );
}

const Count = ({ n, className = "ml-auto" }) => (
  <b className={`${className} rounded-full bg-amber-100 px-2 text-[13px] font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200`}>
    {n}<span className="sr-only"> need somebody</span>
  </b>
);

/** The side menu on a computer, and the same list as a drawer on a phone. */
export default function Sidebar({ open = false, onClose = () => {}, waiting = 0 }) {
  const { user, logout } = useAuth();
  const { pathname } = useLocation();
  if (!user) return null;
  const menu = menuFor(user);
  const here = placeOf(menu, pathname)?.section.key;

  return (
    <>
      <div onClick={onClose} aria-hidden="true"
        className={"fixed inset-0 z-40 bg-slate-950/60 transition-opacity lg:hidden " + (open ? "opacity-100" : "pointer-events-none opacity-0")} />
      <aside className={
        "fixed inset-y-0 left-0 z-50 flex w-72 max-w-[82vw] shrink-0 flex-col overflow-y-auto border-r border-slate-200 bg-white p-3 pt-[max(1.1rem,env(safe-area-inset-top))] transition-[transform,visibility] duration-200 dark:border-slate-800 dark:bg-slate-900 " +
        "lg:visible lg:static lg:z-auto lg:w-56 lg:max-w-none lg:translate-x-0 " + (open ? "visible translate-x-0" : "invisible -translate-x-full")}>
        <div className="mb-4 flex items-center gap-2.5 px-2.5">
          <Mark />
          <div className="font-semibold leading-tight">Packrs<span className="soft block text-[13px] font-normal">Marketing</span></div>
          <button onClick={onClose} aria-label="Close menu" className="ml-auto grid h-11 w-11 place-items-center rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 lg:hidden">
            <Icon name="close" />
          </button>
        </div>
        <nav aria-label="Main" className="space-y-0.5">
          {menu.map((x) => <Item key={x.key} section={x} on={x.key === here} waiting={x.key === "vendors" ? waiting : 0} />)}
        </nav>
        <div className="mt-auto border-t border-slate-200 px-2.5 pt-3 text-sm dark:border-slate-800">
          <div className="truncate font-medium">{user.name}</div>
          <div className="soft truncate">{user.email}</div>
          <button onClick={logout} className="btn mt-2 w-full">Sign out</button>
        </div>
      </aside>
    </>
  );
}

/** On a phone: the four a person needs most, always in reach of a thumb. */
export function BottomBar({ onMore, waiting = 0 }) {
  const { user } = useAuth();
  const { pathname } = useLocation();
  const menu = menuFor(user);
  const here = placeOf(menu, pathname)?.section.key;
  const four = menu.slice(0, 4);
  const cls = "relative flex min-h-[54px] flex-1 flex-col items-center justify-center gap-0.5 text-[13px] font-medium ";

  return (
    <nav aria-label="Main, short" className="flex border-t border-slate-200 bg-white px-1 dark:border-slate-800 dark:bg-slate-900 lg:hidden">
      {four.map((x) => (
        <Link key={x.key} to={x.to} aria-current={x.key === here ? "page" : undefined} className={cls + (x.key === here ? "text-brand-600 dark:text-brand-300" : "")}>
          <Icon name={x.icon} />{x.label}
          {x.key === "vendors" && waiting > 0 && <Count n={waiting} className="absolute left-[calc(50%+6px)] top-0.5" />}
        </Link>
      ))}
      <button onClick={onMore} className={cls + (four.some((x) => x.key === here) ? "" : "text-brand-600 dark:text-brand-300")}><Icon name="more" />More</button>
    </nav>
  );
}

/** The pages inside a section. */
export function Tabs() {
  const { user } = useAuth();
  const { pathname } = useLocation();
  const place = placeOf(menuFor(user), pathname);
  if (!place || place.section.tabs.length < 2) return null;

  return (
    <nav aria-label={place.section.label} className="flex gap-1 overflow-x-auto border-b border-slate-200 bg-white px-3 dark:border-slate-800 dark:bg-slate-900 sm:px-7">
      {place.section.tabs.map((t) => (
        <Link key={t.to} to={t.to} aria-current={t === place.tab ? "page" : undefined}
          className={"flex min-h-[44px] shrink-0 items-center border-b-2 px-2.5 text-[15px] font-medium " +
            (t === place.tab ? "border-brand-600 text-brand-600 dark:border-brand-300 dark:text-brand-300" : "border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100")}>
          {t.label}
        </Link>
      ))}
    </nav>
  );
}
