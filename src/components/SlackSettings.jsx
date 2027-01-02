import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { slackState } from "../lib/slack";

const CHANNEL_LABEL = {
  content:   "Content channel",
  marketing: "Marketing & Sales channel",
  shops:     "Best shops channel",
};

const CHANNEL_DESC = {
  content:   "Notifications about creator submissions, edits, comments, approvals, and rejections.",
  marketing: "Notifications about new leads, ad-form webhooks, and clients.",
  shops:     "Once a day, the best scored shops that nobody wrote to yet, with the reason. Goes to the marketing and sales channel unless you enter another address.",
};

export default function SlackSettings() {
  const [channels, setChannels] = useState([]);
  const [loading, setLoading]   = useState(true);
  const [err, setErr]           = useState("");

  useEffect(() => { load(); }, []);

  async function load() {
    setLoading(true); setErr("");
    try {
      const r = await api.get("/admin/slack");
      setChannels(Array.isArray(r) ? r : []);
    } catch (e) {
      setErr(e.body?.message ?? e.message);
    } finally { setLoading(false); }
  }

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header className="mb-4">
        <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Slack notifications</h3>
        <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
          Pick which steps in each module post to Slack. Three channels are available:
          one for content, one for marketing and sales, one for the best shops found.
        </p>
      </header>

      {err     && <p className="mb-3 text-sm text-rose-600 dark:text-rose-400">{err}</p>}
      {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}

      <div className="space-y-5">
        {channels.map((c) => (
          <ChannelCard key={c.channel} initial={c} onSaved={load} />
        ))}
      </div>
    </section>
  );
}

function ChannelCard({ initial, onSaved }) {
  const [enabled, setEnabled]       = useState(initial.enabled);
  const [webhookUrl, setWebhookUrl] = useState(initial.webhook_url ?? "");
  const [events, setEvents]         = useState(new Set(initial.events ?? []));
  const [busy, setBusy]   = useState(false);
  const [msg, setMsg]     = useState("");
  const [err, setErr]     = useState("");

  function toggle(key) {
    setEvents((prev) => {
      const next = new Set(prev);
      if (next.has(key)) next.delete(key); else next.add(key);
      return next;
    });
  }

  async function save() {
    setBusy(true); setMsg(""); setErr("");
    try {
      await api.patch(`/admin/slack/${initial.channel}`, {
        enabled,
        webhook_url: webhookUrl.trim() || null,
        events:      [...events],
      });
      setMsg("Saved.");
      setTimeout(() => setMsg((m) => (m === "Saved." ? "" : m)), 1500);
      onSaved?.();
    } catch (e) {
      setErr(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally { setBusy(false); }
  }

  async function test() {
    setBusy(true); setMsg(""); setErr("");
    try {
      const r = await api.post(`/admin/slack/${initial.channel}/test`);
      setMsg(r.message || "Test message sent.");
    } catch (e) {
      setErr(e.body?.message ?? e.message);
    } finally { setBusy(false); }
  }

  const address = slackState(initial, webhookUrl);
  const all   = initial.available_events ?? [];
  const allOn = all.length > 0 && all.every((e) => events.has(e.key));

  return (
    <div className="rounded-lg border border-slate-200 p-4 dark:border-slate-800">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <div className="flex items-center gap-2">
            <h4 className="text-sm font-semibold text-slate-900 dark:text-slate-100">
              {CHANNEL_LABEL[initial.channel] ?? initial.channel}
            </h4>
            <span className={
              "rounded-full px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide " +
              (enabled
                ? "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300"
                : "bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400")
            }>
              {enabled ? "On" : "Off"}
            </span>
          </div>
          <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-500">
            {CHANNEL_DESC[initial.channel] ?? ""}
          </p>
        </div>

        <label className="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
          <input type="checkbox" checked={enabled} onChange={(e) => setEnabled(e.target.checked)}
            className="accent-brand-600" />
          Enabled
        </label>
      </div>

      <div className="mt-3">
        <label className="block">
          <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">Webhook URL</span>
          <input type="url" value={webhookUrl} onChange={(e) => setWebhookUrl(e.target.value)}
            aria-describedby={`slack-${initial.channel}`}
            placeholder={initial.channel === "shops" ? "Empty: the marketing and sales channel" : "https://hooks.slack.com/services/…"}
            className="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" />
        </label>
        <p id={`slack-${initial.channel}`} className={"mt-1 text-xs " + (address.warn ? "text-rose-600 dark:text-rose-400" : "text-slate-500")}>{address.note}</p>
      </div>

      <div className="mt-3">
        <div className="flex items-center justify-between">
          <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
            Steps that send to Slack
          </span>
          <button type="button"
            onClick={() => setEvents(allOn ? new Set() : new Set(all.map((e) => e.key)))}
            className="text-[11px] text-brand-600 hover:text-brand-500 dark:text-brand-400">
            {allOn ? "Clear all" : "Select all"}
          </button>
        </div>
        <ul className="mt-2 grid gap-1.5 sm:grid-cols-2">
          {all.map((e) => (
            <li key={e.key}>
              <label className="flex cursor-pointer items-center gap-2 rounded-md border border-slate-200 px-2 py-1.5 text-xs text-slate-700 hover:border-brand-400 dark:border-slate-800 dark:text-slate-300 dark:hover:border-brand-600">
                <input type="checkbox" checked={events.has(e.key)} onChange={() => toggle(e.key)}
                  className="accent-brand-600" />
                <span className="flex-1">{e.label}</span>
                <code className="text-[10px] text-slate-400">{e.key}</code>
              </label>
            </li>
          ))}
        </ul>
      </div>

      {msg && <p className="mt-3 text-xs text-emerald-600 dark:text-emerald-400">{msg}</p>}
      {err && <p className="mt-3 text-xs text-rose-600 dark:text-rose-400">{err}</p>}

      <div className="mt-4 flex items-center justify-end gap-2">
        <button onClick={test} disabled={busy || !address.canTest}
          title={address.canTest ? "Send a test message to this channel" : address.note}
          className="rounded-md bg-sky-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-sky-500 disabled:opacity-50">
          Send test
        </button>
        <button onClick={save} disabled={busy}
          className="rounded-md bg-press px-3 py-1.5 text-xs font-medium text-onpress hover:bg-press-over disabled:opacity-50">
          {busy ? "Saving…" : "Save"}
        </button>
      </div>
    </div>
  );
}
