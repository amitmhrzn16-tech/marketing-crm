import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";
import { Empty, Loading, Page, Panel, Trouble, wordsOf } from "../components/ui.jsx";

const month = (m) => new Date(`${m}-01T00:00`).toLocaleDateString("en-GB", { month: "long" });

/** Money that came in, and never in the same figure, money somebody hopes for. */
export default function Growth() {
  const [r, setR] = useState(null);
  const [trouble, setTrouble] = useState("");
  useEffect(() => { api.get("/admin/reports/growth").then(setR).catch((e) => setTrouble(wordsOf(e))); }, []);

  if (!r) return <Page title="Growth"><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  const most = Math.max(1, ...r.sources.map((s) => s.leads));

  return (
    <Page title="Growth" about="What marketing brought in, in the last three months.">
      <div className="grid items-start gap-x-5 lg:grid-cols-2">
        <Panel title="Earned" aside="COD commission, from accounting">
          <table className="w-full text-[15px]">
            <tbody>
              {r.earned.map((m) => (
                <tr key={m.month} className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
                  <th scope="row" className="px-5 py-3 text-left font-normal">{month(m.month)}</th>
                  <td className="soft px-2 py-3 text-right text-sm">{m.cashouts} cash-outs</td>
                  <td className="px-5 py-3 text-right font-semibold">{fmtNpr(m.commission)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <p className="soft border-t border-slate-200 px-5 py-3 text-sm dark:border-slate-800">Hoped for, as typed on the client records: {fmtNpr(r.hoped.expected)}. It isn't counted as earned.</p>
        </Panel>
        <Panel title="Where vendors come from" aside="Leads, and how many became vendors">
          {r.sources.length === 0 && <Empty>No leads in these months.</Empty>}
          {r.sources.map((s) => (
            <div key={s.source} className="grid grid-cols-[92px_minmax(0,1fr)_84px] items-center gap-3 px-5 py-2.5 text-sm">
              <span className="truncate capitalize">{s.source.replaceAll("_", " ")}</span>
              <span aria-hidden="true" className="relative h-3 rounded bg-brand-200 dark:bg-brand-900" style={{ width: `${(s.leads / most) * 100}%` }}>
                <span className="absolute inset-y-0 left-0 rounded bg-brand-600 dark:bg-brand-400" style={{ width: `${(s.vendors / s.leads) * 100}%` }} />
              </span>
              <span className="soft text-right">{s.vendors} of {s.leads}</span>
            </div>
          ))}
        </Panel>
      </div>
    </Page>
  );
}
