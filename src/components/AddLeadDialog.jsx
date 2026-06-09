import { useEffect, useState } from "react";
import { api } from "../lib/api";

/**
 * Quick "Add lead" dialog with live duplicate detection against both leads
 * and clients tables. Optionally also creates a client record from the same
 * data — backend fires both `lead.created` and `client.created` Slack events.
 *
 * Note: clients table requires both email AND mobile to be present and unique.
 * If you want the lead to also become a client, both must be filled.
 */
export default function AddLeadDialog({ onClose, onCreated }) {
  const [form, setForm] = useState({
    name: "", email: "", phone: "", source: "manual", notes: "",
  });
  const [alsoClient, setAlsoClient] = useState(false);
  const [dups, setDups] = useState({ leads: [], clients: [] });
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");
  const [msg, setMsg]   = useState("");

  // Debounced duplicate check on email/phone/name (3+ chars)
  useEffect(() => {
    const q = (form.email || form.phone || form.name).trim();
    if (q.length < 3) { setDups({ leads: [], clients: [] }); return; }
    const t = setTimeout(async () => {
      try {
        const [l, c] = await Promise.all([
          api.get(`/leads?q=${encodeURIComponent(q)}`).catch(() => ({ data: [] })),
          api.get(`/clients?q=${encodeURIComponent(q)}`).catch(() => ({ data: [] })),
        ]);
        setDups({
          leads:   (l.data ?? []).slice(0, 3),
          clients: (c.data ?? []).slice(0, 3),
        });
      } catch { /* ignore — soft hint only */ }
    }, 400);
    return () => clearTimeout(t);
  }, [form.email, form.phone, form.name]);

  async function submit(e) {
    e.preventDefault();
    setErr(""); setMsg("");

    if (alsoClient) {
      if (!form.email.trim() || !form.phone.trim()) {
        setErr("To also create a client, both email and phone are required.");
        return;
      }
    }

    setBusy(true);
    try {
      const lead = await api.post("/leads", {
        name:   form.name.trim(),
        email:  form.email.trim() || null,
        phone:  form.phone.trim() || null,
        source: form.source.trim() || null,
        notes:  form.notes || null,
      });

      let client = null;
      if (alsoClient) {
        try {
          client = await api.post("/clients", {
            name:    form.name.trim(),
            email:   form.email.trim(),
            mobile:  form.phone.trim(),
            remarks: form.notes || null,
          });
        } catch (e) {
          // Lead succeeded; surface the client error but don't roll back.
          const clientErr = e.body?.errors
            ? Object.values(e.body.errors).flat().join(" ")
            : (e.body?.message ?? e.message);
          setMsg(`Lead saved. Client creation skipped: ${clientErr}`);
          onCreated?.({ lead, client: null });
          return;
        }
      }

      const summary = client
        ? "Lead and client created. Slack notified on both channels."
        : "Lead created. Slack notified.";
      setMsg(summary);
      onCreated?.({ lead, client });
    } catch (e) {
      setErr(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally {
      setBusy(false);
    }
  }

  const hasDups = dups.leads.length > 0 || dups.clients.length > 0;

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form onSubmit={submit}
        className="w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk">
        <header className="flex items-start justify-between">
          <div>
            <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Add new lead</h3>
            <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
              Saved to the leads table. Optionally create as a client too. Slack channels notified automatically.
            </p>
          </div>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </header>

        <Field label="Name">
          <input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className={inputCls} />
        </Field>
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Email">
            <input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Phone">
            <input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} className={inputCls} />
          </Field>
        </div>
        <Field label="Source">
          <input value={form.source} onChange={(e) => setForm({ ...form, source: e.target.value })}
            placeholder="manual / referral / instagram / google_maps / …" className={inputCls} />
        </Field>
        <Field label="Notes">
          <textarea rows={2} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} className={inputCls} />
        </Field>

        {hasDups && (
          <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-xs dark:border-amber-700/50 dark:bg-amber-900/20">
            <div className="font-medium text-amber-700 dark:text-amber-300">⚠ Possible duplicates</div>
            {dups.leads.length > 0 && (
              <div className="mt-1.5">
                <div className="text-amber-700 dark:text-amber-400">Already in Leads:</div>
                <ul className="mt-1 space-y-0.5">
                  {dups.leads.map((l) => (
                    <li key={l.id} className="ml-3 list-disc">
                      <strong>{l.name}</strong> · {l.email || l.phone || "—"} · <span className="capitalize">{String(l.status ?? "")}</span>
                    </li>
                  ))}
                </ul>
              </div>
            )}
            {dups.clients.length > 0 && (
              <div className="mt-1.5">
                <div className="text-amber-700 dark:text-amber-400">Already in Clients:</div>
                <ul className="mt-1 space-y-0.5">
                  {dups.clients.map((c) => (
                    <li key={c.id} className="ml-3 list-disc">
                      <strong>{c.name}</strong> · {c.email || c.mobile || "—"} · <span>{c.status}</span>
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </div>
        )}

        <label className="flex items-start gap-2 rounded-md border border-slate-200 px-3 py-2 text-sm dark:border-slate-800">
          <input type="checkbox" checked={alsoClient} onChange={(e) => setAlsoClient(e.target.checked)} className="mt-0.5 accent-emerald-600" />
          <div>
            <div className="text-slate-800 dark:text-slate-200">Also add to Clients section</div>
            <div className="text-[11px] text-slate-500 dark:text-slate-500">
              Requires both email and phone. The marketing-channel Slack will get a separate "client.created" notification.
            </div>
          </div>
        </label>

        {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}
        {msg && <p className="text-sm text-emerald-600 dark:text-emerald-400">{msg}</p>}

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose}
            className="rounded-md bg-slate-100 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200">
            Cancel
          </button>
          <button disabled={busy}
            className="rounded-md bg-emerald-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
            {busy ? "Saving…" : (alsoClient ? "Create Lead + Client" : "Create Lead")}
          </button>
        </div>
      </form>
    </div>
  );
}

const inputCls =
  "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100";

function Field({ label, children }) {
  return (
    <label className="block">
      <span className="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">{label}</span>
      {children}
    </label>
  );
}
