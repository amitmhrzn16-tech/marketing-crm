import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import AddLeadDialog from "../components/AddLeadDialog.jsx";
import ImportLeadsDialog from "../components/ImportLeadsDialog.jsx";
import { Loading, Page, Trouble, wordsOf } from "../components/ui.jsx";

/** A converted lead is a vendor and has left the board. Dormant stands with those that said not now. */
const COLUMNS = [["new", "New"], ["contacted", "Contacted"], ["qualified", "Said yes"], ["lost", "Not now"]];
const NEXT = { new: ["contacted", "Contacted"], contacted: ["qualified", "Said yes"] };
const columnOf = (lead) => (lead.status === "dormant" ? "lost" : lead.status);

export default function Pipeline() {
  const { user } = useAuth();
  const base = `/${user.role}`;
  const [leads, setLeads] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [over, setOver] = useState(null);
  const [dialog, setDialog] = useState(null);

  const load = () => api.get("/leads?per_page=1000").then((r) => setLeads(r.data ?? [])).catch((e) => { setTrouble(wordsOf(e)); setLeads([]); });
  useEffect(() => { load(); }, []);

  async function move(lead, status) {
    if (columnOf(lead) === status) return;
    const put = (s) => setLeads((all) => all.map((l) => (l.id === lead.id ? { ...l, status: s } : l)));
    put(status); setTrouble("");
    try { await api.patch(`/leads/${lead.id}`, { status }); } catch (e) { put(lead.status); setTrouble(wordsOf(e)); }
  }

  const by = useMemo(() => Object.groupBy?.(leads ?? [], columnOf) ?? (leads ?? []).reduce((m, l) => ((m[columnOf(l)] ??= []).push(l), m), {}), [leads]);

  return (
    <Page title="Leads" about="A shop stays a lead until somebody presses Make vendor. Moving it along the board makes nothing."
      action={<div className="flex w-full gap-2.5 sm:w-auto"><button className="btn flex-1" onClick={() => setDialog("import")}>Import a file</button><button className="btn-main flex-1" onClick={() => setDialog("add")}>New lead</button></div>}>
      <Trouble>{trouble}</Trouble>
      {!leads ? <Loading /> : (
        <div className="grid snap-x snap-mandatory auto-cols-[78vw] grid-flow-col gap-3.5 overflow-x-auto pb-2 sm:auto-cols-[minmax(210px,1fr)]">
          {COLUMNS.map(([key, label]) => {
            const items = by[key] ?? [];
            return (
              <section key={key} aria-label={label} onDragOver={(e) => { e.preventDefault(); setOver(key); }} onDragLeave={() => setOver(null)}
                onDrop={(e) => { e.preventDefault(); setOver(null); const lead = leads.find((l) => l.id === Number(e.dataTransfer.getData("text/plain"))); if (lead) move(lead, key); }}
                className={"min-h-[50vh] snap-start rounded-xl p-1 " + (over === key ? "bg-brand-50 dark:bg-brand-950" : "")}>
                <h3 className="flex justify-between px-1 pb-2.5 font-semibold">{label}<span className="soft font-normal">{items.length}</span></h3>
                {items.length === 0 && <p className="soft px-1 text-sm">None here.</p>}
                <div className="space-y-2.5">
                  {items.slice(0, 100).map((l) => <Lead key={l.id} l={l} base={base} column={key} onMove={move} />)}
                  {items.length > 100 && <Link className="btn w-full" to={`${base}/leads`}>{items.length - 100} more in All leads</Link>}
                </div>
              </section>
            );
          })}
        </div>
      )}
      {dialog === "import" && <ImportLeadsDialog onClose={() => setDialog(null)} onImported={load} />}
      {dialog === "add" && <AddLeadDialog onClose={() => { setDialog(null); load(); }} onCreated={load} />}
    </Page>
  );
}

function Lead({ l, base, column, onMove }) {
  const next = NEXT[column];
  return (
    <article draggable onDragStart={(e) => { e.dataTransfer.effectAllowed = "move"; e.dataTransfer.setData("text/plain", String(l.id)); }}
      className="panel p-3.5 pb-2.5">
      <Link to={`${base}/leads/${l.id}`} className="break-words font-semibold hover:underline">{l.name}</Link>
      <p className="soft break-words text-sm">
        {[l.source?.replaceAll("_", " "), l.phone ?? (l.source_handle ? `@${String(l.source_handle).replace(/^@/, "")}` : l.email)].filter(Boolean).join(" · ")}
        {l.city && <span className="block">{l.city}</span>}
      </p>
      <div className="mt-2 flex flex-wrap justify-between gap-1">
        {column === "qualified" ? <Link className="btn-main !px-3" to={`${base}/vendors/new?lead=${l.id}`}>Make vendor</Link>
          : next ? <button className="btn !px-3" onClick={() => onMove(l, next[0])}>{next[1]}</button>
          : <button className="btn !px-3" onClick={() => onMove(l, "new")}>Open again</button>}
        {column !== "lost" && <button className="btn-quiet" onClick={() => onMove(l, "lost")}>Not now</button>}
      </div>
    </article>
  );
}
