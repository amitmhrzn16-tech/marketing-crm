import { useCallback, useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import { isGoing } from "../lib/vendors.js";
import { Empty, Loading, Page, Panel, Trouble, wordsOf } from "../components/ui.jsx";
import VendorPanel from "../components/vendors/VendorPanel.jsx";
import VendorRow from "../components/vendors/VendorRow.jsx";

const SHOW = [["", "All vendors"], ["waiting", "Waiting for approval"], ["incomplete", "Needs details"], ["back", "Sent back"], ["needs a person", "Needs a person"], ["kyc", "KYC due or to check"],
  ["practised", "Practice only"], ["done", "In all three"], ["before", "From before"], ["listed", "Listed from the DMS"]];

export default function Vendors() {
  const { user } = useAuth();
  const [params, setParams] = useSearchParams();
  const show = params.get("show") ?? "";
  const [q, setQ] = useState("");
  const [page, setPage] = useState(1);
  const [list, setList] = useState(null);
  const [setup, setSetup] = useState(null);
  const [open, setOpen] = useState(null);
  const [trouble, setTrouble] = useState("");

  const load = useCallback(() => api.get(`/vendors?${new URLSearchParams({ q, show, page })}`)
    .then((r) => { setList(r); setTrouble(""); }).catch((e) => setTrouble(wordsOf(e))), [q, show, page]);

  useEffect(() => { const t = setTimeout(load, q ? 250 : 0); return () => clearTimeout(t); }, [load, q]);
  useEffect(() => { api.get(`/vendors/setup${user.role === "admin" ? "?fresh=1" : ""}`).then(setSetup).catch(() => {}); }, [user.role]);
  // A link from Today opens one vendor.
  useEffect(() => { const id = params.get("open"); if (id) api.get(`/vendors/${id}`).then(setOpen).catch(() => {}); }, [params]);

  const rows = list?.data ?? [];
  const going = rows.some(isGoing);
  useEffect(() => { if (!going) return; const t = setInterval(load, 15_000); return () => clearInterval(t); }, [going, load]);

  const changed = useCallback((v) => setList((l) => l && { ...l, data: l.data.map((x) => (x.id === v.id ? v : x)) }), []);
  const close = () => { setOpen(null); if (params.has("open")) setParams(show ? { show } : {}, { replace: true }); load(); };

  return (
    <Page about="Each shop, and where it has arrived." action={<Link className="btn-main w-full sm:w-auto" to={`/${user.role}/vendors/new`}>New vendor</Link>}>
      <Trouble>{trouble}</Trouble>
      <div className="mb-4 grid gap-2.5 sm:grid-cols-[minmax(0,1fr)_240px]">
        <input type="search" aria-label="Search vendors" placeholder="Shop, owner or number" value={q} onChange={(e) => { setQ(e.target.value); setPage(1); }} className="field !mt-0" />
        <select aria-label="Show" value={show} onChange={(e) => { setPage(1); setParams(e.target.value ? { show: e.target.value } : {}); }} className="field !mt-0">
          {SHOW.map(([k, w]) => <option key={k} value={k}>{w}</option>)}
        </select>
      </div>
      <Panel>
        {!list ? <Loading /> : rows.length ? rows.map((v) => <VendorRow key={v.id} v={v} onOpen={setOpen} />)
          : <Empty>{q || show ? "No vendor fits this." : "No vendors yet. Press New vendor to add the first one."}</Empty>}
      </Panel>
      {list?.last_page > 1 && (
        <div className="flex items-center justify-between gap-3">
          <span className="soft text-sm">{list.from} to {list.to} of {list.total}</span>
          <div className="flex gap-2">
            <button className="btn" disabled={page <= 1} onClick={() => setPage(page - 1)}>Back</button>
            <button className="btn" disabled={page >= list.last_page} onClick={() => setPage(page + 1)}>Next</button>
          </div>
        </div>
      )}
      {open && <VendorPanel key={open.id} vendor={open} setup={setup} onClose={close} onChanged={changed} />}
    </Page>
  );
}
