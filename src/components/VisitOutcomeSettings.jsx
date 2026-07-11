import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { invalidateOutcomes, OUTCOME_PILL_CLASSES } from "../lib/useOutcomes";

const COLORS = ["emerald", "sky", "violet", "amber", "rose", "slate"];

/**
 * Settings → Visit outcomes: admin-managed dataset behind the checkout
 * dropdown, pills, filters and report breakdowns. Outcomes in use can't be
 * deleted (history would lose labels) — deactivate them instead.
 */
export default function VisitOutcomeSettings() {
  const [rows, setRows]   = useState([]);
  const [newLabel, setNewLabel] = useState("");
  const [newColor, setNewColor] = useState("emerald");
  const [busy, setBusy]   = useState(false);
  const [err, setErr]     = useState("");
  const [msg, setMsg]     = useState("");

  const load = () =>
    api.get("/visit-outcomes").then((d) => setRows(d.rows ?? [])).catch((e) => setErr(e.message));

  useEffect(() => { load(); }, []);

  const mutate = async (fn, okMsg) => {
    setBusy(true); setErr(""); setMsg("");
    try {
      await fn();
      invalidateOutcomes();
      await load();
      if (okMsg) setMsg(okMsg);
    } catch (e) {
      setErr(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally {
      setBusy(false);
    }
  };

  const add = (e) => {
    e.preventDefault();
    if (!newLabel.trim()) return;
    mutate(async () => {
      await api.post("/admin/visit-outcomes", { label: newLabel.trim(), color: newColor });
      setNewLabel("");
    }, "Outcome added.");
  };

  const patch = (row, partial, okMsg) =>
    mutate(() => api.patch(`/admin/visit-outcomes/${row.id}`, partial), okMsg);

  const remove = (row) => {
    if (!confirm(`Delete outcome "${row.label}"?`)) return;
    mutate(() => api.del(`/admin/visit-outcomes/${row.id}`), "Outcome deleted.");
  };

  const move = (idx, dir) => {
    const target = idx + dir;
    if (target < 0 || target >= rows.length) return;
    const a = rows[idx], b = rows[target];
    mutate(async () => {
      await api.patch(`/admin/visit-outcomes/${a.id}`, { sort_order: target + 1 });
      await api.patch(`/admin/visit-outcomes/${b.id}`, { sort_order: idx + 1 });
    });
  };

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Visit outcomes</h3>
      <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
        The options staff pick when checking out of a client visit. Used across reports,
        filters and exports. Outcomes already used by visits can only be deactivated, not deleted.
      </p>

      {err && <p className="mt-3 text-sm text-rose-600 dark:text-rose-400">{err}</p>}
      {msg && <p className="mt-3 text-sm text-emerald-600 dark:text-emerald-400">{msg}</p>}

      <div className="mt-4 space-y-2">
        {rows.map((row, idx) => (
          <OutcomeRow
            key={row.id}
            row={row}
            busy={busy}
            first={idx === 0}
            last={idx === rows.length - 1}
            onSave={(partial) => patch(row, partial, "Outcome updated.")}
            onToggle={() => patch(row, { is_active: !row.is_active }, row.is_active ? "Outcome deactivated." : "Outcome activated.")}
            onDelete={() => remove(row)}
            onUp={() => move(idx, -1)}
            onDown={() => move(idx, +1)}
          />
        ))}
      </div>

      <form onSubmit={add} className="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
        <input
          value={newLabel}
          onChange={(e) => setNewLabel(e.target.value)}
          placeholder="New outcome label (e.g. Price too high)"
          className="min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
        />
        <ColorSelect value={newColor} onChange={setNewColor} />
        <button
          disabled={busy || !newLabel.trim()}
          className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-50"
        >
          Add outcome
        </button>
      </form>
    </section>
  );
}

function OutcomeRow({ row, busy, first, last, onSave, onToggle, onDelete, onUp, onDown }) {
  const [label, setLabel] = useState(row.label);
  const [color, setColor] = useState(row.color);
  const dirty = label !== row.label || color !== row.color;

  useEffect(() => { setLabel(row.label); setColor(row.color); }, [row.label, row.color]);

  return (
    <div className={"flex flex-wrap items-center gap-2 rounded-lg border px-3 py-2 " +
      (row.is_active
        ? "border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-950/40"
        : "border-dashed border-slate-300 bg-white opacity-60 dark:border-slate-700 dark:bg-slate-900/40")}>
      <div className="flex shrink-0 flex-col">
        <ArrowBtn dir="up" disabled={busy || first} onClick={onUp} />
        <ArrowBtn dir="down" disabled={busy || last} onClick={onDown} />
      </div>

      <span className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-medium ${OUTCOME_PILL_CLASSES[color] ?? OUTCOME_PILL_CLASSES.slate}`}>
        {label || row.value}
      </span>

      <input
        value={label}
        onChange={(e) => setLabel(e.target.value)}
        className="min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
      />
      <ColorSelect value={color} onChange={setColor} />

      {dirty && (
        <button
          onClick={() => onSave({ label, color })}
          disabled={busy || !label.trim()}
          className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50"
        >
          Save
        </button>
      )}
      <button
        onClick={onToggle}
        disabled={busy}
        className="rounded-md bg-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-300 disabled:opacity-50 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700"
      >
        {row.is_active ? "Deactivate" : "Activate"}
      </button>
      <button
        onClick={onDelete}
        disabled={busy}
        className="rounded-md bg-rose-600/10 px-3 py-1.5 text-xs font-medium text-rose-600 hover:bg-rose-600/20 disabled:opacity-50 dark:text-rose-400"
      >
        Delete
      </button>
    </div>
  );
}

function ColorSelect({ value, onChange }) {
  return (
    <select
      value={value}
      onChange={(e) => onChange(e.target.value)}
      className="shrink-0 rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs capitalize text-slate-700 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
    >
      {COLORS.map((c) => <option key={c} value={c}>{c}</option>)}
    </select>
  );
}

function ArrowBtn({ dir, disabled, onClick }) {
  return (
    <button
      onClick={onClick}
      disabled={disabled}
      aria-label={dir === "up" ? "Move up" : "Move down"}
      className="grid h-4 w-5 place-items-center text-slate-400 hover:text-emerald-500 disabled:opacity-30"
    >
      <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round">
        {dir === "up" ? <path d="m18 15-6-6-6 6" /> : <path d="m6 9 6 6 6-6" />}
      </svg>
    </button>
  );
}
