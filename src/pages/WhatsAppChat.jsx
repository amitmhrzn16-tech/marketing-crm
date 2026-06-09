import { useEffect, useRef, useState } from "react";
import { api } from "../lib/api";

export default function WhatsAppChat() {
  const [leads, setLeads]         = useState([]);
  const [selectedId, setSelected] = useState(null);
  const [thread, setThread]       = useState({ lead: null, messages: [] });
  const [loadingT, setLoadingT]   = useState(false);
  const [body, setBody]           = useState("");
  const [busy, setBusy]           = useState(false);
  const [error, setError]         = useState("");
  const scrollRef                  = useRef(null);

  useEffect(() => {
    api.get("/leads?per_page=200")
      .then((r) => {
        const withPhone = (r.data ?? []).filter((l) => !!l.phone);
        setLeads(withPhone);
        if (withPhone.length > 0 && !selectedId) setSelected(withPhone[0].id);
      })
      .catch((e) => setError(e.message));
    // eslint-disable-next-line
  }, []);

  useEffect(() => { if (selectedId) loadThread(); /* eslint-disable-next-line */ }, [selectedId]);

  useEffect(() => {
    if (scrollRef.current) scrollRef.current.scrollTop = scrollRef.current.scrollHeight;
  }, [thread.messages.length]);

  async function loadThread() {
    setLoadingT(true); setError("");
    try {
      const r = await api.get(`/leads/${selectedId}/messages/whatsapp`);
      setThread(r);
    } catch (e) { setError(e.message); }
    finally     { setLoadingT(false); }
  }

  async function send(e) {
    e.preventDefault();
    if (!body.trim() || !selectedId) return;
    setBusy(true); setError("");
    try {
      const msg = await api.post(`/leads/${selectedId}/messages/whatsapp`, { body });
      setThread((t) => ({ ...t, messages: [...t.messages, msg] }));
      setBody("");
    } catch (e) {
      setError(e.body?.message ?? e.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="flex flex-col lg:flex-row lg:h-[calc(100vh-3.5rem)]">
      {/* Lead list */}
      <aside className="flex w-full lg:w-72 lg:shrink-0 flex-col border-b lg:border-b-0 lg:border-r border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900/40">
        <div className="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-900 dark:border-slate-800 dark:text-slate-100">
          Conversations
        </div>
        <div className="flex-1 overflow-y-auto">
          {leads.length === 0 && (
            <p className="p-4 text-sm text-slate-500 dark:text-slate-500">No leads with a phone number.</p>
          )}
          {leads.map((l) => {
            const active = l.id === selectedId;
            return (
              <button
                key={l.id}
                onClick={() => setSelected(l.id)}
                className={
                  "flex w-full flex-col items-start border-b border-slate-100 px-4 py-3 text-left transition-colors dark:border-slate-800/60 " +
                  (active
                    ? "bg-emerald-50 dark:bg-emerald-950/40"
                    : "hover:bg-slate-50 dark:hover:bg-slate-900")
                }
              >
                <span className="text-sm font-medium text-slate-900 dark:text-slate-100">{l.name}</span>
                <span className="truncate text-xs text-slate-500 dark:text-slate-500">{l.phone}</span>
              </button>
            );
          })}
        </div>
      </aside>

      {/* Thread */}
      <section className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
          <div>
            <div className="text-sm font-semibold text-slate-900 dark:text-slate-100">
              {thread.lead?.name ?? "Select a conversation"}
            </div>
            {thread.lead?.phone && (
              <div className="text-xs text-slate-500 dark:text-slate-500">{thread.lead.phone}</div>
            )}
          </div>
        </header>

        <div ref={scrollRef} className="flex-1 space-y-2 overflow-y-auto p-5">
          {loadingT && <p className="text-sm text-slate-500 dark:text-slate-500">Loading thread…</p>}
          {!loadingT && thread.messages.length === 0 && thread.lead && (
            <p className="text-sm text-slate-500 dark:text-slate-500">No messages yet — send one below.</p>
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
                  {m.body ?? (m.template ? <em className="opacity-80">[template: {m.template}]</em> : <em>—</em>)}
                  <div className={"mt-0.5 text-[10px] " + (out ? "text-emerald-100" : "text-slate-500 dark:text-slate-400")}>
                    {new Date(m.sent_at ?? m.created_at).toLocaleString()}
                    {m.status === "failed" && <span className="ml-2 text-rose-300">· failed</span>}
                  </div>
                </div>
              </div>
            );
          })}
        </div>

        {error && <p className="px-5 pb-2 text-sm text-rose-600 dark:text-rose-400">{error}</p>}

        <form onSubmit={send} className="flex gap-2 border-t border-slate-200 p-3 dark:border-slate-800">
          <input
            value={body}
            onChange={(e) => setBody(e.target.value)}
            placeholder={thread.lead ? "Type a message…" : "Select a conversation first"}
            disabled={!thread.lead || busy}
            className="flex-1 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          />
          <button
            disabled={!thread.lead || busy || !body.trim()}
            className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-50"
          >
            {busy ? "Sending…" : "Send"}
          </button>
        </form>
      </section>
    </div>
  );
}
