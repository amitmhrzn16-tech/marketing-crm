import { useEffect, useRef, useState } from "react";
import { api } from "../lib/api";
import PlaceholderToolbar from "./PlaceholderToolbar.jsx";

const CHANNELS = [
  { value: "email",    label: "Email" },
  { value: "sms",      label: "SMS" },
  { value: "whatsapp", label: "WhatsApp" },
];

export default function ComposeMessageDialog({ client, onClose, onSent }) {
  const [channel, setChannel] = useState("email");
  const [subject, setSubject] = useState("");
  const [body, setBody]       = useState("");
  const [templateId, setTemplateId] = useState("");
  const [templates, setTemplates]   = useState([]);
  const [waTemplate, setWaTemplate] = useState("");
  const [waParams, setWaParams]     = useState("");
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");
  const [ok, setOk]     = useState("");
  const subjectRef      = useRef(null);
  const bodyRef         = useRef(null);

  useEffect(() => {
    api.get("/admin/email-templates").then(setTemplates).catch(() => {});
  }, []);

  // When an email template is picked, prefill subject + body.
  useEffect(() => {
    if (!templateId) return;
    const t = templates.find((x) => x.id === Number(templateId));
    if (t) {
      setSubject(t.subject ?? "");
      setBody(t.body_html ?? "");
    }
  }, [templateId, templates]);

  async function submit(e) {
    e.preventDefault();

    const usingWaTemplate = channel === "whatsapp" && waTemplate.trim();
    if (!body.trim() && !templateId && !usingWaTemplate) {
      setErr("Write something, pick a template, or give a WhatsApp template name.");
      return;
    }
    setBusy(true); setErr(""); setOk("");
    try {
      const payload = {
        channel,
        client_ids: [client.id],
        body,
      };
      if (channel === "email") {
        payload.subject = subject || "(no subject)";
        if (templateId) payload.template_id = Number(templateId);
      }
      if (channel === "whatsapp" && usingWaTemplate) {
        payload.template = waTemplate.trim();
        payload.params = waParams
          .split(/\r?\n/)
          .map((s) => s.trim())
          .filter(Boolean);
      }

      const res = await api.post("/messages/bulk", payload);
      if (res.sent > 0) {
        setOk(`Queued ${res.sent} message${res.sent > 1 ? "s" : ""}.`);
        onSent?.();
        setTimeout(() => { onClose(); }, 700);
      } else {
        const first = (res.records || [])[0];
        const reason = first?.error || "Provider returned no success.";
        setErr(reason);
      }
    } catch (e) {
      setErr(e.body?.message ?? e.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form
        onSubmit={submit}
        className="w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk"
      >
        <div className="flex items-center justify-between">
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">
            Message {client.name}
          </h3>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </div>

        <div className="flex flex-wrap gap-1">
          {CHANNELS.map((c) => {
            const active = channel === c.value;
            return (
              <button
                key={c.value} type="button"
                onClick={() => setChannel(c.value)}
                className={
                  "rounded-full border px-3 py-1 text-sm transition " +
                  (active
                    ? "border-emerald-500 bg-emerald-600 text-white"
                    : "border-slate-300 bg-white text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500")
                }
              >
                {c.label}
              </button>
            );
          })}
        </div>

        <div className="text-xs text-slate-500 dark:text-slate-500">
          {channel === "email"
            ? <>Sending to <code>{client.email}</code></>
            : <>Sending to <code>{client.mobile}</code></>}
        </div>

        {channel === "email" && (
          <>
            <Field label="Template (optional)">
              <select value={templateId} onChange={(e) => setTemplateId(e.target.value)} className={inputCls}>
                <option value="">— No template —</option>
                {templates.map((t) => (
                  <option key={t.id} value={t.id}>{t.name}</option>
                ))}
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

        {channel === "whatsapp" && (
          <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-700/40 dark:bg-amber-900/20 dark:text-amber-200">
            <div className="font-medium">WhatsApp 24-hour rule</div>
            <p className="mt-1 text-[11px]">
              Free-text only works if this contact messaged you in the last 24h. Otherwise fill in an approved
              template name below (params one per line, in order for <code>{'{{1}}, {{2}}, …'}</code>).
            </p>
          </div>
        )}

        {channel === "whatsapp" && (
          <>
            <Field label="Approved WhatsApp template — ID or name">
              <input
                value={waTemplate}
                onChange={(e) => setWaTemplate(e.target.value)}
                placeholder="e.g. 340329 (Whatchimp template_id)"
                className={inputCls}
              />
            </Field>
            {waTemplate.trim() && (
              <Field label="Template params (one per line)">
                <textarea
                  rows={3}
                  value={waParams}
                  onChange={(e) => setWaParams(e.target.value)}
                  placeholder={"Customer Name\nExtra param"}
                  className={`${inputCls} font-mono text-xs`}
                />
              </Field>
            )}
          </>
        )}

        {!(channel === "whatsapp" && waTemplate.trim()) && (
          <Field label={channel === "email" ? "Body (HTML OK)" : "Message body (plain text — HTML stripped before send)"}>
            <textarea
              ref={bodyRef}
              rows={6}
              value={body}
              onChange={(e) => setBody(e.target.value)}
              className={`${inputCls} ${channel === "email" ? "font-mono text-xs" : ""}`}
              placeholder={
                channel === "sms"      ? "Short SMS (≤ 160 chars typical)" :
                channel === "whatsapp" ? "Free-text — only works in 24h reply window" :
                                         "HTML body…"
              }
            />
            <div className="mt-1.5">
              <PlaceholderToolbar value={body} onChange={setBody} targetRef={bodyRef} />
            </div>
          </Field>
        )}

        {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}
        {ok  && <p className="text-sm text-emerald-600 dark:text-emerald-400">{ok}</p>}

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose} className="rounded-md bg-slate-100 px-4 py-2 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
            Cancel
          </button>
          <button disabled={busy} className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
            {busy ? "Sending…" : `Send ${channel}`}
          </button>
        </div>
      </form>
    </div>
  );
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
