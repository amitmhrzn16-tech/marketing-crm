/** On or off, at once. `label` is the id of the words beside it. */
export default function Switch({ on, label, busy, onFlip }) {
  return (
    <button type="button" role="switch" aria-checked={on} aria-labelledby={label} disabled={busy} onClick={onFlip}
      className={"relative h-11 w-[68px] shrink-0 rounded-full border-[1.5px] disabled:opacity-60 " + (on ? "border-press bg-press" : "border-slate-500 bg-white dark:bg-slate-900")}>
      <span className={"absolute top-1/2 h-7 w-7 -translate-y-1/2 rounded-full transition-[left] " + (on ? "left-[34px] bg-onpress" : "left-1.5 bg-slate-500")} />
      <span className="sr-only">{on ? "On" : "Off"}</span>
    </button>
  );
}
