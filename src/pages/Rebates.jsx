import { useCallback, useEffect, useId, useState } from "react";
import { api } from "../lib/api";
import { rupees } from "../lib/care.js";
import { KINDS, STATES, UNITS, aboutOf, draftOf, emptyDraft, isTyped, matches, monthName, nextWords, notesOf, rowWords, sameSteps, stepWords, stepsOf, sumsOf } from "../lib/rebates.js";
import Icon from "../components/Icon.jsx";
import { Empty, Loading, Page, Panel, State, Trouble, noteCls, wordsOf } from "../components/ui.jsx";

const when = (iso) => new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true });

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
      return true;
    } catch (e) {
      // Somebody was first: their amounts come with the answer.
      if (e.status === 409 && e.body?.setting) setB(e.body);
      setTrouble(wordsOf(e));
      return false;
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

      <Chosen book={b} can={can} onChoose={(vendor, on) => set("vendors", { vendors: [vendor], on }, on ? `Saved: ${vendor} gets a rebate, in accounting too.` : `Saved: ${vendor} gets no rebate any more, in accounting too.`)}
        onOwn={(vendor, own) => set("vendor", { vendor, own }, own ? `Saved: ${vendor} has its own rates, in accounting too.` : `Saved: ${vendor} gets the standard rates, in accounting too.`)} />
      <Amounts book={b} can={can} onSave={(amounts) => set("amounts", amounts, "Saved. Accounting works with these rates now too.")} />

      {t && t.vendors > 0 && (
        <section aria-label="The whole month" className="panel mb-5 grid grid-cols-2 sm:flex">
          {[[rupees(t.rebate), `rebate for ${t.with_rebate} of ${t.vendors} vendors`, true], [rupees(t.charges), "delivery charges"], [rupees(t.kept), "left after the rebate"], [t.parcels.toLocaleString("en-IN"), "delivered parcels"]].map(([value, label, main]) => (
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
        {rows.length === 0 && <Empty>{t?.vendors > 0 ? "No vendor fits this." : b.chosen.length === 0 ? "Add the vendors who get a rebate above, and their month shows here." : "No invoices of these vendors read for this month."}</Empty>}
        {rows.map((r) => <Row key={r.key} r={r} open={open === r.key} onOpen={() => setOpen(open === r.key ? null : r.key)} />)}
      </Panel>
      <p className="soft max-w-prose text-pretty text-sm">Approving a month and writing down that a rebate was given is done in accounting, under Vendor Rebates. The download with every parcel, customer and invoice is there too.</p>
    </Page>
  );
}

/** Which vendors get a rebate, picked by name, each with rates of its own or the standard ones. Nobody else gets one. */
function Chosen({ book, can, onChoose, onOwn }) {
  // By name: one that was just added has its rates open to be set.
  const [open, setOpen] = useState(null);
  const { unit, steps } = book.setting;
  const [q, setQ] = useState("");
  const found = matches(book.others, q);
  return (
    <Panel title="Vendors who get a rebate" aside="The same list as in accounting">
      <div className="space-y-4 px-4 py-4 sm:px-5">
        {book.chosen.length === 0 ? <p>No vendor is picked yet, so nobody gets a rebate.</p> : (
          <ul className="rounded-xl border border-slate-200 dark:border-slate-700">
            {book.chosen.map((v) => (
              <li key={v.key} className="border-t border-slate-200 px-3.5 py-2.5 first:border-t-0 dark:border-slate-700">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                  <div className="min-w-0 flex-1 basis-56">
                    <p className="break-words font-semibold">{v.vendor}</p>
                    {v.own ? stepWords(v.own).map((w) => <p key={w} className="soft text-[15px]">{w}</p>) : <p className="soft text-[15px]">Standard rates</p>}
                  </div>
                  <div className="flex items-center gap-1">
                    <button type="button" className="btn" aria-expanded={open === v.vendor} aria-label={`${v.own ? "Change" : "Set"} rates of ${v.vendor}`} disabled={!can} onClick={() => setOpen(open === v.vendor ? null : v.vendor)}>{open === v.vendor ? "Close" : v.own ? "Change rates" : "Set its own rates"}</button>
                    <button type="button" aria-label={`Take ${v.vendor} off`} disabled={!can} onClick={() => onChoose(v.vendor, false)} className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-xl hover:bg-slate-100 disabled:opacity-50 dark:hover:bg-slate-800">×</button>
                  </div>
                </div>
                {open === v.vendor && (
                  <div className="mt-3 border-t border-slate-200 pb-1.5 pt-3.5 dark:border-slate-700">
                    <AmountsForm key={JSON.stringify(v.own)} start={v.own ?? { unit, steps }} saved={v.own} save={`Save for ${v.vendor}`} can={can}
                      onSave={async (own) => { if (await onOwn(v.vendor, own)) setOpen(null); }}
                      also={v.own && <button type="button" className="btn-quiet" disabled={!can} onClick={async () => { if (await onOwn(v.vendor, null)) setOpen(null); }}>Use the standard rates</button>} />
                  </div>
                )}
              </li>
            ))}
          </ul>
        )}
        <div className="max-w-md space-y-2">
          <input type="search" aria-label="Add a vendor by name" placeholder="Type a vendor's name to add it" value={q} disabled={!can} onChange={(e) => setQ(e.target.value)} className="field !mt-0" />
          {q.trim() !== "" && (found.length === 0 ? <p className="soft">No other vendor has this in its name.</p> : (
            <ul className="rounded-xl border border-slate-200 dark:border-slate-700">
              {found.map((o) => (
                <li key={o.vendor} className="flex items-center justify-between gap-3 border-t border-slate-200 py-2 pl-3.5 pr-2 first:border-t-0 dark:border-slate-700">
                  <span className="min-w-0 break-words">{o.vendor}<span className="soft block text-sm">{o.parcels > 0 ? `${o.parcels.toLocaleString("en-IN")} parcels in ${monthName(book.month)}` : `None invoiced in ${monthName(book.month)}`}</span></span>
                  <button type="button" aria-label={`Add ${o.vendor}`} className="btn shrink-0" disabled={!can} onClick={async () => { setQ(""); if (await onChoose(o.vendor, true)) setOpen(o.vendor); }}>Add</button>
                </li>
              ))}
            </ul>
          ))}
        </div>
      </div>
    </Panel>
  );
}

/** One set of rates: the minimum for a month, a rate for each kind of delivery, and more for bigger months. */
function AmountsForm({ start, saved, save, can, also, onSave }) {
  const id = useId();
  const [unit, setUnit] = useState(start.unit);
  const [draft, setDraft] = useState(start.steps.length ? start.steps.map(draftOf) : [emptyDraft("1")]);
  const { steps, wrong } = stepsOf(draft, unit);
  const same = saved !== null && unit === saved.unit && sameSteps(steps, saved.steps);
  // Nothing typed yet is not a mistake.
  const fresh = draft.length === 1 && !isTyped(draft[0]);
  // Rs 10 back a parcel and a fixed rate of Rs 10 are far apart, so rates never move from one to the other.
  const pick = (u) => {
    setUnit(u);
    if ((u === "fixed") !== (unit === "fixed")) setDraft(u === start.unit && start.steps.length ? start.steps.map(draftOf) : draft.map((d) => emptyDraft(d.from)));
  };
  const edit = (i, d) => setDraft(draft.map((x, n) => (n === i ? { ...x, ...d } : x)));

  return (
    <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); onSave({ unit, steps }); }}>
      <div role="group" aria-label="How the rebate is worked out" className="flex flex-wrap gap-2">
        {Object.entries(UNITS).map(([u, label]) => <button key={u} type="button" aria-pressed={unit === u} disabled={!can} onClick={() => pick(u)} className={"btn " + (unit === u ? "!border-brand-600 !bg-sun-pale dark:!border-brand-300 dark:!bg-slate-800" : "")}>{label}</button>)}
      </div>
      {unit === "fixed" && <p className="soft max-w-prose text-pretty text-[15px]">What a parcel costs the vendor in the end. What it was charged above this comes back: charged Rs 120 with a fixed rate of Rs 100, Rs 20 comes back. Type 0 where there is no fixed rate.</p>}
      <div>
        <label htmlFor={id} className="font-semibold">Parcels a month to activate the rebate</label>
        <p id={`${id}-about`} className="soft max-w-prose text-pretty text-[15px]">With fewer delivered parcels in the month there is no rebate. From this number on, all of them count.</p>
        <input id={id} aria-describedby={`${id}-about`} inputMode="numeric" value={draft[0].from} disabled={!can} onChange={(e) => edit(0, { from: e.target.value })} className="field !mt-1.5 !w-32 tabular-nums" />
      </div>
      <div className="max-w-xl space-y-2">
        <div className="soft grid grid-cols-[1fr_1fr_1fr_1fr_2.5rem] items-end gap-2 text-sm"><span>Parcels a month</span>{KINDS.map(([k, name]) => <span key={k}>{name}, {unit === "percent" ? "%" : "Rs"}</span>)}</div>
        {draft.map((d, i) => (
          <div key={i} className="grid grid-cols-[1fr_1fr_1fr_1fr_2.5rem] items-center gap-2">
            {i === 0 ? <span className="tabular-nums">From {d.from.trim() || "…"}</span>
              : <input aria-label={`From this many parcels, line ${i + 1}`} inputMode="numeric" value={d.from} disabled={!can} onChange={(e) => edit(i, { from: e.target.value })} className="field !mt-0 min-w-0 !px-2.5 tabular-nums" />}
            <Rates d={d} of={`line ${i + 1}`} can={can} onEdit={(x) => edit(i, x)} />
            {i > 0 && <button type="button" aria-label={`Take out line ${i + 1}`} disabled={!can} onClick={() => setDraft(draft.filter((_, n) => n !== i))} className="inline-flex h-11 w-10 items-center justify-center rounded-lg text-xl hover:bg-slate-100 dark:hover:bg-slate-800">×</button>}
          </div>
        ))}
        {wrong && !fresh && <p role="alert" className="text-rose-700 dark:text-rose-300">{wrong}</p>}
      </div>
      <div className="flex flex-wrap gap-2.5">
        <button className="btn-main" disabled={!can || same || wrong !== null}>{save}</button>
        <button type="button" className="btn" disabled={!can || draft.length >= 8} onClick={() => setDraft([...draft, emptyDraft()])}>Add rates for bigger months</button>
        {also}
      </div>
    </form>
  );
}

/** The standard rates, for chosen vendors without their own. */
function Amounts({ book, can, onSave }) {
  const [all, setAll] = useState(false);
  const changes = all ? book.changes : book.changes.slice(0, 1);
  const { unit, steps } = book.setting;

  return (
    <Panel title="Standard rates" aside="The same rates as in accounting">
      <div className="space-y-4 px-4 py-4 sm:px-5">
        <p className="soft max-w-prose text-pretty">For the picked vendors that have no rates of their own. Only delivered parcels count.</p>
        {/* Somebody's saved rates, here or in accounting, replace what was being typed. */}
        <AmountsForm key={JSON.stringify([unit, steps])} start={{ unit, steps }} saved={{ unit, steps }} save="Save standard rates" can={can} onSave={onSave} />
      </div>
      {changes.length > 0 && (
        <div className="space-y-1.5 border-t border-slate-200 px-4 py-3.5 text-[15px] dark:border-slate-800 sm:px-5">
          {changes.map((c, i) => <p key={i} className="soft break-words"><span className="text-slate-900 dark:text-slate-100">{c.vendor_name ? `${c.vendor_name}: ` : ""}{c.now}</span>. {c.changed_by} in {c.changed_in}, {when(c.at)}. Before: {c.was}.</p>)}
          {book.changes.length > 1 && <button type="button" className="btn-quiet" onClick={() => setAll(!all)}>{all ? "Show only the last change" : "Show earlier changes"}</button>}
        </div>
      )}
    </Panel>
  );
}

/** The three amounts of one line. */
function Rates({ d, of, can, onEdit }) {
  return KINDS.map(([k, name]) => <input key={k} aria-label={`${name}, ${of}`} inputMode="decimal" value={d[k]} disabled={!can} onChange={(e) => onEdit({ [k]: e.target.value })} className="field !mt-0 min-w-0 !px-2.5 tabular-nums" />);
}

function Row({ r, open, onOpen }) {
  const [tone, words] = STATES[r.state];
  return (
    <div className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
      <button type="button" aria-expanded={open} onClick={onOpen} className="grid w-full grid-cols-[minmax(0,1fr)_auto_16px] items-center gap-x-4 px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/60 sm:px-5">
        <span className="min-w-0">
          <span className="block break-words font-semibold">{r.vendor}</span>
          <span className="soft block text-sm">{r.ready && `${r.parcels.toLocaleString("en-IN")} delivered, ${rupees(r.charges)} charges. `}{rowWords(r)}</span>
        </span>
        <span className="text-right">
          <b className="block font-semibold tabular-nums">{rupees(r.rebate)}</b>
          {r.own && <span className="soft block text-sm">its own rates</span>}
          {r.state !== "open" && <State tone={tone}>{words}</State>}
        </span>
        <span className={"soft transition-transform " + (open ? "rotate-180" : "")}><Icon name="fold" size={16} /></span>
      </button>
      {open && (
        <div className="grid gap-5 px-4 pb-5 pt-2 sm:grid-cols-2 sm:px-5">
          <div className="space-y-1.5">
            {r.ready ? sumsOf(r, rupees).map((x) => <p key={x}>{x}</p>) : <p>Accounting opens each parcel once in the DMS. The rebate shows when all of them are read.</p>}
            {r.ready && <p className="soft">{rupees(r.kept)} of the charges is left.</p>}
            {notesOf(r).map((n) => <p key={n} className="soft">{n}</p>)}
            {nextWords(r) && <p className="soft">{nextWords(r)}.</p>}
          </div>
          <p className="soft">{r.state === "open" ? `It has ${r.own ? "its own" : "the standard"} rates. They are set in the list of vendors above.` : `${r.state === "given" ? "Written down as given in accounting." : "Approved in accounting, so its amount stands."} New rates count for the months after.`}</p>
        </div>
      )}
    </div>
  );
}
