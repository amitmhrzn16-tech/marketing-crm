import { useEffect, useMemo, useRef, useState } from "react";
import { api } from "../lib/api";
import PlaceholderToolbar from "./PlaceholderToolbar.jsx";

const CHANNELS = [
  { value: "email",    label: "Email",    field: "email"  },
  { value: "sms",      label: "SMS",      field: "mobile" },
  { value: "whatsapp", label: "WhatsApp", field: "mobile" },
];

export default function BulkSendDialog({ clientIds = [], onClose, onSent }) {
  const existingMode = clientIds.length > 0;
  const [mode, setMode]       = useState(existingMode ? "existing" : "adhoc");
  const [channel, setChannel] = useState("email");
  const [subject, setSubject] = useState("");
  const [body, setBody]       = useState("");
  const [templateId, setTemplateId] = useState("");
  const [waTemplate, setWaTemplate] = useState("");
  const [waParams, setWaParams]     = useState("");
  const [adhoc, setAdhoc]     = useState("");
  const [templates, setTemplates]   = useState([]);
  const [allClients, setAllClients] = useState([]);  // full list for pick-more
  const [picked, setPicked]         = useState(new Set(clientIds));
  const [search, setSearch]         = useState("");
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");
  const [ok, setOk]     = useState("");
  const subjectRef      = useRef(null);
  const bodyRef         = useRef(null);

  useEffect(() => {
    api.get("/admin/email-templates").then(setTemplates).catch(() => {});
    api.get("/clients?per_page=200").then((r) => setAllClients(r.data ?? [])).catch(() => {});
  }, []);

  useEffect(() => {
    if (!templateId) return;
    const t = templates.find((x) => x.id === Number(templateId));
    if (t) { setSubject(t.subject ?? ""); setBody(t.body_html ?? ""); }
  }, [templateId, templates]);

  const chanField = CHANNELS.find((c) => c.value === channel)?.field ?? "email";
  const selectedClients = useMemo(
    () => allClients.filter((c) => picked.has(c.id)),
    [allClients, picked]
  );
  const searchMatches = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return [];
    return allClients
      .filter((c) => !picked.has(c.id))
      .filter((c) =>
        (c.name ?? "").toLowerCase().includes(q) ||
        (c.email ?? "").toLowerCase().includes(q) ||
        (c.mobile ?? "").toLowerCase().includes(q)
      )
      .slice(0, 10);
  }, [allClients, picked, search]);

  const missingContact = selectedClients.filter((c) => !c[chanField]);

  function togglePick(id) {
    const next = new Set(picked);
    if (next.has(id)) next.delete(id); else next.add(id);
    setPicked(next);
  }

  async function submit(e) {
    e.preventDefault();
    setBusy(true); setErr(""); setOk("");
    try {
      let res;
      if (mode === "existing") {
        if (picked.size === 0) throw new Error("Select at least one client.");
        const payload = { channel, client_ids: Array.from(picked), body };
        if (channel === "email") {
          payload.subject = subject || "(no subject)";
          if (templateId) payload.template_id = Number(templateId);
        }
        if (channel === "whatsapp" && waTemplate.trim()) {
          payload.template = waTemplate.trim();
          payload.params   = parseParams(waParams);
        }
        res = await api.post("/messages/bulk", payload);
      } else {
        const recipients = adhoc
          .split(/[,\n;]+/).map((r) => r.trim()).filter(Boolean);
        if (recipients.length === 0) { setErr("Paste at least one email or phone number."); setBusy(false); return; }
        const payload = { channel, recipients, body };
        if (channel === "email") payload.subject = subject || "(no subject)";
        if (channel === "whatsapp" && waTemplate.trim()) {
          payload.template = waTemplate.trim();
          payload.params   = parseParams(waParams);
        }
        res = await api.post("/messages/bulk-adhoc", payload);
      }

      const parts = [];
      if (res.sent > 0)   parts.push(`${res.sent} sent`);
      if (res.failed > 0) parts.push(`${res.failed} failed`);
      setOk(parts.join(" · ") || "No recipients processed.");
      onSent?.();
      if (res.sent > 0 && res.failed === 0) setTimeout(onClose, 800);
      if (res.failed > 0) {
        const firstErr = (res.records || []).find((r) => r?.status === "failed")?.error;
        if (firstErr) setErr(firstErr);
      }
    } catch (e) {
      setErr(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form onSubmit={submit} className="w-full max-w-2xl mx-4 max-h-[90vh] overflow-y-auto space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk">
        <div className="flex items-center justify-between">
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Bulk send</h3>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </div>

        {/* Mode toggle */}
        <div className="flex gap-1 rounded-md border border-slate-200 p-0.5 text-xs dark:border-slate-800">
          {[["existing", "Existing clients"], ["adhoc", "Ad-hoc recipients"]].map(([k, l]) => (
            <button key={k} type="button" onClick={() => setMode(k)}
              className={"flex-1 rounded px-3 py-1.5 " + (mode === k ? "bg-emerald-600 text-white" : "text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800")}>
              {l}
            </button>
          ))}
        </div>

        {/* Channel */}
        <div className="flex flex-wrap gap-1">
          {CHANNELS.map((c) => (
            <button key={c.value} type="button" onClick={() => setChannel(c.value)}
              className={"rounded-full border px-3 py-1 text-sm " + (channel === c.value
                ? "border-emerald-500 bg-emerald-600 text-white"
                : "border-slate-300 bg-white text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300")}>
              {c.label}
            </button>
          ))}
        </div>

        {/* Existing clients picker */}
        {mode === "existing" && (
          <>
            <div className="rounded-lg border border-slate-200 dark:border-slate-800">
              <div className="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-3 py-2 text-xs dark:border-slate-800 dark:bg-slate-950/40">
                <span className="font-medium text-slate-700 dark:text-slate-300">
                  Recipients ({selectedClients.length})
                </span>
                {missingContact.length > 0 && (
                  <span className="text-rose-600 dark:text-rose-400">
                    ⚠ {missingContact.length} missing {chanField}
                  </span>
                )}
              </div>
              <div className="max-h-48 overflow-y-auto">
                {selectedClients.length === 0 && (
                  <p className="p-3 text-xs text-slate-500 dark:text-slate-500">No clients selected — search below to add.</p>
                )}
                {selectedClients.map((c) => (
                  <div key={c.id} className="flex items-center justify-between border-b border-slate-100 px-3 py-2 text-sm last:border-b-0 dark:border-slate-800/50">
                    <div className="min-w-0">
                      <div className="truncate font-medium text-slate-900 dark:text-slate-100">{c.name}</div>
                      <div className="truncate text-xs text-slate-500 dark:text-slate-500">
                        <span className={chanField === "email"  ? "text-emerald-600 dark:text-emerald-400" : ""}>{c.email ?? "—"}</span>
                        <span className="px-1">·</span>
                        <span className={chanField === "mobile" ? "text-emerald-600 dark:text-emerald-400" : ""}>{c.mobile ?? "—"}</span>
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      {!c[chanField] && <span className="text-[10px] text-rose-600 dark:text-rose-400">missing {chanField}</span>}
                      <button type="button" onClick={() => togglePick(c.id)} className="text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">Remove</button>
                    </div>
                  </div>
                ))}
              </div>

              <div className="relative border-t border-slate-200 dark:border-slate-800">
                <input
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Search to add more clients…"
                  className="w-full border-0 bg-transparent px-3 py-2 text-sm text-slate-900 outline-none dark:text-slate-100"
                />
                {searchMatches.length > 0 && (
                  <div className="absolute left-0 right-0 top-full z-10 max-h-48 overflow-y-auto border-t border-slate-200 bg-white shadow-lg dark:border-slate-800 dark:bg-slate-900">
                    {searchMatches.map((c) => (
                      <button
                        key={c.id}
                        type="button"
                        onClick={() => { togglePick(c.id); setSearch(""); }}
                        className="flex w-full items-center justify-between border-b border-slate-100 px-3 py-2 text-left text-sm last:border-b-0 hover:bg-slate-50 dark:border-slate-800/50 dark:hover:bg-slate-800"
                      >
                        <span className="min-w-0 flex-1">
                          <div className="truncate font-medium text-slate-900 dark:text-slate-100">{c.name}</div>
                          <div className="truncate text-xs text-slate-500 dark:text-slate-500">{c.email ?? "—"} · {c.mobile ?? "—"}</div>
                        </span>
                        <span className="text-xs text-emerald-600 dark:text-emerald-400">+ Add</span>
                      </button>
                    ))}
                  </div>
                )}
              </div>

              {allClients.length > 0 && (
                <div className="flex gap-2 border-t border-slate-200 bg-slate-50 px-3 py-2 text-xs dark:border-slate-800 dark:bg-slate-950/40">
                  <button type="button" onClick={() => setPicked(new Set(allClients.map((c) => c.id)))} className="text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">
                    Select all ({allClients.length})
                  </button>
                  <button type="button" onClick={() => setPicked(new Set())} className="text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200">
                    Clear
                  </button>
                  <button type="button" onClick={() => setPicked(new Set(allClients.filter((c) => c[chanField]).map((c) => c.id)))} className="text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200">
                    Select all with {chanField}
                  </button>
                </div>
              )}
            </div>
          </>
        )}

        {/* Ad-hoc recipients */}
        {mode === "adhoc" && (
          <Field label={channel === "email" ? "Emails (comma, semicolon or newline separated)" : "Phone numbers"}>
            <textarea rows={4} value={adhoc} onChange={(e) => setAdhoc(e.target.value)}
              placeholder={channel === "email" ? "alice@example.com, bob@example.com" : "9861320969, 9779800000001"}
              className={`${inputCls} font-mono text-xs`} />
          </Field>
        )}

        {/* Email-specific */}
        {channel === "email" && (
          <>
            <Field label="Template (optional)">
              <select value={templateId} onChange={(e) => setTemplateId(e.target.value)} className={inputCls}>
                <option value="">— No template —</option>
                {templates.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
              </select>
            </Field>
            <Field label="Subject">
              <input ref={subjectRef} value={subject} onChange={(e) => setSubject(e.target.value)} className={inputCls} />
              <div className="mt-1.5">
                <PlaceholderToolbar value={subject} onChange={setSubject} targetRef={subjectRef} />
              </div>
            </Field>
          </>
        )}

        {/* WhatsApp-specific */}
        {channel === "whatsapp" && (
          <>
            <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-700/40 dark:bg-amber-900/20 dark:text-amber-200">
              Free-text only works inside WhatsApp's 24-hour reply window. For first contact, paste an approved <strong>template id</strong> (e.g. <code>340329</code>) below.
            </div>
            <Field label="WhatsApp template id or name (optional)">
              <input value={waTemplate} onChange={(e) => setWaTemplate(e.target.value)} placeholder="340329" className={inputCls} />
            </Field>
            {waTemplate.trim() && (
              <Field label="Template params (one per line)">
                <textarea rows={3} value={waParams} onChange={(e) => setWaParams(e.target.value)} className={`${inputCls} font-mono text-xs`} />
              </Field>
            )}
          </>
        )}

        {/* Body (hidden when WA template is used) */}
        {!(channel === "whatsapp" && waTemplate.trim()) && (
          <Field label={channel === "email" ? "Body (HTML OK)" : "Message body (plain text — HTML stripped before send)"}>
            <textarea ref={bodyRef} rows={5} value={body} onChange={(e) => setBody(e.target.value)}
              className={`${inputCls} ${channel === "email" ? "font-mono text-xs" : ""}`} />
            <div className="mt-1.5">
              <PlaceholderToolbar value={body} onChange={setBody} targetRef={bodyRef} />
            </div>
          </Field>
        )}

        {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}
        {ok  && <p className="text-sm text-emerald-600 dark:text-emerald-400">{ok}</p>}

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose} className="rounded-md bg-slate-100 px-4 py-2 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">Cancel</button>
          <button disabled={busy} className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
            {busy ? "Sending…" : mode === "existing" ? `Send to ${selectedClients.length}` : "Send ad-hoc"}
          </button>
        </div>
      </form>
    </div>
  );
}

function parseParams(s) {
  return s.split(/\r?\n/).map((x) => x.trim()).filter(Boolean);
}

const inputCls =
  "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none " +
  "focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/30 " +
  "dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100";

function Field({ label, children }) {
  return (
    <label className="block">
      <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">{label}</span>
      <div className="mt-1">{children}</div>
    </label>
  );
}
