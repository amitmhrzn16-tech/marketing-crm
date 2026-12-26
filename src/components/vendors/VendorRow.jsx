import { kycOf, owner, stateOf, stepOf } from "../../lib/vendors.js";
import { State } from "../ui.jsx";

/** One vendor in a list: who, and where it has arrived. */
export default function VendorRow({ v, onOpen }) {
  const steps = ["accounting", "dms"].map((p) => [p, stepOf(v, p)]).filter(([, s]) => s);
  const [tone, words] = stateOf(v);
  const kyc = kycOf(v);
  const plain = steps.length > 0 && ["done", "approved", "needs a person"].includes(v.vendor_state);

  return (
    <button type="button" onClick={() => onOpen(v)} className="panel-row w-full flex-wrap text-left hover:bg-slate-50 dark:hover:bg-slate-800/60 sm:flex-nowrap">
      <span className="min-w-0 flex-1 basis-full sm:basis-0">
        <span className="block break-words font-semibold">{v.name}</span>
        <span className="soft block text-sm">{[owner(v), v.mobile].filter(Boolean).join(" · ")}</span>
      </span>
      {steps.map(([place, [t, w]]) => <State key={place} tone={t}>{w}</State>)}
      {!plain && <State tone={tone}>{words}</State>}
      {kyc && <State tone={kyc[0]}>{kyc[1]}</State>}
    </button>
  );
}
