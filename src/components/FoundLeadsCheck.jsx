import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";

const BUTTON = "rounded-md bg-press px-3 py-1.5 text-sm font-medium text-onpress hover:bg-press-over disabled:opacity-60";

/** What is wrong with shops brought in before, and a button for what can be put right. */
export default function FoundLeadsCheck({ onClose, onFixed }) {
  const [d, setD] = useState(null);
  const [busy, setBusy] = useState(false);
  const [said, setSaid] = useState("");
  const [err, setErr] = useState("");

  useEffect(() => { api.get("/leads/found/check").then(setD).catch((e) => setErr(e.message)); }, []);

  async function fix(body, words) {
    setBusy(true); setErr(""); setSaid("");
    try {
      const r = await api.post("/leads/found/check", body);
      setD(r); setSaid(`${r.done} ${words}`); onFixed();
    } catch (e) { setErr(e.message); }
    finally { setBusy(false); }
  }

  const clean = d && !d.vendors.length && !d.maybe.length && !d.twins.length && !d.unnamed.length && !d.no_importer;
  return (
    <section className="space-y-3 rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-900/40 dark:text-slate-300">
      <div className="flex items-start justify-between gap-3">
        <div>
          <h2 className="font-semibold text-slate-900 dark:text-slate-100">Check found leads</h2>
          <p className="text-xs text-slate-500">New shops we found that nobody works on yet. Nothing is deleted and no message is sent.</p>
        </div>
        <button type="button" onClick={onClose} className="text-brand-600 dark:text-brand-400">Close</button>
      </div>
      {err && <p role="alert" className="text-rose-600 dark:text-rose-400">{err}</p>}
      {said && <p role="status" className="text-emerald-700 dark:text-emerald-400">{said}</p>}
      {!d && !err && <p>Checking…</p>}
      {clean && <p>Nothing to put right.</p>}
      {d && (
        <>
          <Group title="vendors already" rows={d.vendors} words={(r) => `same ${r.by} as ${r.vendor}`}>
            <button type="button" disabled={busy} className={BUTTON} onClick={() => fix({ what: "vendors", ids: d.vendors.map((r) => r.id) }, "set aside as dormant.")}>Set {d.vendors.length} aside as dormant</button>
          </Group>
          <Group title="with only a vendor's name: look at each" rows={d.maybe} words={(r) => `same name as ${r.vendor}`} />
          <Group title="here twice, by website" rows={d.twins} words={(r) => `same website as ${r.of.name}`} />
          <Group title="without a proper name" rows={d.unnamed} words={(r) => `${r.phone ?? "no number"}. Importing the file again fills the name in`} />
          {d.no_importer > 0 && (
            <div className="flex flex-wrap items-center gap-3">
              <span><strong>{d.no_importer}</strong> imported with nobody under “Created by”</span>
              <button type="button" disabled={busy} className={BUTTON} onClick={() => fix({ what: "importer" }, "now show you as who created them.")}>Put my name on them</button>
            </div>
          )}
        </>
      )}
    </section>
  );
}

function Group({ title, rows, words, children }) {
  if (!rows.length) return null;
  return (
    <div className="space-y-2">
      <details>
        <summary className="cursor-pointer"><strong>{rows.length}</strong> {title}</summary>
        <ul className="ml-5 mt-1 max-h-56 list-disc overflow-y-auto">
          {rows.map((r) => <li key={r.id}><Link to={`../leads/${r.id}`} relative="path" className="text-brand-600 dark:text-brand-400">{r.name}</Link>: {words(r)}</li>)}
        </ul>
      </details>
      {children}
    </div>
  );
}
