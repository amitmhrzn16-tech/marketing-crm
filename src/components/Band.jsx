import { useLocation } from "react-router-dom";
import * as m from "motion/react-m";
import { useAuth } from "../context/AuthContext.jsx";
import { menuFor, placeOf } from "../lib/menu.js";
import { arrive } from "../lib/motion.js";
import { SCENES } from "../lib/scenes.js";
import NotificationBell from "./NotificationBell.jsx";
import Scene from "./Scene.jsx";
import ThemeToggle from "./ThemeToggle.jsx";

/** The top of every page: its name, in the colour and scene of its group. Today's and New vendor's are tall and play by themselves. */
export default function Band() {
  const { user } = useAuth();
  const { pathname } = useLocation();
  const place = placeOf(menuFor(user), pathname);
  const key = pathname.endsWith("/vendors/new") ? "newVendor" : place?.section.key ?? "lost";
  const scene = SCENES[key];
  const day = new Date().toLocaleDateString("en-GB", { weekday: "long", day: "numeric", month: "long" });
  const [title, line] = key === "newVendor" ? ["New vendor", "Type the shop once. The box packs itself."]
    : pathname === `/${user.role}` ? [`Hello, ${user.name.split(" ")[0]}`, day] : [place?.tab.label ?? "Not found", ""];

  return (
    <header key={title} className={`band shrink-0 ${line ? "band-tall" : title.length > 12 ? "band-long" : ""}`} style={{ "--sky": scene.sky, "--drop": `${scene.drop}px` }}>
      <Scene scene={scene} plays={!!line} />
      <m.div {...arrive} className="relative z-[2] min-w-0">
        <h1 className="display truncate">{title}</h1>
        {line && <p className="mt-1.5 max-w-[15rem] text-[17px] sm:max-w-none sm:text-lg">{line}</p>}
      </m.div>
      <div className="absolute right-3 top-[max(0.75rem,env(safe-area-inset-top))] z-[3] flex items-center gap-2 sm:right-5">
        <NotificationBell />
        <ThemeToggle />
      </div>
    </header>
  );
}
