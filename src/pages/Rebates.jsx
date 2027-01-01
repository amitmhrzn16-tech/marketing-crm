import { useCallback, useEffect, useState } from "react";
import { api } from "../lib/api";
import { rupees } from "../lib/care.js";
import { STATES, aboutOf, draftOf, monthName, nextWords, ownOf, rateWords, stepsOf, sumWords } from "../lib/rebates.js";
import Icon from "../components/Icon.jsx";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });
const UNITS = { parcel: "Rs a parcel", percent: "% of delivery charges" };

/** Vendors' monthly rebates: accounting's month, and the amounts, which are the same ones there and here. */
export default function Rebates() {
  const [month, setMonth] = useState("");
  const [b, setB] = useState(null);
  const [trouble, setTrouble] = useState("");
  const [saved, setSaved] = useState("");
  const [busy, setBusy] = useState(false);
  const [q, setQ] = useState("");
  const [only, setOnly] = useState(false);
  const [open, setOpen] = useState(null);

  const load = useCallback(() => api.get(`/admin/rebates${month ? `?month=${month}` : ""}`).then((x) => { setB(x); setTrouble(""); }).catch((e) => setTrouble(wordsOf(e))), [month]);
  // Somebody may set it in accounting meanwhile, so it looks again when the page is come back to.
  useEffect(() => { load(); window.addEventListener("focus", load); return () => window.removeEventListener("focus", load); }, [load]);

  const set = async (path, body, words) => {
    setBusy(true); setSaved("");
    try {
      setB(await api.put(`/admin/rebates/${path}${month ? `?month=${month}` : ""}`, { version: b.setting.version, ...body }));
      setTrouble(""); setSaved(words);
    } catch (e) {
      // Somebody was first: their amounts come with the answer.
      if (e.status === 409 && e.body?.setting) setB(e.body);
      setTrouble(wordsOf(e));
    } finally { setBusy(false); }
  };

  if (!b) return <Page><Trouble>{trouble}</Trouble>{!trouble && <Loading />}</Page>;
  const [tone, words] = aboutOf(b);
  if (!b.setting) return <Page about={<span className={noteCls(tone)}>{words}</span>}><Panel><Empty>Nothing to show until accounting answers.</Empty></Panel></Page>;
  const can = !b.problem && !busy;
  const rows = (b.rows ?? []).filter((r) => (!only || r.rebate > 0) && r.vendor.toLowerCase().includes(q.trim().toLowerCase()));
  const t = b.totals;

  return (
    <Page about={<span className={tone === "warn" ? noteCls(tone) : "soft"}>{words}</span>}
      action={<select aria-label="Month" value={b.month} onChange={(e) => { setMonth(e.target.value); setOpen(null); }} className="field !mt-0 w-full sm:w-52">{b.months.map((m) => <option key={m.month} value={m.month}>{monthName(m.month)}</option>)}</select>}>
      <Trouble>{trouble}</Trouble>
      <p role="status" className={saved ? "mb-4 rounded-lg bg-emerald-100 px-4 py-3 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200" : "sr-only"}>{saved}</p>

      <Amounts key={b.setting.version} book={b} can={can} onSave={(unit, steps) => set("amounts", { unit, steps }, "Saved. Accounting works with these amounts now too.")} />

      {t && t.vendors > 0 && (
        <section aria-label="The whole month" className="panel mb-5 grid grid-cols-2 sm:flex">
          {[[rupees(t.rebate), `rebate for ${t.with_rebate} of ${t.vendors} vendors`, true], [rupees(t.charges), "delivery charges"], [rupees(t.kept), "left after the rebate"], [t.parcels.toLocaleString("en-IN"), "parcels invoiced"]].map(([value, label, main]) => (
            <div key={label} className="min-w-0 flex-1 border-slate-200 px-4 py-3.5 odd:border-r [&:nth-child(-n+2)]:border-b dark:border-slate-800 sm:border-r sm:px-5 sm:last:border-r-0 sm:[&:nth-child(-n+2)]:border-b-0">
              <b className={"block break-words text-[1.45rem] font-semibold leading-tight tracking-tight tabular-nums sm:text-[1.65rem] " + (main ? "text-brand-600 dark:text-brand-300" : "")}>{value}</b>
              <span className="soft text-sm">{label}</span>
            </div>
          ))}
        </section>
      )}

      {t && t.vendors > 0 && (
        <div className="mb-4 flex flex-wrap items-center gap-x-5 gap-y-2.5">
          <input type="search" aria-label="Search vendors" placeholder="Shop" value={q} onChange={(e) => setQ(e.target.value)} className="field !mt-0 sm:!w-80" />
          <label className="inline-flex min-h-[44px] items-center gap-2.5"><input type="checkbox" checked={only} onChange={(e) => setOnly(e.target.checked)} className="h-5 w-5 accent-brand-600" /> Only with a rebate</label>
        </div>
      )}
      <Panel title={monthName(b.month)} aside={b.rows ? `${b.rows.filter((r) => r.state !== "open").length} approved in accounting` : ""}>
        {rows.length === 0 && <Empty>{t?.vendors > 0 ? "No vendor fits this." : "No invoices read for this month."}</Empty>}
        {rows.map((r) => <Row key={r.key} r={r} open={open === r.key} onOpen={() => setOpen(open === r.key ? null : r.key)} can={can}
          onOwn={(own) => set("vendor", { vendor: r.vendor, unit: own?.unit ?? null, rate: own?.rate ?? null }, own ? `Saved: ${r.vendor} has its own amount, in accounting too.` : `Saved: ${r.vendor} follows the list again.`)} />)}
      </Panel>
      <p className="soft max-w-prose text-pretty text-sm">Approving a month and writing down that a rebate was given is done in accounting, under Vendor Rebates.</p>
    </Page>
  );
}

function Amounts({ book, can, onSave }) {
  const [unit, setUnit] = useState(book.setting.unit);
  const [draft, setDraft] = useState(book.setting.steps.length ? draftOf(book.setting.steps) : [{ from: "1", rate: "" }]);
  const [all, setAll] = useState(false);
  const { steps, wrong } = stepsOf(draft.length === 1 && draft[0].rate.trim() === "" ? [] : draft, unit);
  const same = unit === book.setting.unit && JSON.stringify(steps) === JSON.stringify(book.setting.steps.map(({ from, rate }) => ({ from, rate })));
  const edit = (i, d) => setDraft(draft.map((x, n) => (n === i ? { ...x, ...d } : x)));
  const changes = all ? book.changes : book.changes.slice(0, 1);

  return (
    <Panel title="Rebate amount" aside="The same list as in accounting">
      <form className="space-y-4 px-4 py-4 sm:px-5" onSubmit={(e) => { e.preventDefault(); onSave(unit, steps); }}>
        <p className="soft max-w-prose text-pretty">The month's number of parcels picks the line, and its amount counts for all of that month's parcels.</p>
        <div role="group" aria-label="How the rebate is worked out" className="flex flex-wrap gap-2">
          {Object.entries(UNITS).map(([u, label]) => <button key={u} type="button" aria-pressed={unit === u} disabled={!can} onClick={() => setUnit(u)} className={"btn " + (unit === u ? "!border-brand-600 !bg-sun-pale dark:!border-brand-300 dark:!bg-slate-800" : "")}>{label}</button>)}
        </div>
        <div className="max-w-md space-y-2">
          <div className="soft grid grid-cols-[1fr_1fr_2.75rem] gap-2 text-sm"><span id="r-from">From this many parcels</span><span id="r-rate">{unit === "percent" ? "Percent" : "Rupees a parcel"}</span></div>
          {draft.map((d, i) => (
            <div key={i} className="grid grid-cols-[1fr_1fr_2.75rem] items-center gap-2">
              <input aria-labelledby="r-from" inputMode="numeric" value={d.from} disabled={!can} onChange={(e) => edit(i, { from: e.target.value })} className="field !mt-0 tabular-nums" />
              <input aria-labelledby="r-rate" inputMode="decimal" value={d.rate} disabled={!can} onChange={(e) => edit(i, { rate: e.target.value })} className="field !mt-0 tabular-nums" />
              {draft.length > 1 && <button type="button" aria-label={`Take out line ${i + 1}`} disabled={!can} onClick={() => setDraft(draft.filter((_, n) => n !== i))} className="inline-flex h-11 w-11 items-center justify-center rounded-lg text-xl hover:bg-slate-100 dark:hover:bg-slate-800">×</button>}
            </div>
          ))}
          {wrong && <p role="alert" className="text-rose-700 dark:text-rose-300">{wrong}</p>}
        </div>
        <div className="flex flex-wrap gap-2.5">
          <button className="btn-main" disabled={!can || same || wrong !== null}>Save amounts</button>
          <button type="button" className="btn" disabled={!can || draft.length >= 8} onClick={() => setDraft([...draft, { from: "", rate: "" }])}>Add a line</button>
        </div>
      </form>
      {changes.length > 0 && (
        <div className="space-y-1.5 border-t border-slate-200 px-4 py-3.5 text-[15px] dark:border-slate-800 sm:px-5">
          {changes.map((c, i) => <p key={i} className="soft break-words"><span className="text-slate-900 dark:text-slate-100">{c.vendor_name ? `${c.vendor_name}: ` : ""}{c.now}</span>. {c.changed_by} in {c.changed_in}, {when(c.at)}. Before: {c.was}.</p>)}
          {book.changes.length > 1 && <button type="button" className="btn-quiet" onClick={() => setAll(!all)}>{all ? "Show only the last change" : "Show earlier changes"}</button>}
        </div>
      )}
    </Panel>
  );
}

function Row({ r, open, onOpen, can, onOwn }) {
  const [unit, setUnit] = useState(r.own?.unit ?? r.unit);
  const [rate, setRate] = useState(r.own ? String(r.own.rate) : "");
  const [tone, words] = STATES[r.state];
  const own = ownOf(rate, unit);
  return (
    <div className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
      <button type="button" aria-expanded={open} onClick={onOpen} className="grid w-full grid-cols-[minmax(0,1fr)_auto_16px] items-center gap-x-4 px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/60 sm:px-5">
        <span className="min-w-0">
          <span className="block break-words font-semibold">{r.vendor}</span>
          <span className="soft block text-sm">{r.parcels.toLocaleString("en-IN")} parcels, {rupees(r.charges)} charges, {rupees(r.average)} each</span>
        </span>
        <span className="text-right">
          <b className="block font-semibold tabular-nums">{rupees(r.rebate)}</b>
          <span className="soft block text-sm">{rateWords(r)}{r.own ? ", its own" : ""}</span>
          {r.state !== "open" && <State tone={tone}>{words}</State>}
        </span>
        <span className={"soft transition-transform " + (open ? "rotate-180" : "")}><Icon name="fold" size={16} /></span>
      </button>
      {open && (
        <div className="grid gap-5 px-4 pb-5 pt-2 sm:grid-cols-2 sm:px-5">
          <div className="space-y-1.5">
            <p>{sumWords(r, rupees)}. {rupees(r.kept)} is left.</p>
            {r.inside !== null && <p className="soft">Inside the valley {rupees(r.inside)}, outside {rupees(r.outside)}.</p>}
            {nextWords(r) && <p className="soft">{nextWords(r)}.</p>}
          </div>
          {r.state === "open" ? (
            <form className="space-y-2" onSubmit={(e) => { e.preventDefault(); onOwn(own); }}>
              <p className="font-semibold">This vendor's own amount</p>
              <p className="soft text-[15px]">{r.own ? `${rateWords(r.own)}, instead of the list.` : "It follows the list. Type an amount to give it its own, or 0 for no rebate."}</p>
              <div className="flex flex-wrap items-center gap-2">
                <input aria-label="Own amount" inputMode="decimal" value={rate} disabled={!can} onChange={(e) => setRate(e.target.value)} className="field !mt-0 !w-24 tabular-nums" />
                <select aria-label="Of what" value={unit} disabled={!can} onChange={(e) => setUnit(e.target.value)} className="field !mt-0 !w-auto">{Object.entries(UNITS).map(([u, w]) => <option key={u} value={u}>{w}</option>)}</select>
                <button className="btn" disabled={!can || !own}>Save</button>
                {r.own && <button type="button" className="btn-quiet" disabled={!can} onClick={() => onOwn(null)}>Follow the list</button>}
              </div>
            </form>
          ) : <p className="soft">{r.state === "given" ? "Written down as given in accounting." : "Approved in accounting, so its amount stands."} A new amount counts for the months after.</p>}
        </div>
      )}
    </div>
  );
}
