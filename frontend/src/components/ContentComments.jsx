import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";

export default function ContentComments({ scheduleId, onCountChange }) {
  const { user } = useAuth();
  const [items, setItems] = useState([]);
  const [text, setText]   = useState("");
  const [busy, setBusy]   = useState(false);
  const [err, setErr]     = useState("");

  useEffect(() => { load(); /* eslint-disable-next-line */ }, [scheduleId]);

  async function load() {
    setErr("");
    try {
      const r = await api.get(`/content/schedules/${scheduleId}/comments`);
      setItems(Array.isArray(r) ? r : []);
      onCountChange?.(Array.isArray(r) ? r.length : 0);
    } catch (e) {
      setErr(e.body?.message ?? e.message);
    }
  }

  async function add(e) {
    e.preventDefault();
    if (!text.trim()) return;
    setBusy(true); setErr("");
    try {
      await api.post(`/content/schedules/${scheduleId}/comments`, { body: text.trim() });
      setText("");
      await load();
    } catch (e) {
      setErr(e.body?.message ?? e.message);
    } finally {
      setBusy(false);
    }
  }

  async function remove(id) {
    if (!confirm("Delete this comment?")) return;
    setBusy(true); setErr("");
    try {
      await api.del(`/content/schedules/${scheduleId}/comments/${id}`);
      await load();
    } catch (e) {
      setErr(e.body?.message ?? e.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="rounded-md border border-slate-200 p-3 dark:border-slate-800">
      <div className="mb-2 flex items-center justify-between">
        <div className="flex items-center gap-2 text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
          <CommentIcon className="h-4 w-4 text-slate-500" />
          Review comments
        </div>
        <span className="text-[10px] text-slate-500">
          {items.length} {items.length === 1 ? "comment" : "comments"}
        </span>
      </div>

      <ul className="mb-3 space-y-2">
        {items.length === 0 && (
          <li className="text-xs text-slate-500 dark:text-slate-500">
            No comments yet — leave feedback below if changes are needed.
          </li>
        )}
        {items.map((c) => (
          <li key={c.id} className="rounded-md bg-slate-50 px-3 py-2 dark:bg-slate-900/40">
            <div className="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
              <span>
                <strong className="text-slate-700 dark:text-slate-200">{c.user?.name ?? "—"}</strong>
                {c.user?.role && (
                  <span className="ml-1 rounded bg-slate-200 px-1.5 py-0.5 text-[9px] uppercase text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                    {String(c.user.role).replace("_", " ")}
                  </span>
                )}
                <span className="ml-2">{new Date(c.created_at).toLocaleString()}</span>
              </span>
              {(c.user_id === user.id || user.role === "admin") && (
                <button onClick={() => remove(c.id)} className="text-rose-500 hover:text-rose-400">
                  Delete
                </button>
              )}
            </div>
            <div className="mt-0.5 whitespace-pre-wrap text-sm text-slate-800 dark:text-slate-200">
              {c.body}
            </div>
          </li>
        ))}
      </ul>

      <form onSubmit={add} className="space-y-2">
        <textarea
          rows={2}
          value={text}
          onChange={(e) => setText(e.target.value)}
          placeholder="Leave a review note or change request…"
          className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
        />
        {err && <p className="text-xs text-rose-600 dark:text-rose-400">{err}</p>}
        <div className="flex justify-end">
          <button
            disabled={busy || !text.trim()}
            className="rounded-md bg-emerald-600 px-3 py-1 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50"
          >
            {busy ? "Posting…" : "Post comment"}
          </button>
        </div>
      </form>
    </section>
  );
}

export function CommentIcon({ className = "h-4 w-4" }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"
         strokeLinecap="round" strokeLinejoin="round" className={className} aria-hidden="true">
      <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
    </svg>
  );
}

export function CommentBadge({ count, className = "" }) {
  if (!count) return null;
  return (
    <span
      title={`${count} review comment${count === 1 ? "" : "s"}`}
      className={`inline-flex items-center gap-0.5 rounded-full bg-indigo-100 px-1.5 py-0.5 text-[10px] font-medium text-indigo-700 dark:bg-indigo-700/30 dark:text-indigo-300 ${className}`}
    >
      <CommentIcon className="h-3 w-3" />
      {count}
    </span>
  );
}
