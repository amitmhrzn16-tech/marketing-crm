import { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { needsSomebody } from "../lib/vendors.js";
import ParcelSearch from "../components/ParcelSearch.jsx";
import BirthdayPanel from "../components/BirthdayPanel.jsx";
import { MyFieldPanel } from "../components/FieldAnalytics.jsx";
import { Empty, Loading, Page, Panel, Trouble, wordsOf } from "../components/ui.jsx";
import ActivityPanel from "../components/vendors/ActivityPanel.jsx";
import VendorRow from "../components/vendors/VendorRow.jsx";

/** The way from a lead to a shop that can send parcels, and what on it waits for somebody. */
export default function Today() {
  const { user } = useAuth();
  const nav = useNavigate();
  const [path, setPath] = useState(null);
  const [vendors, setVendors] = useState(null);
  const [kyc, setKyc] = useState(null);
  const [leads, setLeads] = useState([]);
  const [trouble, setTrouble] = useState("");
  const base = `/${user.role}`;

  useEffect(() => {
    Promise.all([api.get("/vendors/path"), api.get("/vendors"), api.get("/leads?status=qualified&per_page=5"), api.get("/vendors?show=kyc")])
      .then(([p, v, l, k]) => { setKyc(k); setPath(p); setVendors(v.data.filter(needsSomebody).slice(0, 8)); setLeads(l.data); })
      .catch((e) => { setTrouble(wordsOf(e)); setVendors([]); });
  }, []);

  const n = path ?? {};
  const steps = [
    [n.leads, "open leads", `${base}/leads`],
    [n.said_yes, "said yes", `${base}/leads`],
    [n.waiting, "wait for approval", `${base}/vendors?show=waiting`, n.waiting > 0, n.incomplete ? `${n.incomplete} need details` : ""],
    [n.accounting, "made in accounting", `${base}/vendors`, n.stopped > 0, n.stopped ? `${n.stopped} stopped on the way` : ""],
    [n.dms, "in the DMS, can send parcels", `${base}/vendors?show=done`],
  ];
  const nothing = vendors?.length === 0 && leads.length === 0;

  return (
    <Page title="From a lead to a working vendor" about="Type a shop once, and it goes the whole way." action={<Link className="btn-main w-full sm:w-auto" to={`${base}/vendors/new`}>New vendor</Link>}>
      <Trouble>{trouble}</Trouble>
      <section className="panel mb-5 grid p-5 sm:grid-cols-5 sm:pb-5 sm:pt-6">
        {steps.map(([count, words, to, now, more], i) => {
          const last = i === steps.length - 1;
          return (
            <Link key={words} to={to} className="group relative grid grid-cols-[56px_minmax(0,1fr)] items-baseline pb-5 pl-8 last:pb-0 sm:block sm:pb-0 sm:pl-0 sm:pr-2 sm:pt-7">
              {!last && <span aria-hidden="true" className="absolute -bottom-3 left-[7px] top-4 w-0.5 bg-slate-200 dark:bg-slate-700 sm:bottom-auto sm:left-0 sm:right-0 sm:top-[7px] sm:h-0.5 sm:w-auto" />}
              <span aria-hidden="true" className={"absolute left-0 top-2.5 h-4 w-4 rounded-full border-2 sm:top-0 " +
                (now ? "border-amber-700 bg-amber-100 dark:border-amber-400 dark:bg-amber-950" : last ? "border-emerald-600 bg-emerald-600" : "border-slate-500 bg-white dark:bg-slate-900")} />
              <b className="text-3xl font-semibold tracking-tight sm:block">{count ?? "–"}</b>
              <span className="soft text-sm group-hover:underline sm:block">{words}</span>
              {more && <span className="col-start-2 text-sm font-medium text-amber-800 dark:text-amber-300 sm:block">{more}</span>}
            </Link>
          );
        })}
      </section>

      <ParcelSearch />

      <Panel title="Needs somebody">
        {!vendors ? <Loading /> : nothing ? <Empty>All clear. Leads that said yes and vendors that stopped show here.</Empty> : (
          <>
            {vendors.map((v) => <VendorRow key={v.id} v={v} onOpen={() => nav(`${base}/vendors?open=${v.id}`)} />)}
            {leads.map((l) => (
              <div key={`l${l.id}`} className="panel-row flex-wrap sm:flex-nowrap">
                <Link to={`${base}/leads/${l.id}`} className="min-w-0 flex-1">
                  <span className="block break-words font-semibold hover:underline">{l.name}</span>
                  <span className="soft block text-sm">Said yes{l.phone ? ` · ${l.phone}` : ""}</span>
                </Link>
                <Link className="btn" to={`${base}/vendors/new?lead=${l.id}`}>Make vendor</Link>
              </div>
            ))}
          </>
        )}
      </Panel>
      {kyc?.total > 0 && (
        <Panel title="KYC, due within 7 days" aside={n.kyc_late ? `${n.kyc_late} late` : ""}>
          {kyc.data.slice(0, 6).map((v) => <VendorRow key={v.id} v={v} onOpen={() => nav(`${base}/vendors?open=${v.id}`)} />)}
          {kyc.total > 6 && <div className="panel-row"><Link className="btn-quiet" to={`${base}/vendors?show=kyc`}>See all {kyc.total}</Link></div>}
        </Panel>
      )}
      <ActivityPanel />
      <div className="space-y-5">
        {user.role === "sales_marketing" && <MyFieldPanel />}
        <BirthdayPanel />
      </div>
    </Page>
  );
}
