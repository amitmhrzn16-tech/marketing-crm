import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import ContentReviewDialog from "../components/ContentReviewDialog.jsx";
import { CommentBadge } from "../components/ContentComments.jsx";
import AddContentDialog from "../components/AddContentDialog.jsx";

const APPROVAL = ["", "pending", "approved", "rejected"];
const STATUSES = ["", "planned", "in_progress", "scheduled", "published", "failed"];
const PLATFORMS = ["", "instagram", "tiktok", "facebook", "youtube"];

export default function AdminContent() {
  const [rows, setRows]       = useState([]);
  const [summary, setSummary] = useState(null);
  const [filter, setFilter]   = useState({ approval_status: "", status: "", platform: "", q: "" });
  const [loading, setLoading] = useState(true);
  const [err, setErr]         = useState("");
  const [reviewing, setReviewing] = useState(null);
  const [adding, setAdding]       = useState(false);
  const [videos, setVideos]       = useState(0);

  useEffect(() => { api.get("/videos/to-check").then((r) => setVideos(r.to_check)).catch(() => {}); }, []);

  useEffect(() => {
    const t = setTimeout(load, 200);
    return () => clearTimeout(t);
    // eslint-disable-next-line
  }, [filter]);

  async function load() {
    setLoading(true); setErr("");
    try {
      const p = new URLSearchParams();
      Object.entries(filter).forEach(([k, v]) => { if (v) p.set(k, v); });
      const [list, sum] = await Promise.all([
        api.get(`/admin/content/schedules?${p}`),
        api.get("/admin/content/summary").catch(() => null),
      ]);
      setRows(list.data ?? []);
      setSummary(sum);
    } catch (e) { setErr(e.message); }
    finally     { setLoading(false); }
  }

  async function approve(id) {
    await api.patch(`/admin/content/schedules/${id}/approve`);
    load();
  }
  async function reject(id) {
    const r = prompt("Rejection reason (optional):", "");
    await api.patch(`/admin/content/schedules/${id}/reject`, { rejection_reason: r ?? "" });
    load();
  }

  const byApproval = summary?.by_approval ?? {};
  const byUser     = summary?.by_user     ?? [];

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            All content posts across creators. Open one to do the final review with full preview + comments, then approve or request changes.
          </p>
        </div>
        <button onClick={() => setAdding(true)}
          className="rounded-md bg-press px-3 py-1.5 text-sm font-medium text-onpress hover:bg-press-over">
          + New content
        </button>
      </header>

      {videos > 0 && <p className="rounded-lg bg-amber-100 px-4 py-3 text-amber-900 dark:bg-amber-950 dark:text-amber-200">{videos === 1 ? "1 new video waits" : `${videos} new videos wait`} for your check. <Link to="/admin/videos" className="font-semibold underline">Open the videos</Link></p>}

      {/* KPIs */}
      <section className="grid gap-4 md:grid-cols-4">
        <Kpi label="Pending"   value={byApproval.pending?.total ?? 0}   accent="amber" />
        <Kpi label="Approved"  value={byApproval.approved?.total ?? 0}  accent="emerald" />
        <Kpi label="Rejected"  value={byApproval.rejected?.total ?? 0}  accent="rose" />
        <Kpi label="Creators"  value={byUser.length} />
      </section>

      {byUser.length > 0 && (
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
          <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-400">Per-creator</h3>
          <div className="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
            <div className="table-scroll">
            <table className="w-full text-sm">
              <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
                <tr>
                  <th className="px-3 py-2 text-left font-medium">Creator</th>
                  <th className="px-3 py-2 text-right font-medium">Total</th>
                  <th className="px-3 py-2 text-right font-medium">Pending</th>
                  <th className="px-3 py-2 text-right font-medium">Approved</th>
                  <th className="px-3 py-2 text-right font-medium">Published</th>
                  <th className="px-3 py-2 text-right font-medium">Reach</th>
                </tr>
              </thead>
              <tbody>
                {byUser.map((u) => (
                  <tr key={u.id} className="border-t border-slate-200 dark:border-slate-800/50">
                    <td className="px-3 py-2 text-slate-900 dark:text-slate-100">{u.name}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{u.total}</td>
                    <td className="px-3 py-2 text-right tabular-nums text-amber-600 dark:text-amber-400">{u.pending}</td>
                    <td className="px-3 py-2 text-right tabular-nums text-emerald-700 dark:text-emerald-300">{u.approved}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{u.published}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{Number(u.reach ?? 0).toLocaleString()}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            </div>
          </div>
        </section>
      )}

      {/* Filters */}
      <section className="flex flex-wrap items-center gap-2">
        <input
          value={filter.q} onChange={(e) => setFilter({ ...filter, q: e.target.value })}
          placeholder="Search title or caption"
          className="w-64 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
        />
        <select value={filter.approval_status} onChange={(e) => setFilter({ ...filter, approval_status: e.target.value })}
          className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
          {APPROVAL.map((s) => <option key={s || "all-app"} value={s}>{s || "Any approval"}</option>)}
        </select>
        <select value={filter.status} onChange={(e) => setFilter({ ...filter, status: e.target.value })}
          className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
          {STATUSES.map((s) => <option key={s || "all-st"} value={s}>{s ? s.replace("_", " ") : "Any status"}</option>)}
        </select>
        <select value={filter.platform} onChange={(e) => setFilter({ ...filter, platform: e.target.value })}
          className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
          {PLATFORMS.map((p) => <option key={p || "all-pl"} value={p}>{p || "Any platform"}</option>)}
        </select>
      </section>

      {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}
      {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}

      {/* Table */}
      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <Th>When</Th><Th>Creator</Th><Th>Platform</Th><Th>Title / caption</Th>
              <Th>Status</Th><Th>Approval</Th><Th right>Reach</Th><Th></Th>
            </tr>
          </thead>
          <tbody>
            {rows.map((s) => (
              <tr key={s.id} className="border-t border-slate-200 align-top dark:border-slate-800/50">
                <Td className="whitespace-nowrap text-slate-500 dark:text-slate-500">
                  {s.scheduled_date?.slice(0,10)}{s.scheduled_time ? ` ${s.scheduled_time.slice(0,5)}` : ""}
                </Td>
                <Td className="text-slate-700 dark:text-slate-300">{s.creator?.name ?? "—"}</Td>
                <Td className="capitalize text-slate-600 dark:text-slate-400">{s.platform}</Td>
                <Td className="max-w-[340px]">
                  <div className="truncate font-medium text-slate-900 dark:text-slate-100">{s.title}</div>
                  {s.caption && <div className="truncate text-xs text-slate-500 dark:text-slate-500">{s.caption}</div>}
                  {s.post_url && (
                    <a href={s.post_url} target="_blank" rel="noreferrer" className="text-xs text-brand-600 hover:text-brand-500 dark:text-brand-400">
                      ↗ open post
                    </a>
                  )}
                </Td>
                <Td><Pill value={s.status} variant="status" /></Td>
                <Td>
                  <Pill value={s.approval_status} variant="approval" />
                  {s.rejection_reason && (
                    <div className="mt-1 text-[10px] text-rose-600 dark:text-rose-400">{s.rejection_reason}</div>
                  )}
                </Td>
                <Td right className="tabular-nums">{Number(s.actual_reach ?? 0).toLocaleString()}</Td>
                <Td>
                  <div className="flex items-center justify-end gap-3">
                    <button onClick={() => setReviewing(s)} className="flex items-center gap-1 text-xs text-indigo-600 hover:text-indigo-500 dark:text-indigo-400" title="Open full content + comments">
                      <span>View</span>
                      <CommentBadge count={s.review_comments_count ?? 0} />
                    </button>
                    {s.approval_status === "pending" && (
                      <>
                        <button onClick={() => approve(s.id)} className="text-xs text-brand-600 hover:text-brand-500 dark:text-brand-400">Approve</button>
                        <button onClick={() => reject(s.id)}  className="text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400">Reject</button>
                      </>
                    )}
                    {s.approval_status === "approved" && (
                      <button onClick={() => reject(s.id)} className="text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400">Revoke</button>
                    )}
                    {s.approval_status === "rejected" && (
                      <button onClick={() => approve(s.id)} className="text-xs text-brand-600 hover:text-brand-500 dark:text-brand-400">Approve</button>
                    )}
                  </div>
                </Td>
              </tr>
            ))}
            {rows.length === 0 && !loading && (
              <tr><td colSpan={8} className="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-500">
                No content posts match the current filters.
              </td></tr>
            )}
          </tbody>
        </table>
        </div>
      </div>

      {reviewing && (
        <ContentReviewDialog
          post={reviewing}
          onClose={() => setReviewing(null)}
          onChanged={() => { setReviewing(null); load(); }}
        />
      )}

      {adding && (
        <AddContentDialog
          onClose={() => setAdding(false)}
          onCreated={() => { setAdding(false); load(); }}
        />
      )}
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

function Th({ children, right }) { return <th className={`px-4 py-2 text-${right ? "right" : "left"} font-medium`}>{children}</th>; }
function Td({ children, className = "", right }) { return <td className={`px-4 py-3 ${right ? "text-right" : ""} ${className}`}>{children}</td>; }

function Pill({ value, variant }) {
  const status = {
    planned:     "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200",
    in_progress: "bg-sky-100 text-sky-700 dark:bg-sky-700/30 dark:text-sky-300",
    scheduled:   "bg-indigo-100 text-indigo-700 dark:bg-indigo-700/30 dark:text-indigo-300",
    published:   "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    failed:      "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-200",
  };
  const approval = {
    pending:  "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",
    approved: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    rejected: "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-200",
  };
  const map = variant === "status" ? status : approval;
  return <span className={`rounded-full px-2 py-0.5 text-xs ${map[value] ?? "bg-slate-100 dark:bg-slate-800"}`}>{(value || "—").replace("_", " ")}</span>;
}
