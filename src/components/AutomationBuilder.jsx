import { useEffect, useState } from "react";
import { api } from "../lib/api";

/* ----------------------------------------------------- */
/* Condition schema — drives the field-level builder.    */
/* ----------------------------------------------------- */

const LEAD_STATUSES   = ["new", "contacted", "qualified", "converted", "lost", "dormant"];
const CLIENT_STATUSES = ["New", "In-Progress", "Added"];
const PRIORITIES      = ["Low", "Medium", "High", "Urgent"];
const SOURCES         = ["tiktok", "instagram", "facebook", "maps", "manual"];
const PLATFORMS       = ["tiktok", "instagram", "facebook", "youtube"];

// Field defs may carry `optionsByEvent` to vary the dropdown by selected event
// (e.g. lead status options vs. client status options for the same field name).
const FIELD_DEFS = {
  from_status: {
    label: "Previous status",
    kind: "select",
    options: LEAD_STATUSES,
    optionsByEvent: {
      "lead.status_changed":   LEAD_STATUSES,
      "client.status_changed": CLIENT_STATUSES,
    },
  },
  to_status: {
    label: "New status",
    kind: "select",
    options: LEAD_STATUSES,
    optionsByEvent: {
      "lead.status_changed":   LEAD_STATUSES,
      "client.status_changed": CLIENT_STATUSES,
    },
  },
  status: {
    label: "Status",
    kind: "select",
    options: LEAD_STATUSES,
    optionsByEvent: {
      "lead.created":   LEAD_STATUSES,
      "client.created": CLIENT_STATUSES,
    },
  },
  from_priority: { label: "Previous priority", kind: "select", options: PRIORITIES },
  to_priority:   { label: "New priority",      kind: "select", options: PRIORITIES },
  priority:      { label: "Priority",          kind: "select", options: PRIORITIES },
  source:        { label: "Source",            kind: "select", options: SOURCES },
  assigned_to:   { label: "Assigned user ID",  kind: "number" },
  total_parcels: { label: "Total parcels",     kind: "number" },
  platform:      { label: "Platform",          kind: "select", options: PLATFORMS },
  creator_id:    { label: "Creator user ID",   kind: "number" },
};

const EVENT_FIELDS = {
  "lead.created":             ["source", "status"],
  "lead.status_changed":      ["from_status", "to_status", "source"],
  "lead.assigned":            ["assigned_to"],
  "lead.parcel_synced":       ["total_parcels"],
  "client.created":           ["status", "priority"],
  "client.status_changed":    ["from_status", "to_status"],
  "client.priority_changed":  ["from_priority", "to_priority"],
  "client.assigned":          ["assigned_to"],
  "client.kyc_completed":     [],
  "content.published":        ["platform", "creator_id"],
  "target.missed":            ["platform", "creator_id"],
};

function fieldOptions(field, event) {
  const def = FIELD_DEFS[field];
  if (!def) return [];
  return def.optionsByEvent?.[event] ?? def.options ?? [];
}

/** Handy ready-made event/condition combos. */
const PRESETS = [
  {
    key: "lead-converted",
    label: "Lead just converted",
    description: "Fires when any lead's status becomes \"converted\".",
    event: "lead.status_changed",
    condition: { to_status: "converted" },
  },
  {
    key: "lead-qualified",
    label: "Lead became qualified",
    description: "Status changed to \"qualified\" from any other status.",
    event: "lead.status_changed",
    condition: { to_status: "qualified" },
  },
  {
    key: "lead-lost",
    label: "Lead marked as lost",
    description: "Status changed to \"lost\".",
    event: "lead.status_changed",
    condition: { to_status: "lost" },
  },
  {
    key: "new-lead-instagram",
    label: "New lead from Instagram",
    description: "A scraper or manual entry created a lead sourced from Instagram.",
    event: "lead.created",
    condition: { source: "instagram" },
  },
  {
    key: "new-lead-tiktok",
    label: "New lead from TikTok",
    event: "lead.created",
    condition: { source: "tiktok" },
  },
  {
    key: "new-lead-any",
    label: "Any new lead",
    event: "lead.created",
    condition: {},
  },
  {
    key: "parcels-synced",
    label: "Parcels synced for a client",
    event: "lead.parcel_synced",
    condition: {},
  },
  {
    key: "client-created",
    label: "New client created",
    description: "Fires whenever a client record is created.",
    event: "client.created",
    condition: {},
  },
  {
    key: "client-onboarded",
    label: "Client onboarded (status → Added)",
    description: "Client status changed to \"Added\".",
    event: "client.status_changed",
    condition: { to_status: "Added" },
  },
  {
    key: "client-priority-urgent",
    label: "Client marked Urgent",
    description: "Priority changed to Urgent — escalate.",
    event: "client.priority_changed",
    condition: { to_priority: "Urgent" },
  },
  {
    key: "client-kyc-complete",
    label: "Client KYC fully complete",
    description: "Both business and personal KYC just became complete.",
    event: "client.kyc_completed",
    condition: {},
  },
];

/* ----------------------------------------------------- */
/* Main component                                        */
/* ----------------------------------------------------- */

export default function AutomationBuilder() {
  const [options, setOptions]   = useState({ events: [], actions: [] });
  const [triggers, setTriggers] = useState([]);
  const [draft, setDraft]       = useState(emptyDraft());
  const [saving, setSaving]     = useState(false);
  const [error, setError]       = useState("");

  useEffect(() => {
    (async () => {
      const [opt, list] = await Promise.all([
        api.get("/automations/options"),
        api.get("/automations"),
      ]);
      setOptions(opt);
      setTriggers(list);
    })().catch((e) => setError(e.message));
  }, []);

  async function save(e) {
    e.preventDefault();
    setSaving(true); setError("");
    try {
      const created = await api.post("/automations", {
        name:           draft.name,
        is_active:      draft.is_active,
        event:          draft.event,
        condition:      draft.condition,
        action:         draft.action,
        action_payload: draft.payload,
        delay_minutes:  draft.delay_minutes,
      });
      setTriggers((prev) => [created, ...prev]);
      setDraft(emptyDraft());
    } catch (e) {
      setError(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally {
      setSaving(false);
    }
  }

  async function remove(id) {
    await api.del(`/automations/${id}`);
    setTriggers((prev) => prev.filter((t) => t.id !== id));
  }

  function applyPreset(preset) {
    setDraft((d) => ({
      ...d,
      name:      d.name || preset.label,
      event:     preset.event,
      condition: { ...preset.condition },
    }));
  }

  return (
    <div className="space-y-8 p-4 sm:p-6">
      <header>
        <h2 className="text-xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">Automation Builder</h2>
        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
          Event → Condition → Action → Delay. Pick a preset or build a rule by field.
        </p>
      </header>

      <form onSubmit={save} className="grid gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/60 dark:shadow-cardDk md:grid-cols-2">
        <Field label="Name">
          <input className={inputCls} required value={draft.name} onChange={(e) => setDraft({ ...draft, name: e.target.value })} />
        </Field>

        <Field label="Event (trigger)">
          <select
            className={inputCls}
            value={draft.event}
            onChange={(e) => setDraft({ ...draft, event: e.target.value, condition: {} })}
            required
          >
            <option value="">Select an event…</option>
            {options.events.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        </Field>

        <div className="md:col-span-2">
          <ConditionEditor
            event={draft.event}
            condition={draft.condition}
            onChange={(c) => setDraft({ ...draft, condition: c })}
            onPickPreset={applyPreset}
          />
        </div>

        <Field label="Action">
          <select className={inputCls} value={draft.action} onChange={(e) => setDraft({ ...draft, action: e.target.value })} required>
            <option value="">Select an action…</option>
            {options.actions.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        </Field>

        <Field label="Delay (minutes, 0–60)">
          <input
            type="number" min={0} max={60}
            className={inputCls}
            value={draft.delay_minutes}
            onChange={(e) => setDraft({ ...draft, delay_minutes: Number(e.target.value) })}
          />
        </Field>

        <div className="md:col-span-2">
          <ActionPayloadEditor
            action={draft.action}
            value={draft.payload}
            onChange={(payload) => setDraft({ ...draft, payload })}
          />
        </div>

        <Field label="Active">
          <label className="inline-flex items-center gap-2">
            <input type="checkbox" checked={draft.is_active} onChange={(e) => setDraft({ ...draft, is_active: e.target.checked })} className="accent-emerald-600" />
            <span className="text-sm text-slate-700 dark:text-slate-300">Enabled</span>
          </label>
        </Field>

        {error && <p className="text-sm text-rose-600 dark:text-rose-400 md:col-span-2">{error}</p>}

        <div className="flex gap-3 md:col-span-2">
          <button disabled={saving} className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
            {saving ? "Saving…" : "Save automation"}
          </button>
          <button type="button" onClick={() => setDraft(emptyDraft())} className="rounded-lg bg-slate-100 px-4 py-2 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
            Reset
          </button>
        </div>
      </form>

      <section>
        <h3 className="mb-3 text-base font-semibold text-slate-900 dark:text-slate-100">Existing automations</h3>
        <div className="space-y-2">
          {triggers.length === 0 && (<p className="text-sm text-slate-500 dark:text-slate-500">No automations yet.</p>)}
          {triggers.map((t) => (
            <div key={t.id} className="flex items-center justify-between rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
              <div>
                <div className="font-medium text-slate-900 dark:text-slate-100">
                  {t.name}{" "}
                  <span className={`ml-2 text-xs ${t.is_active ? "text-emerald-600 dark:text-emerald-400" : "text-slate-500 dark:text-slate-500"}`}>
                    {t.is_active ? "● active" : "○ paused"}
                  </span>
                </div>
                <div className="text-xs text-slate-500 dark:text-slate-400">
                  {t.event} → {t.action} · delay {t.delay_minutes}m · fired {t.fired_count ?? 0}×
                  {t.condition && Object.keys(t.condition).length > 0 && (
                    <> · when {Object.entries(t.condition).map(([k, v]) => `${k}=${Array.isArray(v) ? v.join("|") : v}`).join(", ")}</>
                  )}
                </div>
              </div>
              <button onClick={() => remove(t.id)} className="text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">Delete</button>
            </div>
          ))}
        </div>
      </section>
    </div>
  );
}

/* ----------------------------------------------------- */
/* Condition editor — presets + field-level builder +    */
/* advanced JSON fallback.                               */
/* ----------------------------------------------------- */

function ConditionEditor({ event, condition, onChange, onPickPreset }) {
  const [advanced, setAdvanced] = useState(false);
  const [raw, setRaw]           = useState(JSON.stringify(condition ?? {}, null, 2));
  const [rawErr, setRawErr]     = useState("");

  // Keep raw JSON in sync when condition changes from outside.
  useEffect(() => {
    setRaw(JSON.stringify(condition ?? {}, null, 2));
    setRawErr("");
  }, [JSON.stringify(condition ?? {})]); // eslint-disable-line

  const available = (EVENT_FIELDS[event] ?? []).filter((f) => !(f in (condition ?? {})));

  function setField(field, value) {
    onChange({ ...(condition ?? {}), [field]: value });
  }
  function addField(field) {
    const def = FIELD_DEFS[field];
    const init = def.kind === "number" ? 0 : (def.options?.[0] ?? "");
    onChange({ ...(condition ?? {}), [field]: init });
  }
  function removeField(field) {
    const next = { ...(condition ?? {}) };
    delete next[field];
    onChange(next);
  }
  function clearAll() {
    onChange({});
  }

  return (
    <div className="rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950/40">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div>
          <div className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
            Condition
          </div>
          <p className="text-xs text-slate-500 dark:text-slate-500">
            Rule fires only when every condition below matches the event payload. Empty = always match.
          </p>
        </div>
        <label className="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-400">
          <input type="checkbox" checked={advanced} onChange={(e) => setAdvanced(e.target.checked)} className="accent-emerald-600" />
          Advanced JSON
        </label>
      </div>

      {/* Presets */}
      <div className="mb-3">
        <div className="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-500">Presets</div>
        <div className="flex flex-wrap gap-1.5">
          {PRESETS.map((p) => (
            <button
              key={p.key}
              type="button"
              onClick={() => onPickPreset(p)}
              title={p.description ?? ""}
              className="rounded-full border border-slate-200 bg-white px-3 py-1 text-xs text-slate-700 hover:border-emerald-400 hover:text-emerald-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500 dark:hover:text-emerald-300"
            >
              {p.label}
            </button>
          ))}
          <button
            type="button"
            onClick={clearAll}
            className="rounded-full border border-dashed border-slate-300 px-3 py-1 text-xs text-slate-500 hover:text-rose-600 dark:border-slate-700 dark:text-slate-500 dark:hover:text-rose-400"
          >
            Clear
          </button>
        </div>
      </div>

      {!advanced ? (
        <FieldBuilder
          event={event}
          condition={condition}
          available={available}
          onAddField={addField}
          onSetField={setField}
          onRemoveField={removeField}
        />
      ) : (
        <div>
          <textarea
            className={`${inputCls} h-28 font-mono text-xs`}
            value={raw}
            onChange={(e) => {
              setRaw(e.target.value);
              try {
                const parsed = e.target.value.trim() ? JSON.parse(e.target.value) : {};
                if (parsed && typeof parsed === "object" && !Array.isArray(parsed)) {
                  onChange(parsed);
                  setRawErr("");
                } else {
                  setRawErr("Condition must be a JSON object.");
                }
              } catch {
                setRawErr("Invalid JSON.");
              }
            }}
          />
          {rawErr && <p className="mt-1 text-xs text-rose-600 dark:text-rose-400">{rawErr}</p>}
          <p className="mt-1 text-[11px] text-slate-500 dark:text-slate-500">
            Flat object — keys are matched equal, arrays become IN-list.
          </p>
        </div>
      )}
    </div>
  );
}

function FieldBuilder({ event, condition, available, onAddField, onSetField, onRemoveField }) {
  if (!event) {
    return <p className="text-xs text-slate-500 dark:text-slate-500">Pick an event above to see its available fields.</p>;
  }

  const entries = Object.entries(condition ?? {});

  return (
    <div className="space-y-2">
      {entries.length === 0 && (
        <p className="text-xs text-slate-500 dark:text-slate-500">No conditions — rule will fire for every <code>{event}</code> event.</p>
      )}

      {entries.map(([field, value]) => {
        const def = FIELD_DEFS[field];
        if (!def) {
          // Unknown/extra field (maybe from JSON) — show as text input
          return (
            <div key={field} className="flex flex-wrap items-center gap-2 rounded-md bg-white p-2 dark:bg-slate-900">
              <span className="font-mono text-xs text-slate-500 dark:text-slate-500">{field}</span>
              <span className="text-xs text-slate-500">equals</span>
              <input value={String(value ?? "")} onChange={(e) => onSetField(field, e.target.value)} className={inputCls + " flex-1"} />
              <button type="button" onClick={() => onRemoveField(field)} className="text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">Remove</button>
            </div>
          );
        }

        return (
          <div key={field} className="flex flex-wrap items-center gap-2 rounded-md bg-white p-2 dark:bg-slate-900">
            <span className="min-w-[140px] text-xs font-medium text-slate-700 dark:text-slate-300">{def.label}</span>
            <span className="text-xs text-slate-500">equals</span>
            {def.kind === "select" ? (
              <select value={value ?? ""} onChange={(e) => onSetField(field, e.target.value)} className={inputCls + " flex-1"}>
                {fieldOptions(field, event).map((o) => <option key={o} value={o}>{o}</option>)}
              </select>
            ) : (
              <input
                type={def.kind}
                value={value ?? ""}
                onChange={(e) => onSetField(field, def.kind === "number" ? Number(e.target.value) : e.target.value)}
                className={inputCls + " flex-1"}
              />
            )}
            <button type="button" onClick={() => onRemoveField(field)} className="text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">Remove</button>
          </div>
        );
      })}

      {available.length > 0 && (
        <div className="pt-1">
          <div className="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-500">
            Add a condition
          </div>
          <div className="flex flex-wrap gap-1.5">
            {available.map((f) => (
              <button
                key={f}
                type="button"
                onClick={() => onAddField(f)}
                className="rounded-full border border-slate-200 bg-white px-3 py-1 text-xs text-slate-700 hover:border-emerald-400 hover:text-emerald-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500 dark:hover:text-emerald-300"
              >
                + {FIELD_DEFS[f].label}
              </button>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}

/* ----------------------------------------------------- */
/* Action payload editor (unchanged)                     */
/* ----------------------------------------------------- */

function ActionPayloadEditor({ action, value, onChange }) {
  if (!action) return null;

  const v = value ?? {};
  const set = (k, val) => onChange({ ...v, [k]: val });

  if (action === "send_whatsapp") {
    return (
      <div className="grid gap-4 md:grid-cols-2">
        <Field label="WhatsApp template name">
          <input className={inputCls} value={v.template ?? ""} onChange={(e) => set("template", e.target.value)} />
        </Field>
        <Field label="Locale (e.g. en_US)">
          <input className={inputCls} value={v.locale ?? ""} onChange={(e) => set("locale", e.target.value)} />
        </Field>
        <Field label="Params (one per line, order = {{1}}, {{2}}, …)" hint="Used for body variables">
          <textarea
            className={`${inputCls} h-24 font-mono text-xs md:col-span-2`}
            value={(v.params ?? []).join("\n")}
            onChange={(e) => set("params", e.target.value.split("\n").filter(Boolean))}
          />
        </Field>
      </div>
    );
  }

  if (action === "send_email") {
    return (
      <div className="grid gap-4">
        <Field label="Subject">
          <input className={inputCls} value={v.subject ?? ""} onChange={(e) => set("subject", e.target.value)} />
        </Field>
        <Field label="HTML body">
          <textarea className={`${inputCls} h-32 font-mono text-xs`} value={v.html ?? ""} onChange={(e) => set("html", e.target.value)} />
        </Field>
      </div>
    );
  }

  if (action === "send_sms") {
    return (
      <Field label="SMS message (<= 160 chars)">
        <textarea className={`${inputCls} h-20`} value={v.message ?? ""} onChange={(e) => set("message", e.target.value)} />
      </Field>
    );
  }

  if (action === "webhook") {
    return (
      <Field label="Webhook URL">
        <input className={inputCls} value={v.url ?? ""} onChange={(e) => set("url", e.target.value)} />
      </Field>
    );
  }

  return (
    <Field label="Action payload (JSON)">
      <textarea
        className={`${inputCls} h-24 font-mono text-xs`}
        value={JSON.stringify(v)}
        onChange={(e) => { try { onChange(JSON.parse(e.target.value)); } catch {} }}
      />
    </Field>
  );
}

function Field({ label, hint, children }) {
  return (
    <label className="block">
      <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">{label}</span>
      <div className="mt-1">{children}</div>
      {hint && <span className="text-xs text-slate-500 dark:text-slate-500">{hint}</span>}
    </label>
  );
}

const inputCls =
  "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none " +
  "focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/30 " +
  "dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100";

function emptyDraft() {
  return {
    name: "",
    is_active: true,
    event: "",
    condition: {},
    action: "",
    payload: {},
    delay_minutes: 0,
  };
}
