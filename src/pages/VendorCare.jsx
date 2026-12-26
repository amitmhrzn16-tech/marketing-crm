import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { readingOf, rupees } from "../lib/care.js";
import TellSupport from "../components/TellSupport.jsx";
import Icon from "../components/Icon.jsx";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";
import { Facts } from "../components/vendors/CareBlock.jsx";
import Problems from "../components/vendors/Problems.jsx";

/** Every vendor of the last month: how many parcels, what is owed, and what it complained about. */
export default function VendorCare() {
  const { user } = useAuth();
  const admin = user.role === "admin";
  const [show, setShow] = useState("");
  const [q, setQ] = useState("");
  const [page, setPage] = useState(1);
  const [r, setR] = useState(null);
  const [open, setOpen] = useState(null);
  const [trouble, setTrouble] = useState("");

  const load = useCallback(() => api.get(`/vendor-care?${new URLSearchParams({ q, show, page })}`).then((x) => { setR(x); setTrouble(""); }).catch((e) => setTrouble(wordsOf(e))), [q, show, page]);
  useEffect(() => { const t = setTimeout(load, q ? 250 : 0); return () => clearTimeout(t); }, [load, q]);

  if (!r) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  const [tone, words] = readingOf(r.state, admin);
  const off = !r.state.figures_on && !r.state.chats_on;
  const pick = (k) => { setShow(show === k ? "" : k); setPage(1); setOpen(null); };
  const tiles = [
    ["problems", r.totals.problems, "problems on WhatsApp", r.totals.problems > 0],
    r.totals.late !== null && ["late", r.totals.late, "parcels late", r.totals.late > 0],
    ["", r.totals.on_the_way, "parcels on the way"],
    r.sees_cod && ["cod", rupees(r.totals.cod_to_pay), "not marked paid in the DMS"],
    ["quiet", r.counts.quiet, "vendors quiet for 14 days", r.counts.quiet > 0],
  ].filter(Boolean);
  const names = { "": "All vendors", problems: "With a problem", late: "With late parcels", ...(r.sees_cod ? { cod: "Not marked paid in the DMS" } : {}), quiet: "Quiet for 14 days" };

  return (
    <Page about={!off && <span className={tone === "warn" ? noteCls(tone) : "soft"}>{words}</span>} action={off && admin ? <Link className="btn-main w-full sm:w-auto" to="/admin/connections">Switch it on</Link> : null}>
      <Trouble>{trouble}</Trouble>
      {off ? <Panel><Empty>{words}</Empty></Panel> : (
        <>
          <section aria-label="All vendors together" className="panel mb-5 grid grid-cols-2 sm:flex">
            {tiles.map(([k, value, label, warn]) => (
              <button key={label} type="button" disabled={!k} aria-pressed={!!k && show === k} onClick={() => pick(k)}
                className={"min-w-0 flex-1 border-b border-r border-slate-200 px-4 py-3.5 text-left last:border-r-0 disabled:cursor-default dark:border-slate-800 sm:border-b-0 sm:px-5 " +
                  (k && show === k ? "bg-sun-pale dark:bg-slate-800" : k ? "hover:bg-slate-50 dark:hover:bg-slate-800/60" : "")}>
                <b className={"block text-[1.65rem] font-semibold leading-tight tracking-tight " + (warn ? "text-amber-800 dark:text-amber-300" : "")}>{value}</b>
                <span className="soft text-sm">{label}</span>
              </button>
            ))}
          </section>

          <div className="mb-4 grid gap-2.5 sm:grid-cols-[minmax(0,1fr)_240px]">
            <input type="search" aria-label="Search vendors" placeholder="Shop or number" value={q} onChange={(e) => { setQ(e.target.value); setPage(1); }} className="field !mt-0" />
            <select aria-label="Show" value={show} onChange={(e) => { setShow(e.target.value); setPage(1); }} className="field !mt-0">
              {Object.entries(names).map(([k, w]) => <option key={k} value={k}>{w} ({r.counts[k]})</option>)}
            </select>
          </div>

          <Panel>
            {r.data.length === 0 && <Empty>{q || show ? "No vendor fits this." : "No figures yet. They come within the hour."}</Empty>}
            {r.data.map((v) => {
              const id = v.name + v.client_id;
              return <Row key={id} v={v} kinds={r.kinds} cod={r.sees_cod} tell={r.can_tell_support} open={open === id} onOpen={() => setOpen(open === id ? null : id)} base={`/${user.role}`} onChanged={load} />;
            })}
          </Panel>
          {r.last_page > 1 && (
            <div className="flex items-center justify-between gap-3">
              <span className="soft text-sm">Page {r.page} of {r.last_page}, {r.total} vendors</span>
              <div className="flex gap-2">
                <button className="btn" disabled={page <= 1} onClick={() => setPage(page - 1)}>Back</button>
                <button className="btn" disabled={page >= r.last_page} onClick={() => setPage(page + 1)}>Next</button>
              </div>
            </div>
          )}
        </>
      )}
    </Page>
  );
}

function Row({ v, kinds, cod, tell, open, onOpen, base, onChanged }) {
  const f = v.figures;
  const [telling, setTelling] = useState(false);
  return (
    <div className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
      <button type="button" aria-expanded={open} onClick={onOpen} className="flex w-full flex-wrap items-center gap-x-5 gap-y-1.5 px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/60 sm:flex-nowrap sm:px-5">
        <span className="min-w-0 flex-1 basis-[70%] sm:basis-0">
          <span className="block break-words font-semibold">{v.name}</span>
          <span className="soft block text-sm">{f ? `${f.parcels} parcels, ${f.on_the_way} on the way` : "No parcels this month"}</span>
        </span>
        <span className="order-last flex basis-full flex-wrap gap-1.5 empty:hidden sm:order-none sm:basis-auto sm:justify-end">
          {v.problems.slice(0, 2).map((p) => <State key={p.kind} tone="warn">{kinds[p.kind]}</State>)}
          {v.problems.length > 2 && <State tone="warn">{v.problems.length - 2} more</State>}
          {f?.late > 0 && <State tone="warn">{f.late} late</State>}
        </span>
        {cod && f && <span className="shrink-0 text-right sm:w-28"><b className="block font-semibold">{rupees(Math.max(0, f.cod_to_pay))}</b><span className="soft text-sm sm:hidden">to pay</span></span>}
        <span className={"soft shrink-0 transition-transform " + (open ? "rotate-180" : "")}><Icon name="fold" size={16} /></span>
      </button>
      {open && (
        <div className="grid gap-5 px-4 pb-5 pt-3 sm:grid-cols-2 sm:px-5">
          <div className="space-y-3">
            <h3 className="font-semibold">Mentioned on WhatsApp</h3>
            {v.problems.length > 0 ? <Problems client={v.client_id} vendor={v.name} problems={v.problems} kinds={kinds} onChanged={onChanged} />
              : <p className="soft">{v.client_id ? "Nothing open." : "Nothing open in its group. Not a client here yet, so its own chat isn't read."}</p>}
            <div className="flex flex-wrap gap-2.5">
              {v.client_id && <Link className="btn" to={`${base}/clients/${v.client_id}`}>Open the full record</Link>}
              {tell && <button type="button" className="btn" onClick={() => setTelling(true)}>Tell support</button>}
              {telling && <TellSupport title={v.problems[0] ? `${v.name}: ${kinds[v.problems[0].kind]}` : v.name} about={{ type: "vendor", id: v.client_id, name: v.name, phone: v.phone }} onClose={() => setTelling(false)} />}
              {v.phone && <span className="soft self-center text-[15px]">{v.phone}</span>}
            </div>
          </div>
          {f && <Facts figures={f} />}
        </div>
      )}
    </div>
  );
}
