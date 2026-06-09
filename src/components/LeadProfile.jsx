import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";
import { useAuth } from "../context/AuthContext.jsx";

const STATUSES = ["new", "contacted", "qualified", "converted", "lost", "dormant"];

export default function LeadProfile({ leadId }) {
  const { user } = useAuth();
  const nav = useNavigate();
  const [state, setState] = useState({ loading: true, error: "", lead: null, margin: 0 });
  const [converting, setConverting] = useState(false);
  const [convertMsg, setConvertMsg] = useState("");

  useEffect(() => { load(); /* eslint-disable-next-line */ }, [leadId]);

  async function load() {
    try {
      const r = await api.get(`/leads/${leadId}`);
      setState({ loading: false, error: "", lead: r.lead, margin: r.profit_margin });
    } catch (e) {
      setState({ loading: false, error: e.message, lead: null, margin: 0 });
    }
  }

  async function patch(partial) {
    const updated = await api.patch(`/leads/${leadId}`, partial);
    setState((s) => ({ ...s, lead: updated }));
  }

  async function convertToClient() {
    if (!confirm("Convert this lead into a Client record? The lead will also be marked Converted.")) return;
    setConverting(true); setConvertMsg("");
    try {
      const res = await api.post(`/leads/${leadId}/convert-to-client`);
      const base = user.role === "admin" ? "/admin/clients" : "/sales_marketing/clients";
      nav(`${base}/${res.client.id}`);
    } catch (e) {
      setConvertMsg(e.body?.message ?? e.message);
    } finally {
      setConverting(false);
    }
  }

  if (state.loading) return <div className="p-6 text-slate-500 dark:text-slate-400">Loading…</div>;
  if (state.error)   return <div className="p-6 text-rose-600 dark:text-rose-400">{state.error}</div>;

  const lead = state.lead;
  const margin = Number(state.margin).toFixed(1);

  return (
    <div className="space-y-6 p-4 sm:p-6">
      <header className="flex items-start justify-between gap-4 flex-wrap">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">{lead.name}</h2>
          <p className="text-sm text-slate-600 dark:text-slate-400">
            {lead.email ?? "no email"} · {lead.phone ?? "no phone"} · source {lead.source ?? "—"}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <button
            onClick={convertToClient}
            disabled={converting}
            className="rounded-lg border border-emerald-600 bg-white px-3 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-50 disabled:opacity-50 dark:bg-slate-900 dark:text-emerald-400 dark:hover:bg-emerald-700/10"
            title="Create a Client record from this lead"
          >
            {converting ? "Converting…" : "Convert to client"}
          </button>
          <WhatsAppQuickChat lead={lead} />
          <select
            value={lead.status}
            onChange={(e) => patch({ status: e.target.value })}
            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          >
            {STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}
          </select>
        </div>
      </header>

      {convertMsg && (
        <p className="rounded-md bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:bg-rose-800/20 dark:text-rose-200">{convertMsg}</p>
      )}

      <ScrapedSummary lead={lead} />

      <section className="grid gap-4 md:grid-cols-3">
        <Card label="Revenue"        value={fmtNpr(lead.revenue_earned)} />
        <Card label="Retention cost" value={fmtNpr(lead.retention_cost)} />
        <Card label="Profit margin"  value={`${margin}%`} accent={margin >= 0 ? "emerald" : "rose"} />
      </section>

      <ParcelSync lead={lead} onChange={load} onPatch={patch} />
    </div>
  );
}

function ScrapedSummary({ lead }) {
  const hasAny =
    lead.source_handle || lead.profile_url || lead.bio || lead.bio_link ||
    lead.scrape_keyword || lead.scrape_location ||
    lead.location_label || lead.city || lead.country ||
    lead.latitude || lead.longitude;
  if (!hasAny) return null;

  const mapsUrl = (lead.latitude && lead.longitude)
    ? `https://www.google.com/maps?q=${lead.latitude},${lead.longitude}`
    : null;

  return (
    <section className="space-y-3 rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header>
        <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Source & contact</h3>
        <p className="text-xs text-slate-500 dark:text-slate-500">Data captured at scrape time.</p>
      </header>

      <div className="grid gap-x-6 gap-y-2 text-sm md:grid-cols-2">
        {lead.profile_url && (
          <Field label="Profile link">
            <a href={lead.profile_url} target="_blank" rel="noreferrer"
               className="break-all text-emerald-700 hover:underline dark:text-emerald-400">
              {lead.profile_url}
            </a>
          </Field>
        )}
        {lead.source_handle && (
          <Field label="Handle">
            <span className="font-mono text-slate-800 dark:text-slate-200">@{String(lead.source_handle).replace(/^@/, "")}</span>
          </Field>
        )}
        {lead.bio_link && (
          <Field label="Bio link">
            <a href={lead.bio_link} target="_blank" rel="noreferrer"
               className="break-all text-emerald-700 hover:underline dark:text-emerald-400">
              {lead.bio_link}
            </a>
          </Field>
        )}
        {lead.scrape_keyword && <Field label="Scrape keyword"><span className="text-slate-700 dark:text-slate-300">{lead.scrape_keyword}</span></Field>}
        {lead.scrape_location && <Field label="Scrape location"><span className="text-slate-700 dark:text-slate-300">{lead.scrape_location}</span></Field>}
        {(lead.city || lead.country) && (
          <Field label="Location">
            <span className="text-slate-700 dark:text-slate-300">
              {[lead.city, lead.country].filter(Boolean).join(", ")}
            </span>
          </Field>
        )}
        {lead.location_label && (
          <Field label="Address">
            <span className="text-slate-700 dark:text-slate-300">{lead.location_label}</span>
          </Field>
        )}
        {mapsUrl && (
          <Field label="Coordinates">
            <a href={mapsUrl} target="_blank" rel="noreferrer"
               className="font-mono text-emerald-700 hover:underline dark:text-emerald-400">
              {Number(lead.latitude).toFixed(5)}, {Number(lead.longitude).toFixed(5)}
            </a>
          </Field>
        )}
      </div>

      {lead.bio && (
        <div>
          <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">Bio</div>
          <p className="mt-1 whitespace-pre-wrap text-sm text-slate-700 dark:text-slate-300">{lead.bio}</p>
        </div>
      )}
    </section>
  );
}

function Field({ label, children }) {
  return (
    <div>
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className="mt-0.5">{children}</div>
    </div>
  );
}

function Card({ label, value, accent }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
    accent === "rose"    ? "text-rose-600 dark:text-rose-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={`mt-1 text-2xl font-semibold ${color}`}>{value}</div>
    </div>
  );
}

function WhatsAppQuickChat({ lead }) {
  const [open, setOpen]         = useState(false);
  const [template, setTemplate] = useState("welcome_lead");
  const [params, setParams]     = useState(lead.name ?? "");
  const [sending, setSending]   = useState(false);
  const [result, setResult]     = useState("");

  async function send() {
    setSending(true); setResult("");
    try {
      await api.post(`/leads/${lead.id}/whatsapp`, {
        template,
        params: params.split("\n").filter(Boolean),
      });
      setResult("Sent ✓");
    } catch (e) {
      setResult(`Failed: ${e.message}`);
    } finally {
      setSending(false);
    }
  }

  return (
    <div className="relative">
      <button
        onClick={() => setOpen((o) => !o)}
        disabled={!lead.phone}
        title={lead.phone ? "" : "No phone number on file"}
        className="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:bg-slate-200 disabled:text-slate-500 dark:disabled:bg-slate-800 dark:disabled:text-slate-500"
      >
        WhatsApp Quick-Chat
      </button>
      {open && (
        <div className="absolute right-0 z-10 mt-2 w-80 rounded-lg border border-slate-200 bg-white p-4 shadow-xl dark:border-slate-800 dark:bg-slate-900">
          <label className="block text-xs text-slate-500 dark:text-slate-400">Template</label>
          <input
            className="mt-1 w-full rounded-md border border-slate-300 bg-white px-2 py-1 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            value={template}
            onChange={(e) => setTemplate(e.target.value)}
          />
          <label className="mt-3 block text-xs text-slate-500 dark:text-slate-400">
            Params (one per line)
          </label>
          <textarea
            className="mt-1 h-20 w-full rounded-md border border-slate-300 bg-white px-2 py-1 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            value={params}
            onChange={(e) => setParams(e.target.value)}
          />
          <div className="mt-3 flex items-center justify-between">
            <span className="text-xs text-slate-500 dark:text-slate-400">{result}</span>
            <button
              onClick={send}
              disabled={sending}
              className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs text-white hover:bg-emerald-500 disabled:opacity-60"
            >
              {sending ? "Sending…" : "Send"}
            </button>
          </div>
        </div>
      )}
    </div>
  );
}

function ParcelSync({ lead, onPatch }) {
  const [syncing, setSyncing]     = useState(false);
  const [syncError, setSyncError] = useState(lead.parcel_last_sync_error ?? "");
  const isApi = lead.parcel_sync_mode === "api";

  async function toggleMode(next) {
    setSyncError("");
    await onPatch({ parcel_sync_mode: next ? "api" : "manual" });
  }

  async function sync() {
    setSyncing(true); setSyncError("");
    try {
      await api.post(`/leads/${lead.id}/parcels/sync`);
    } catch (e) {
      setSyncError(e.body?.error ?? e.message);
    } finally {
      setSyncing(false);
    }
  }

  return (
    <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Parcels & Revenue</h3>
          <p className="text-xs text-slate-500 dark:text-slate-400">
            Mode: <span className="text-slate-700 dark:text-slate-200">{isApi ? "API Sync" : "Manual"}</span>
            {lead.parcel_last_synced_at && ` · last synced ${new Date(lead.parcel_last_synced_at).toLocaleString()}`}
          </p>
        </div>
        <label className="inline-flex items-center gap-2 text-sm">
          <span className="text-slate-500 dark:text-slate-400">Manual</span>
          <input
            type="checkbox"
            checked={isApi}
            onChange={(e) => toggleMode(e.target.checked)}
            className="relative h-4 w-8 appearance-none rounded-full bg-slate-300 transition checked:bg-emerald-600 dark:bg-slate-700
                       before:absolute before:left-0.5 before:top-0.5 before:h-3 before:w-3 before:rounded-full before:bg-white before:content-[''] before:transition-all checked:before:left-4"
          />
          <span className="text-slate-500 dark:text-slate-400">API</span>
        </label>
      </div>

      {!isApi && (
        <div className="table-scroll">
        <table className="w-full text-sm">
          <tbody>
            <EditableRow label="Total parcels"              value={lead.total_parcels}   type="number" onSave={(v) => onPatch({ total_parcels: Number(v) })} />
            <EditableRow label="Revenue earned"             value={lead.revenue_earned}  type="number" onSave={(v) => onPatch({ revenue_earned: Number(v) })} />
            <EditableRow label="Retention cost (ads + gifts)" value={lead.retention_cost} type="number" onSave={(v) => onPatch({ retention_cost: Number(v) })} />
          </tbody>
        </table>
        </div>
      )}

      {isApi && (
        <div className="space-y-3">
          <EditableRow
            label="Logistics external ID"
            value={lead.logistics_external_id ?? ""}
            onSave={(v) => onPatch({ logistics_external_id: v })}
          />
          <div className="flex items-center justify-between rounded-lg bg-slate-50 p-3 dark:bg-slate-950/50">
            <div className="text-sm">
              <div className="text-slate-700 dark:text-slate-300">{lead.total_parcels} parcels · {fmtNpr(lead.revenue_earned)}</div>
              {syncError && (
                <div className="mt-1 text-xs text-rose-600 dark:text-rose-400">
                  ⚠ {syncError}
                </div>
              )}
            </div>
            <button
              onClick={sync}
              disabled={syncing || !lead.logistics_external_id}
              className="rounded-md bg-emerald-600 px-3 py-2 text-sm text-white hover:bg-emerald-500 disabled:opacity-50"
            >
              {syncing ? "Syncing…" : "Sync now"}
            </button>
          </div>
        </div>
      )}
    </section>
  );
}

function EditableRow({ label, value, type = "text", onSave }) {
  const [editing, setEditing] = useState(false);
  const [draft, setDraft]     = useState(value);
  const [busy, setBusy]       = useState(false);

  useEffect(() => setDraft(value), [value]);

  return (
    <tr className="border-b border-slate-200 last:border-0 dark:border-slate-800/60">
      <td className="w-1/2 py-2 text-slate-500 dark:text-slate-400">{label}</td>
      <td className="py-2">
        {editing ? (
          <div className="flex gap-2">
            <input
              type={type}
              className="flex-1 rounded border border-slate-300 bg-white px-2 py-1 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
              value={draft}
              onChange={(e) => setDraft(e.target.value)}
            />
            <button
              disabled={busy}
              onClick={async () => {
                setBusy(true);
                try { await onSave(draft); setEditing(false); } finally { setBusy(false); }
              }}
              className="rounded bg-emerald-600 px-2 text-xs text-white hover:bg-emerald-500"
            >
              Save
            </button>
            <button
              onClick={() => { setDraft(value); setEditing(false); }}
              className="text-xs text-slate-500 dark:text-slate-400"
            >
              Cancel
            </button>
          </div>
        ) : (
          <button
            onClick={() => setEditing(true)}
            className="w-full text-left text-slate-900 hover:text-emerald-600 dark:text-slate-100 dark:hover:text-emerald-300"
          >
            {String(value ?? "—")}
          </button>
        )}
      </td>
    </tr>
  );
}
