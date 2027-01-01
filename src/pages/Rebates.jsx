import { useCallback, useEffect, useState } from "react";
import { api } from "../lib/api";
import { rupees } from "../lib/care.js";
import { KINDS, STATES, aboutOf, draftOf, emptyDraft, isTyped, matches, monthName, nextWords, ownOf, ownWords, rowWords, sameSteps, stepsOf, sumsOf } from "../lib/rebates.js";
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

      <Chosen book={b} can={can} onChoose={(vendor, on) => set("vendors", { vendors: [vendor], on }, on ? `Saved: ${vendor} gets a rebate, in accounting too.` : `Saved: ${vendor} gets no rebate any more, in accounting too.`)} />
      <Amounts key={b.setting.version} book={b} can={can} onSave={(unit, steps) => set("amounts", { unit, steps }, "Saved. Accounting works with these amounts now too.")} />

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
        {rows.map((r) => <Row key={r.key} r={r} open={open === r.key} onOpen={() => setOpen(open === r.key ? null : r.key)} can={can}
          onOwn={(own) => set("vendor", { vendor: r.vendor, own }, own ? `Saved: ${r.vendor} has its own amounts, in accounting too.` : `Saved: ${r.vendor} gets the amounts of the others again.`)} />)}
      </Panel>
      <p className="soft max-w-prose text-pretty text-sm">Approving a month and writing down that a rebate was given is done in accounting, under Vendor Rebates. The download with every parcel, customer and invoice is there too.</p>
    </Page>
  );
}

/** Which vendors get a rebate, picked by name. Nobody else gets one. */
function Chosen({ book, can, onChoose }) {
  const [q, setQ] = useState("");
  const found = matches(book.others, q);
  return (
    <Panel title="Vendors who get a rebate" aside="The same list as in accounting">
      <div className="space-y-4 px-4 py-4 sm:px-5">
        {book.chosen.length === 0 ? <p>No vendor is picked yet, so nobody gets a rebate.</p> : (
          <ul className="flex flex-wrap gap-2">
            {book.chosen.map((v) => (
              <li key={v.key} className="flex min-w-0 items-center rounded-xl border border-slate-200 pl-3.5 dark:border-slate-700">
                <span className="min-w-0 break-words font-semibold">{v.vendor}{v.own && <span className="soft font-normal">, {ownWords(v.own)}</span>}</span>
                <button type="button" aria-label={`Take ${v.vendor} off`} disabled={!can} onClick={() => onChoose(v.vendor, false)} className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-xl hover:bg-slate-100 disabled:opacity-50 dark:hover:bg-slate-800">×</button>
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
                  <button type="button" aria-label={`Add ${o.vendor}`} className="btn shrink-0" disabled={!can} onClick={() => { setQ(""); onChoose(o.vendor, true); }}>Add</button>
                </li>
              ))}
            </ul>
          ))}
        </div>
      </div>
    </Panel>
  );
}

function Amounts({ book, can, onSave }) {
  const [unit, setUnit] = useState(book.setting.unit);
  const [draft, setDraft] = useState(book.setting.steps.length ? book.setting.steps.map(draftOf) : [emptyDraft("1")]);
  const [all, setAll] = useState(false);
  const { steps, wrong } = stepsOf(draft, unit);
  const same = unit === book.setting.unit && sameSteps(steps, book.setting.steps);
  // Nothing typed yet is not a mistake.
  const fresh = draft.length === 1 && !isTyped(draft[0]);
  const edit = (i, d) => setDraft(draft.map((x, n) => (n === i ? { ...x, ...d } : x)));
  const changes = all ? book.changes : book.changes.slice(0, 1);

  return (
    <Panel title="Rebate amount" aside="The same list as in accounting">
      <form className="space-y-4 px-4 py-4 sm:px-5" onSubmit={(e) => { e.preventDefault(); onSave(unit, steps); }}>
        <p className="soft max-w-prose text-pretty">One amount for each kind of delivery, for delivered parcels only.</p>
        <div role="group" aria-label="How the rebate is worked out" className="flex flex-wrap gap-2">
          {Object.entries(UNITS).map(([u, label]) => <button key={u} type="button" aria-pressed={unit === u} disabled={!can} onClick={() => setUnit(u)} className={"btn " + (unit === u ? "!border-brand-600 !bg-sun-pale dark:!border-brand-300 dark:!bg-slate-800" : "")}>{label}</button>)}
        </div>
        <div>
          <label htmlFor="r-minimum" className="font-semibold">Parcels a month to activate the rebate</label>
          <p id="r-minimum-about" className="soft max-w-prose text-pretty text-[15px]">With fewer delivered parcels in the month, a vendor gets no rebate. From this number on, all of its parcels count.</p>
          <input id="r-minimum" aria-describedby="r-minimum-about" inputMode="numeric" value={draft[0].from} disabled={!can} onChange={(e) => edit(0, { from: e.target.value })} className="field !mt-1.5 !w-32 tabular-nums" />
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
          <button className="btn-main" disabled={!can || same || wrong !== null}>Save amounts</button>
          <button type="button" className="btn" disabled={!can || draft.length >= 8} onClick={() => setDraft([...draft, emptyDraft()])}>Add amounts for bigger months</button>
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

/** The three amounts of one line. */
function Rates({ d, of, can, onEdit }) {
  return KINDS.map(([k, name]) => <input key={k} aria-label={`${name}, ${of}`} inputMode="decimal" value={d[k]} disabled={!can} onChange={(e) => onEdit({ [k]: e.target.value })} className="field !mt-0 min-w-0 !px-2.5 tabular-nums" />);
}

function Row({ r, open, onOpen, can, onOwn }) {
  const [unit, setUnit] = useState(r.own?.unit ?? r.unit);
  const [draft, setDraft] = useState(r.own ? draftOf(r.own) : emptyDraft());
  const [tone, words] = STATES[r.state];
  const { own, wrong } = ownOf(draft, unit);
  const edit = (d) => setDraft({ ...draft, ...d });
  return (
    <div className="border-t border-slate-200 first:border-t-0 dark:border-slate-800">
      <button type="button" aria-expanded={open} onClick={onOpen} className="grid w-full grid-cols-[minmax(0,1fr)_auto_16px] items-center gap-x-4 px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/60 sm:px-5">
        <span className="min-w-0">
          <span className="block break-words font-semibold">{r.vendor}</span>
          <span className="soft block text-sm">{r.ready && `${r.parcels.toLocaleString("en-IN")} delivered, ${rupees(r.charges)} charges. `}{rowWords(r)}</span>
        </span>
        <span className="text-right">
          <b className="block font-semibold tabular-nums">{rupees(r.rebate)}</b>
          {r.own && <span className="soft block text-sm">its own amounts</span>}
          {r.state !== "open" && <State tone={tone}>{words}</State>}
        </span>
        <span className={"soft transition-transform " + (open ? "rotate-180" : "")}><Icon name="fold" size={16} /></span>
      </button>
      {open && (
        <div className="grid gap-5 px-4 pb-5 pt-2 sm:grid-cols-2 sm:px-5">
          <div className="space-y-1.5">
            {r.ready ? sumsOf(r, rupees).map((x) => <p key={x}>{x}</p>) : <p>Accounting opens each parcel once in the DMS. The rebate shows when all of them are read.</p>}
            {r.ready && <p className="soft">{rupees(r.kept)} of the charges is left.</p>}
            {r.ready && r.reading.back > 0 && r.state === "open" && <p className="soft">{r.reading.back} on the invoices came back and {r.reading.back === 1 ? "doesn't" : "don't"} count.</p>}
            {nextWords(r) && <p className="soft">{nextWords(r)}.</p>}
          </div>
          {r.state === "open" ? (
            <form className="space-y-2" onSubmit={(e) => { e.preventDefault(); onOwn(own); }}>
              <p className="font-semibold">This vendor's own amounts</p>
              <p className="soft text-[15px]">{r.own ? `${ownWords(r.own)}, instead of the amounts above.` : "It gets the amounts above. Type some here to give it its own."}</p>
              <select aria-label="Of what" value={unit} disabled={!can} onChange={(e) => setUnit(e.target.value)} className="field !mt-0 !w-auto">{Object.entries(UNITS).map(([u, w]) => <option key={u} value={u}>{w}</option>)}</select>
              <div className="soft grid grid-cols-4 items-end gap-2 text-sm"><span>Parcels to activate</span>{KINDS.map(([k, name]) => <span key={k}>{name}</span>)}</div>
              <div className="grid grid-cols-4 gap-2">
                <input aria-label="Parcels a month to activate its rebate" inputMode="numeric" placeholder={r.own?.from ? "" : String(r.minimum ?? 1)} value={draft.from} disabled={!can} onChange={(e) => edit({ from: e.target.value })} className="field !mt-0 min-w-0 !px-2.5 tabular-nums" />
                <Rates d={draft} of="its own" can={can} onEdit={edit} />
              </div>
              {isTyped(draft) && wrong && <p role="alert" className="text-rose-700 dark:text-rose-300">{wrong}</p>}
              <div className="flex flex-wrap gap-2">
                <button className="btn" disabled={!can || !own}>Save</button>
                {r.own && <button type="button" className="btn-quiet" disabled={!can} onClick={() => onOwn(null)}>Use the amounts above</button>}
              </div>
            </form>
          ) : <p className="soft">{r.state === "given" ? "Written down as given in accounting." : "Approved in accounting, so its amount stands."} A new amount counts for the months after.</p>}
        </div>
      )}
    </div>
  );
}
