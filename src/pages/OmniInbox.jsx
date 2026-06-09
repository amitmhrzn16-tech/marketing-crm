import { useEffect, useState } from "react";
import { api } from "../lib/api";
import ComposeMessageDialog from "../components/ComposeMessageDialog.jsx";

function SyncButton({ clientId, onDone }) {
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");
  async function run() {
    setBusy(true); setErr("");
    try {
      const r = await api.post(`/clients/${clientId}/messages/sync-whatchimp`);
      onDone?.();
      if (r?.imported === 0) setErr("No new messages.");
    } catch (e) {
      setErr(e.body?.message ?? e.message);
    } finally {
      setBusy(false);
      if (err) setTimeout(() => setErr(""), 2500);
    }
  }
  return (
    <div className="flex items-center gap-2">
      {err && <span className="text-xs text-rose-600 dark:text-rose-400">{err}</span>}
      <button
        onClick={run}
        disabled={busy}
        className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700 hover:border-emerald-400 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
        title="Pull latest Whatchimp conversation into this thread"
      >
        {busy ? "Syncing…" : "↻ Sync"}
      </button>
    </div>
  );
}

const CHANNELS = [
  { value: "",         label: "All channels" },
  { value: "email",    label: "Email" },
  { value: "sms",      label: "SMS" },
  { value: "whatsapp", label: "WhatsApp" },
];

export default function OmniInbox() {
  const [threads, setThreads]       = useState([]);
  const [selected, setSelected]     = useState(null);
  const [thread, setThread]         = useState({ client: null, messages: [] });
  const [channel, setChannel]       = useState("");
  const [loadingList, setLoadingList] = useState(true);
  const [loadingThread, setLoadingThread] = useState(false);
  const [error, setError] = useState("");
  const [compose, setCompose] = useState(false);

  useEffect(() => { loadList(); }, []);
  useEffect(() => { if (selected) loadThread(); /* eslint-disable-next-line */ }, [selected, channel]);

  async function loadList() {
    setLoadingList(true);
    try {
      const res = await api.get("/messages/omni");
      setThreads(res.threads ?? []);
      if (!selected && res.threads?.length) setSelected(res.threads[0].id);
    } catch (e) { setError(e.message); }
    finally     { setLoadingList(false); }
  }

  async function loadThread() {
    if (!selected) return;
    setLoadingThread(true);
    try {
      const p = new URLSearchParams();
      if (channel) p.set("channel", channel);
      const res = await api.get(`/clients/${selected}/messages?${p}`);
      setThread(res);
    } catch (e) { setError(e.message); }
    finally     { setLoadingThread(false); }
  }

  return (
    <div className="flex flex-col lg:flex-row lg:h-[calc(100vh-3.5rem)]">
      <aside className="flex w-full lg:w-80 lg:shrink-0 flex-col border-b lg:border-b-0 lg:border-r border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900/40">
        <div className="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-900 dark:border-slate-800 dark:text-slate-100">
          Omni Inbox
        </div>
        <div className="flex-1 overflow-y-auto">
          {loadingList && <p className="p-4 text-sm text-slate-500 dark:text-slate-500">Loading…</p>}
          {!loadingList && threads.length === 0 && (
            <p className="p-4 text-sm text-slate-500 dark:text-slate-500">No clients yet.</p>
          )}
          {threads.map((t) => {
            const active = selected === t.id;
            return (
              <button
                key={t.id}
                onClick={() => setSelected(t.id)}
                className={
                  "flex w-full flex-col items-start gap-0.5 border-b border-slate-100 px-4 py-3 text-left dark:border-slate-800/60 " +
                  (active ? "bg-emerald-50 dark:bg-emerald-950/30" : "hover:bg-slate-50 dark:hover:bg-slate-900")
                }
              >
                <span className="text-sm font-medium text-slate-900 dark:text-slate-100">{t.name}</span>
                <span className="truncate text-xs text-slate-500 dark:text-slate-500">{t.email ?? t.mobile ?? "—"}</span>
                <span className="text-[10px] text-slate-400 dark:text-slate-500">
                  {t.msg_count ?? 0} messages {t.last_msg_at ? `· ${new Date(t.last_msg_at).toLocaleString()}` : ""}
                </span>
              </button>
            );
          })}
        </div>
      </aside>

      <section className="flex min-w-0 flex-1 flex-col">
        <header className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
          <div>
            <div className="text-sm font-semibold text-slate-900 dark:text-slate-100">
              {thread.client?.name ?? "Select a conversation"}
            </div>
            {thread.client && (
              <div className="text-xs text-slate-500 dark:text-slate-500">
                {thread.client.email} · {thread.client.mobile}
              </div>
            )}
          </div>
          <div className="flex items-center gap-2">
            <select
              value={channel}
              onChange={(e) => setChannel(e.target.value)}
              className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
            >
              {CHANNELS.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
            </select>
            {thread.client && (
              <>
                <SyncButton clientId={thread.client.id} onDone={() => { loadThread(); loadList(); }} />
                <button
                  onClick={() => setCompose(true)}
                  className="rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-500"
                >
                  ＋ Compose
                </button>
              </>
            )}
          </div>
        </header>

        <div className="flex-1 space-y-2 overflow-y-auto p-5">
          {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}
          {loadingThread && <p className="text-sm text-slate-500 dark:text-slate-500">Loading thread…</p>}
          {!loadingThread && thread.messages.length === 0 && thread.client && (
            <p className="text-sm text-slate-500 dark:text-slate-500">No messages yet on this filter.</p>
          )}

          {thread.messages.map((m) => {
            const out = m.direction === "out";
            return (
              <div key={m.id} className={`flex ${out ? "justify-end" : "justify-start"}`}>
                <div className={
                  "max-w-[70%] rounded-2xl px-3 py-2 text-sm " +
                  (out
                    ? "bg-emerald-600 text-white"
                    : "bg-slate-100 text-slate-900 dark:bg-slate-800 dark:text-slate-100")
                }>
                  <div className={"mb-0.5 text-[10px] uppercase tracking-wide " + (out ? "text-emerald-100" : "text-slate-500")}>
                    {m.channel}{m.user?.name ? ` · ${m.user.name}` : ""}
                  </div>
                  <div className="whitespace-pre-wrap">
                    {m.body ?? (m.template ? <em className="opacity-80">[template: {m.template}]</em> : <em>—</em>)}
                  </div>
                  <div className={"mt-0.5 text-[10px] " + (out ? "text-emerald-100" : "text-slate-500 dark:text-slate-400")}>
                    {new Date(m.sent_at ?? m.created_at).toLocaleString()}
                    {m.status === "failed" && <span className="ml-2 text-rose-300">· failed</span>}
                    {m.opened_at && <span className="ml-2">· opened</span>}
                    {m.clicked_at && <span className="ml-2">· clicked</span>}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      </section>

      {compose && thread.client && (
        <ComposeMessageDialog
          client={thread.client}
          onClose={() => setCompose(false)}
          onSent={() => { loadThread(); loadList(); }}
        />
      )}
    </div>
  );
}
