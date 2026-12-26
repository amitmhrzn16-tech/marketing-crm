import { useState } from "react";
import { api } from "../../lib/api";
import { saidWhen } from "../../lib/care.js";
import { wordsOf } from "../ui.jsx";

/** What a vendor mentioned on WhatsApp, in its own chat or its group, each until somebody says it is settled. */
export default function Problems({ client, vendor, problems, kinds, onChanged }) {
  const [busy, setBusy] = useState("");
  const [trouble, setTrouble] = useState("");

  async function settle(kind) {
    setBusy(kind); setTrouble("");
    try { onChanged(await api.post("/vendor-care/settle", { kind, client_id: client, vendor })); } catch (e) { setTrouble(wordsOf(e)); } finally { setBusy(""); }
  }

  return (
    <>
      <ul className="space-y-1.5">
        {problems.map((p) => (
          <li key={p.kind} className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl bg-amber-100 py-1 pl-3.5 pr-1 text-amber-900 dark:bg-amber-950 dark:text-amber-200">
            <span className="min-w-0 flex-1"><b className="font-semibold">{kinds[p.kind]}</b> <span className="text-sm">{saidWhen(p)}</span></span>
            <button type="button" disabled={!!busy} onClick={() => settle(p.kind)} className="min-h-[40px] rounded-lg px-3 text-sm font-semibold underline-offset-2 hover:underline disabled:opacity-60">{busy === p.kind ? "Saving" : "Mark settled"}</button>
          </li>
        ))}
      </ul>
      {trouble && <p role="alert" className="mt-1.5 text-sm text-rose-700 dark:text-rose-300">{trouble}</p>}
    </>
  );
}
