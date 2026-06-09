import { useState } from "react";
import { api } from "../lib/api";
import ContentComments from "./ContentComments.jsx";

/**
 * Final pre-publish review dialog. Shows everything the creator entered so
 * an admin can confirm or push back before the post goes live.
 */
export default function ContentReviewDialog({ post, onClose, onChanged }) {
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");
  const [confirming, setConfirming] = useState(false);

  async function approve() {
    setBusy(true); setErr("");
    try {
      await api.patch(`/admin/content/schedules/${post.id}/approve`);
      onChanged?.();
    } catch (e) { setErr(e.body?.message ?? e.message); }
    finally    { setBusy(false); setConfirming(false); }
  }

  async function reject() {
    const reason = prompt(
      "What needs to change? This goes to the creator as the rejection reason.",
      ""
    );
    if (reason === null) return; // cancelled
    setBusy(true); setErr("");
    try {
      await api.patch(`/admin/content/schedules/${post.id}/reject`, { rejection_reason: reason });
      onChanged?.();
    } catch (e) { setErr(e.body?.message ?? e.message); }
    finally    { setBusy(false); }
  }

  const tags    = Array.isArray(post.hashtags) ? post.hashtags : [];
  const date    = post.scheduled_date ? String(post.scheduled_date).slice(0, 10) : "—";
  const time    = post.scheduled_time ? String(post.scheduled_time).slice(0, 5)  : "";
  const created = post.created_at ? new Date(post.created_at).toLocaleString() : "—";
  const updated = post.updated_at && post.updated_at !== post.created_at
    ? new Date(post.updated_at).toLocaleString()
    : null;

  const videoUrl = post.video_url || "";
  const isDirectVideo = /\.(mp4|webm|mov|m4v)(\?|$)/i.test(videoUrl);
  const mediaSrc = post.media?.path
    ? `/storage/${post.media.path}`
    : null;
  const mediaThumb = post.media?.thumbnail_path
    ? `/storage/${post.media.thumbnail_path}`
    : null;

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <div className="w-full max-w-3xl mx-4 max-h-[90vh] overflow-y-auto space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk">
        {/* ─── Header ─── */}
        <header className="flex items-start justify-between gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
          <div>
            <div className="flex items-center gap-2">
              <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide text-amber-700 dark:bg-amber-700/30 dark:text-amber-300">
                Final review before posting
              </span>
              <ApprovalChip status={post.approval_status} />
              <StatusChip value={post.status} />
            </div>
            <h3 className="mt-2 text-lg font-semibold text-slate-900 dark:text-slate-100">{post.title || "Untitled"}</h3>
            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-500">
              {post.creator?.name ?? "—"}
              {post.creator?.email && <span className="text-slate-400"> · {post.creator.email}</span>}
            </p>
          </div>
          <button onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </header>

        {/* ─── Schedule meta grid ─── */}
        <section className="grid grid-cols-2 gap-3 rounded-md border border-slate-200 bg-slate-50 p-3 text-xs dark:border-slate-800 dark:bg-slate-950/40 sm:grid-cols-4">
          <Meta label="Platform"  value={<span className="capitalize">{post.platform || "—"}</span>} />
          <Meta label="Date"      value={date} />
          <Meta label="Time"      value={time || "—"} />
          <Meta label="Status"    value={(post.status || "—").replace("_", " ")} />
          <Meta label="Created"   value={created} />
          {updated  && <Meta label="Last edit" value={updated} />}
          {post.approver?.name && (
            <Meta label="Reviewed by" value={post.approver.name} />
          )}
          {post.verified_at && (
            <Meta label="Verified" value={new Date(post.verified_at).toLocaleString()} />
          )}
        </section>

        {/* ─── Media preview ─── */}
        {(mediaSrc || mediaThumb || isDirectVideo) && (
          <section>
            <SectionLabel>Media</SectionLabel>
            <div className="overflow-hidden rounded-lg border border-slate-200 bg-black dark:border-slate-800">
              {isDirectVideo ? (
                <video src={videoUrl} controls className="max-h-[420px] w-full bg-black" />
              ) : post.media?.kind === "video" && mediaSrc ? (
                <video src={mediaSrc} controls className="max-h-[420px] w-full bg-black" />
              ) : mediaSrc ? (
                <img src={mediaSrc} alt={post.media?.file_name ?? "attachment"}
                     className="max-h-[420px] w-full object-contain" />
              ) : mediaThumb ? (
                <img src={mediaThumb} alt="thumbnail" className="max-h-[420px] w-full object-contain" />
              ) : null}
            </div>
            {post.media && (
              <p className="mt-1 text-[11px] text-slate-500 dark:text-slate-500">
                {post.media.file_name}
                {post.media.duration_seconds ? ` · ${post.media.duration_seconds}s` : ""}
                {post.media.mime_type ? ` · ${post.media.mime_type}` : ""}
              </p>
            )}
          </section>
        )}

        {/* ─── Caption / description ─── */}
        <section>
          <SectionLabel>Description / caption</SectionLabel>
          <div className="rounded-md border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-950/30">
            {post.caption ? (
              <pre className="whitespace-pre-wrap break-words font-sans text-slate-800 dark:text-slate-200">
                {post.caption}
              </pre>
            ) : (
              <p className="italic text-slate-500 dark:text-slate-500">No caption provided.</p>
            )}
          </div>
        </section>

        {/* ─── Hashtags ─── */}
        <section>
          <SectionLabel>Hashtags <span className="text-slate-400">({tags.length})</span></SectionLabel>
          {tags.length > 0 ? (
            <div className="flex flex-wrap gap-1.5">
              {tags.map((t) => (
                <span key={t}
                  className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">
                  #{t}
                </span>
              ))}
            </div>
          ) : (
            <p className="text-xs italic text-slate-500 dark:text-slate-500">None.</p>
          )}
        </section>

        {/* ─── Links ─── */}
        {(videoUrl || post.post_url || (Array.isArray(post.extra_links) && post.extra_links.length > 0)) && (
          <section>
            <SectionLabel>Links</SectionLabel>
            <div className="space-y-1 text-xs">
              {videoUrl && (
                <div>
                  <span className="text-slate-500">Video / asset: </span>
                  <a href={videoUrl} target="_blank" rel="noreferrer"
                     className="break-all text-emerald-600 hover:text-emerald-500 dark:text-emerald-400">
                    {videoUrl}
                  </a>
                </div>
              )}
              {post.post_url && (
                <div>
                  <span className="text-slate-500">Live post: </span>
                  <a href={post.post_url} target="_blank" rel="noreferrer"
                     className="break-all text-emerald-600 hover:text-emerald-500 dark:text-emerald-400">
                    {post.post_url}
                  </a>
                </div>
              )}
              {Array.isArray(post.extra_links) && post.extra_links.map((l, i) => (
                <div key={i}>
                  <span className="text-slate-500">{l.label || "Link"}: </span>
                  <a href={l.url} target="_blank" rel="noreferrer"
                     className="break-all text-emerald-600 hover:text-emerald-500 dark:text-emerald-400">
                    {l.url}
                  </a>
                </div>
              ))}
            </div>
          </section>
        )}

        {/* ─── Attachments ─── */}
        {Array.isArray(post.attachments) && post.attachments.length > 0 && (
          <section>
            <SectionLabel>Attachments <span className="text-slate-400">({post.attachments.length})</span></SectionLabel>
            <ul className="space-y-1.5 text-xs">
              {post.attachments.map((a) => (
                <li key={a.id} className="flex items-center justify-between rounded-md border border-slate-200 px-2 py-1.5 dark:border-slate-800">
                  <div className="min-w-0 flex-1 truncate">
                    <span className="text-slate-800 dark:text-slate-200">{a.file_name}</span>
                    <span className="ml-2 text-slate-400">· {humanSize(a.size_bytes)}{a.mime_type ? ` · ${a.mime_type}` : ""}</span>
                  </div>
                  <a href={a.url || `/storage/${a.path}`} target="_blank" rel="noreferrer"
                     className="ml-2 shrink-0 text-emerald-600 hover:text-emerald-500 dark:text-emerald-400">
                    open
                  </a>
                </li>
              ))}
            </ul>
          </section>
        )}

        {/* ─── Internal notes ─── */}
        {post.notes && (
          <section>
            <SectionLabel>Internal notes from creator</SectionLabel>
            <div className="rounded-md border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-300">
              <pre className="whitespace-pre-wrap break-words font-sans">{post.notes}</pre>
            </div>
          </section>
        )}

        {/* ─── Last rejection reason ─── */}
        {post.rejection_reason && (
          <div className="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700 dark:border-rose-900/40 dark:bg-rose-900/20 dark:text-rose-300">
            <strong>Previous rejection: </strong>{post.rejection_reason}
          </div>
        )}

        {/* ─── Comments thread ─── */}
        <ContentComments scheduleId={post.id} />

        {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}

        {/* ─── Footer actions ─── */}
        <footer className="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
          <button onClick={reject} disabled={busy}
            className="rounded-md bg-amber-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-amber-500 disabled:opacity-50">
            Request changes
          </button>
          <button onClick={onClose}
            className="rounded-md bg-slate-100 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200">
            Close
          </button>
          {post.approval_status !== "approved" && (
            confirming ? (
              <span className="flex items-center gap-2">
                <span className="text-xs text-slate-600 dark:text-slate-300">Confirm post is ready to go live?</span>
                <button onClick={approve} disabled={busy}
                  className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50">
                  Yes, approve
                </button>
                <button onClick={() => setConfirming(false)}
                  className="rounded-md bg-slate-100 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200">
                  Cancel
                </button>
              </span>
            ) : (
              <button onClick={() => setConfirming(true)} disabled={busy}
                className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50">
                Approve & confirm
              </button>
            )
          )}
        </footer>
      </div>
    </div>
  );
}

function Meta({ label, value }) {
  return (
    <div>
      <div className="text-[10px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className="text-slate-800 dark:text-slate-200">{value || "—"}</div>
    </div>
  );
}

function SectionLabel({ children }) {
  return (
    <div className="mb-1.5 text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
      {children}
    </div>
  );
}

function StatusChip({ value }) {
  const map = {
    planned:     "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200",
    in_progress: "bg-sky-100 text-sky-700 dark:bg-sky-700/30 dark:text-sky-300",
    scheduled:   "bg-indigo-100 text-indigo-700 dark:bg-indigo-700/30 dark:text-indigo-300",
    published:   "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    failed:      "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-200",
  };
  return (
    <span className={`rounded-full px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide ${map[value] ?? "bg-slate-100 dark:bg-slate-800"}`}>
      {(value || "—").replace("_", " ")}
    </span>
  );
}

function humanSize(bytes) {
  if (!bytes) return "0 B";
  const units = ["B", "KB", "MB", "GB"];
  let i = 0; let n = bytes;
  while (n >= 1024 && i < units.length - 1) { n /= 1024; i++; }
  return `${n.toFixed(n < 10 && i > 0 ? 1 : 0)} ${units[i]}`;
}

function ApprovalChip({ status }) {
  const map = {
    pending:  "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",
    approved: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    rejected: "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-200",
  };
  return (
    <span className={`rounded-full px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide ${map[status] ?? "bg-slate-100 dark:bg-slate-800"}`}>
      {status || "—"}
    </span>
  );
}
