import { useEffect, useState } from "react";
import { api } from "../../lib/api";
import { factsOf } from "../../lib/care.js";
import Problems from "./Problems.jsx";

/** One vendor's parcels, COD and chat problems, for its panel and its full record. Shows nothing until there is something. */
export default function CareBlock({ id, className = "space-y-3.5" }) {
  const [care, setCare] = useState(null);
  useEffect(() => { let here = true; api.get(`/vendor-care/${id}`).then((c) => here && setCare(c)).catch(() => {}); return () => { here = false; }; }, [id]);
  if (!care?.on || (!care.figures && care.problems.length === 0)) return null;

  return (
    <section className={className}>
      {care.problems.length > 0 && (
        <div>
          <h3 className="mb-2 font-semibold">Mentioned on WhatsApp</h3>
          <Problems client={id} problems={care.problems} kinds={care.kinds} onChanged={setCare} />
        </div>
      )}
      {care.figures && <Facts figures={care.figures} />}
    </section>
  );
}

export function Facts({ figures }) {
  return (
    <div>
      <h3 className="mb-2 font-semibold">Parcels and COD</h3>
      <dl className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1.5 text-[15px]">
        {factsOf(figures, true).map(([words, value, tone]) => (
          <div key={words} className="contents">
            <dt className="soft">{words}</dt>
            <dd className={"text-right " + (tone === "warn" ? "font-semibold text-amber-800 dark:text-amber-300" : tone === "strong" ? "font-semibold" : "")}>{value}</dd>
          </div>
        ))}
      </dl>
    </div>
  );
}
