import { useLocation } from "react-router-dom";
import * as m from "motion/react-m";
import { useAuth } from "../context/AuthContext.jsx";
import { menuFor, placeOf } from "../lib/menu.js";
import { arrive } from "../lib/motion.js";
import NotificationBell from "./NotificationBell.jsx";
import ThemeToggle from "./ThemeToggle.jsx";

/** Each group of the menu has its own colour. */
const SKIES = {
  today: "#d4ebfb", leads: "#d9f0cb", vendors: "#e0d6ff", posts: "#ffd9e3", messages: "#bfe9e3", agents: "#ffdcb8", field: "#cdeafb",
  reports: "#ffe26b", connections: "#d3e2ff", todos: "#ddf3c0", newVendor: "#ddf3c0", lost: "#d6e6fa",
};

/** The top of every page: its name, in the colour of its group. */
export default function Band() {
  const { user } = useAuth();
  const { pathname } = useLocation();
  const place = placeOf(menuFor(user), pathname);
  const key = pathname.endsWith("/vendors/new") ? "newVendor" : place?.section.key ?? "lost";
  const day = new Date().toLocaleDateString("en-GB", { weekday: "long", day: "numeric", month: "long" });
  const [title, line] = key === "newVendor" ? ["New vendor", "Type the shop once."]
    : pathname === `/${user.role}` ? [`Hello, ${user.name.split(" ")[0]}`, day] : [place?.tab.label ?? "Not found", ""];

  return (
    <header key={title} className="band shrink-0" style={{ "--sky": SKIES[key] }}>
      <m.div {...arrive} className="min-w-0">
        <h1 className="display truncate">{title}</h1>
        {line && <p className="mt-1 text-[15px] sm:text-[17px]">{line}</p>}
      </m.div>
      <div className="absolute right-3 top-[max(0.75rem,env(safe-area-inset-top))] z-[3] flex items-center gap-2 sm:right-5">
        <NotificationBell />
        <ThemeToggle />
      </div>
    </header>
  );
}
