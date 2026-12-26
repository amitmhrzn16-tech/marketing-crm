import { useState } from "react";

/** A line somebody pastes elsewhere. */
export default function Copy({ label, text }) {
  const [done, setDone] = useState(false);
  async function copy() {
    try { await navigator.clipboard.writeText(text); setDone(true); setTimeout(() => setDone(false), 2500); } catch { /* the text can still be marked by hand */ }
  }
  return (
    <div>
      <span className="block font-semibold">{label}</span>
      <div className="mt-1.5 flex items-stretch gap-2">
        <code className="min-w-0 flex-1 select-all break-all rounded-xl border-[1.5px] border-slate-300 bg-slate-50 px-3 py-2.5 font-mono text-sm dark:border-slate-700 dark:bg-slate-950">{text}</code>
        <button type="button" className="btn shrink-0" onClick={copy}>{done ? "Copied" : "Copy"}</button>
      </div>
    </div>
  );
}
