import { useEffect, useMemo, useState } from "react";
import { api } from "../lib/api";
import AddContentDialog from "../components/AddContentDialog.jsx";
import { ContentDetailDialog } from "../components/ContentCalendar.jsx";
import { CommentBadge } from "../components/ContentComments.jsx";

const APPROVAL_FILTERS = [
  { key: "all",      label: "All" },
  { key: "pending",  label: "Pending" },
  { key: "approved", label: "Approved" },
  { key: "rejected", label: "Rejected" },
];

export default function CreatorContent() {
  const [items, setItems]   = useState([]);
  const [loading, setLoading] = useState(true);
  const [err, setErr]       = useState("");
  const [filter, setFilter] = useState("all");
  const [adding, setAdding] = useState(false);
  const [opened, setOpened] = useState(null);

  useEffect(() => { load(); /* eslint-disable-next-line */ }, []);

  async function load() {
    setLoading(true); setErr("");
    try {
      // 30 days back through 90 days ahead — covers active queue + recent history.
      const today = new Date();
      const from  = new Date(today); from.setDate(from.getDate() - 30);
      const to    = new Date(today); to.setDate(to.getDate() + 90);
      const fmt   = (d) => d.toISOString().slice(0, 10);

      const r = await api.get(`/content/calendar?from=${fmt(from)}&to=${fmt(to)}`);
      const sorted = [...(r.schedules ?? [])].sort((a, b) => {
        const da = String(a.scheduled_date).slice(0, 10);
        const db = String(b.scheduled_date).slice(0, 10);
        return db.localeCompare(da);
      });
      setItems(sorted);
    } catch (e) {
      setErr(e.body?.message ?? e.message);
    } finally { setLoading(false); }
  }

  const filtered = useMemo(() => {
    if (filter === "all") return items;
    return items.filter((s) => (s.approval_status ?? "pending") === filter);
  }, [items, filter]);

  const counts = useMemo(() => ({
    pending:  items.filter((s) => (s.approval_status ?? "pending") === "pending").length,
    approved: items.filter((s) => s.approval_status === "approved").length,
    rejected: items.filter((s) => s.approval_status === "rejected").length,
    total:    items.length,
  }), [items]);

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Content</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            Add new posts, see the review status, comment back, and pick the date they should go out.
          </p>
          {!loading && (
            <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
              Showing {filtered.length} of {items.length} {items.length === 1 ? "post" : "posts"}
              {filter !== "all" && <> · filtered by <strong>{filter}</strong></>}
            </p>
          )}
        </div>
        <div className="flex items-center gap-2">
          <button onClick={load} disabled={loading} title="Reload from server"
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-700 hover:border-emerald-400 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
            ↻ Refresh
          </button>
          <button onClick={() => setAdding(true)}
            className="rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-500">
            + Add new content
          </button>
        </div>
      </header>

      {/* KPIs */}
      <section className="grid gap-4 sm:grid-cols-4">
        <Kpi label="Total"            value={counts.total} />
        <Kpi label="Awaiting review"  value={counts.pending}  accent="amber" />
        <Kpi label="Approved"         value={counts.approved} accent="emerald" />
        <Kpi label="Rejected"         value={counts.rejected} accent="rose" />
      </section>

      {/* Filter chips */}
      <section className="flex flex-wrap items-center gap-2">
        {APPROVAL_FILTERS.map((f) => (
          <button key={f.key} onClick={() => setFilter(f.key)}
            className={
              "rounded-full px-3 py-1 text-xs " +
              (filter === f.key
                ? "bg-emerald-600 text-white"
                : "border border-slate-300 bg-white text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300")
            }>
            {f.label}
          </button>
        ))}
      </section>

      {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}
      {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}

      {/* List */}
      {!loading && filtered.length === 0 && (
        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-500">
          No content yet — click <strong>+ Add new content</strong> to submit your first one.
        </div>
      )}

      <ul className="space-y-3">
        {filtered.map((s) => (
          <li key={s.id}>
            <button onClick={() => setOpened(s)}
              className="flex w-full items-stretch gap-4 rounded-xl border border-slate-200 bg-white p-4 text-left transition-colors hover:border-emerald-400 dark:border-slate-800 dark:bg-slate-900/40 dark:hover:border-emerald-600">
              <Thumb post={s} />
              <div className="min-w-0 flex-1 space-y-1.5">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="truncate font-medium text-slate-900 dark:text-slate-100">{s.title}</span>
                  <ApprovalChip status={s.approval_status} />
                  <StatusChip value={s.status} />
                  <CommentBadge count={s.review_comments_count ?? 0} />
                </div>
                <div className="text-xs text-slate-500 dark:text-slate-400">
                  <span className="capitalize">{s.platform}</span>
                  {" · "}
                  {String(s.scheduled_date).slice(0, 10)}
                  {s.scheduled_time ? ` ${String(s.scheduled_time).slice(0, 5)}` : ""}
                  {s.video_url
                    ? <span className="ml-2 text-emerald-600 dark:text-emerald-400">· video link attached</span>
                    : <span className="ml-2 text-amber-600 dark:text-amber-400">· no video link yet</span>}
                </div>
                {s.caption && (
                  <p className="line-clamp-2 text-xs text-slate-600 dark:text-slate-400">{s.caption}</p>
                )}
                {s.rejection_reason && (
                  <p className="rounded bg-rose-50 px-2 py-1 text-[11px] text-rose-700 dark:bg-rose-900/20 dark:text-rose-300">
                    Rejected: {s.rejection_reason}
                  </p>
                )}
              </div>
            </button>
          </li>
        ))}
      </ul>

      {adding && (
        <AddContentDialog
          onClose={() => setAdding(false)}
          onCreated={() => { setAdding(false); load(); }}
        />
      )}

      {opened && (
        <ContentDetailDialog
          post={opened}
          onClose={() => setOpened(null)}
          onChanged={() => { setOpened(null); load(); }}
        />
      )}
    </div>
  );
}

function Thumb({ post }) {
  const thumb = post.media?.thumbnail_path ? `/storage/${post.media.thumbnail_path}` : null;
  if (thumb) {
    return <img src={thumb} alt="" className="h-20 w-28 shrink-0 rounded-md object-cover" />;
  }
  return (
    <div className={"grid h-20 w-28 shrink-0 place-items-center rounded-md text-xs font-medium uppercase tracking-wide text-white " +
      (post.platform === "instagram" ? "bg-gradient-to-br from-amber-500 via-rose-500 to-violet-600" :
       post.platform === "tiktok"    ? "bg-slate-900" :
       post.platform === "facebook"  ? "bg-blue-600" :
       post.platform === "youtube"   ? "bg-rose-600" :
                                        "bg-slate-500")}>
      {post.platform}
    </div>
  );
}

function Kpi({ label, value, accent }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
    accent === "rose"    ? "text-rose-600 dark:text-rose-400" :
    accent === "amber"   ? "text-amber-600 dark:text-amber-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={`mt-1 text-2xl font-semibold ${color}`}>{value}</div>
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
