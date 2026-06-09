import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";

export default function CreatorDashboard() {
  const [todos, setTodos]       = useState([]);
  const [schedules, setSchedules] = useState([]);
  const [targets, setTargets]   = useState([]);
  const [ig, setIg]             = useState({ own: null, competitors: [], apify_configured: false });
  const [igLoading, setIgLoading] = useState(false);
  const [igError, setIgError]   = useState("");

  async function loadIg(force = false) {
    setIgLoading(true); setIgError("");
    try {
      const data = await api.get(`/integrations/instagram/dashboard${force ? "?refresh=1" : ""}`);
      setIg(data);
    } catch (e) {
      setIgError(e.message);
    } finally {
      setIgLoading(false);
    }
  }

  useEffect(() => {
    const today = new Date();
    const fmt = (d) => d.toISOString().slice(0, 10);
    const from = new Date(today); from.setDate(from.getDate() - 30);
    const to   = new Date(today); to.setDate(to.getDate() + 90);

    api.get(`/content/todos?date=${fmt(today)}`).then((r) => setTodos(r.todos)).catch(() => {});
    api.get(`/content/calendar?from=${fmt(from)}&to=${fmt(to)}`).then((r) => {
      setSchedules(r.schedules); setTargets(r.targets);
    }).catch(() => {});
    loadIg(false);
  }, []);

  async function setOwnHandle(handle) {
    await api.post("/integrations/instagram/own", { handle });
    await loadIg(false);
  }
  async function addCompetitor(handle) {
    await api.post("/integrations/instagram/competitors", { handle });
    await loadIg(false);
  }
  async function removeCompetitor(id) {
    await api.del(`/integrations/instagram/competitors/${id}`);
    await loadIg(false);
  }

  async function toggle(id) {
    const updated = await api.post(`/content/todos/${id}/toggle`);
    setTodos((prev) => prev.map((t) => (t.id === id ? updated : t)));
  }

  const todayKey = new Date().toISOString().slice(0, 10);

  const postsToday = useMemo(
    () => schedules.filter((s) => String(s.scheduled_date).slice(0, 10) === todayKey),
    [schedules, todayKey]
  );

  const upcoming = useMemo(
    () => schedules
      .filter((s) => String(s.scheduled_date).slice(0, 10) >= todayKey)
      .sort((a, b) => String(a.scheduled_date).localeCompare(String(b.scheduled_date)))
      .slice(0, 5),
    [schedules, todayKey]
  );

  const recent = useMemo(
    () => [...schedules]
      .sort((a, b) => (b.id ?? 0) - (a.id ?? 0))
      .slice(0, 5),
    [schedules]
  );

  const counts = useMemo(() => ({
    pending:  schedules.filter((s) => (s.approval_status ?? "pending") === "pending").length,
    approved: schedules.filter((s) => s.approval_status === "approved").length,
    rejected: schedules.filter((s) => s.approval_status === "rejected").length,
  }), [schedules]);

  const remaining = todos.filter((t) => !t.is_done).length;
  const target    = targets[0];

  return (
    <div className="space-y-8 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Today</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            Day-wise scheduling, to-dos, and your latest submissions.
          </p>
        </div>
        <Link to="/content_creator/content"
          className="rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-500">
          + Add new content
        </Link>
      </header>

      <section className="grid gap-4 md:grid-cols-4">
        <Kpi label="Today's to-dos"   value={`${remaining} remaining`} />
        <Kpi label="Posts today"      value={postsToday.length} />
        <Kpi label="Awaiting review"  value={counts.pending} />
        <Kpi label="Reach target"     value={target ? target.target_reach.toLocaleString() : "—"} />
      </section>

      <InstagramSection
        ig={ig}
        loading={igLoading}
        error={igError}
        onRefresh={() => loadIg(true)}
        onSetOwn={setOwnHandle}
        onAddCompetitor={addCompetitor}
        onRemoveCompetitor={removeCompetitor}
      />

      <section className="grid gap-4 md:grid-cols-3">
        <TileLink to="/content_creator/content"  title="Content"         body="Submit, track, and reply to feedback." />
        <TileLink to="/content_creator/calendar" title="Weekly calendar" body="Day-wise video scheduling." />
        <TileLink to="/content_creator/media"    title="Media Vault"     body="Raw videos, photos, PDFs." />
      </section>

      <section className="grid gap-5 md:grid-cols-2">
        <Card title="Upcoming posts" emptyText="No upcoming posts scheduled." linkTo="/content_creator/content">
          <ScheduleList items={upcoming} todayKey={todayKey} />
        </Card>
        <Card title="Recent submissions" emptyText="No recent submissions yet." linkTo="/content_creator/content">
          <ScheduleList items={recent} todayKey={todayKey} />
        </Card>
      </section>

      <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <h3 className="mb-3 text-base font-semibold text-slate-900 dark:text-slate-100">To-do for today</h3>
        {todos.length === 0 && (
          <p className="text-sm text-slate-500 dark:text-slate-500">Nothing scheduled for today.</p>
        )}
        <ul className="space-y-2">
          {todos.map((t) => (
            <li key={t.id} className="flex items-start gap-3">
              <input type="checkbox" checked={!!t.is_done} onChange={() => toggle(t.id)}
                className="mt-1 accent-emerald-600" />
              <div className={t.is_done
                ? "text-sm text-slate-400 line-through dark:text-slate-500"
                : "text-sm text-slate-900 dark:text-slate-100"}>
                {t.title}
                {t.description && <div className="text-xs text-slate-500 dark:text-slate-400">{t.description}</div>}
              </div>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}

function ScheduleList({ items, todayKey }) {
  if (!items || items.length === 0) return null;
  return (
    <ul className="space-y-1.5">
      {items.map((s) => {
        const date = String(s.scheduled_date).slice(0, 10);
        const isToday = date === todayKey;
        return (
          <li key={s.id} className="flex items-center justify-between gap-2 rounded-md border border-slate-200 px-2 py-1.5 dark:border-slate-800">
            <div className="min-w-0">
              <div className="truncate text-sm text-slate-800 dark:text-slate-200">{s.title}</div>
              <div className="text-[11px] text-slate-500 dark:text-slate-500">
                <span className="capitalize">{s.platform}</span>
                {" · "}
                {isToday ? <strong className="text-emerald-600 dark:text-emerald-400">Today</strong> : date}
              </div>
            </div>
            <ApprovalChip status={s.approval_status} />
          </li>
        );
      })}
    </ul>
  );
}

function ApprovalChip({ status }) {
  const map = {
    pending:  "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",
    approved: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    rejected: "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-200",
  };
  return (
    <span className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide ${map[status] ?? "bg-slate-100 dark:bg-slate-800"}`}>
      {status || "—"}
    </span>
  );
}

function Kpi({ label, value }) {
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className="mt-1 text-2xl font-semibold text-slate-900 dark:text-slate-100">{value}</div>
    </div>
  );
}

function Card({ title, emptyText, linkTo, children }) {
  const hasItems = !!children?.props?.items?.length;
  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header className="mb-3 flex items-center justify-between">
        <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">{title}</h3>
        {linkTo && (
          <Link to={linkTo} className="text-xs text-emerald-600 hover:text-emerald-500 dark:text-emerald-400">
            See all →
          </Link>
        )}
      </header>
      {hasItems ? children : <p className="text-sm text-slate-500 dark:text-slate-500">{emptyText}</p>}
    </section>
  );
}

function TileLink({ to, title, body }) {
  return (
    <Link to={to}
      className="block rounded-xl border border-slate-200 bg-white p-5 shadow-card transition-colors hover:border-emerald-400 dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk dark:hover:border-emerald-600">
      <div className="font-medium text-slate-900 dark:text-slate-100">{title}</div>
      <div className="mt-1 text-sm text-slate-600 dark:text-slate-400">{body}</div>
    </Link>
  );
}

function fmtN(n) {
  if (n == null) return "—";
  if (n >= 1_000_000) return (n / 1_000_000).toFixed(1) + "M";
  if (n >= 1_000)     return (n / 1_000).toFixed(1) + "k";
  return String(n);
}

function timeAgo(iso) {
  if (!iso) return "never";
  const s = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
  if (s < 60)    return `${Math.floor(s)}s ago`;
  if (s < 3600)  return `${Math.floor(s / 60)}m ago`;
  if (s < 86400) return `${Math.floor(s / 3600)}h ago`;
  return `${Math.floor(s / 86400)}d ago`;
}

function InstagramSection({ ig, loading, error, onRefresh, onSetOwn, onAddCompetitor, onRemoveCompetitor }) {
  const [ownHandle, setOwnHandle] = useState("");
  const [compHandle, setCompHandle] = useState("");
  const [busy, setBusy] = useState("");

  async function submitOwn(e) {
    e.preventDefault();
    if (!ownHandle.trim()) return;
    setBusy("own");
    try { await onSetOwn(ownHandle.trim()); setOwnHandle(""); }
    finally { setBusy(""); }
  }

  async function submitComp(e) {
    e.preventDefault();
    if (!compHandle.trim()) return;
    setBusy("comp");
    try { await onAddCompetitor(compHandle.trim()); setCompHandle(""); }
    finally { setBusy(""); }
  }

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Instagram</h3>
          <p className="text-xs text-slate-500 dark:text-slate-500">
            Live followers, posts, and competitor benchmarks (via Apify).
          </p>
        </div>
        <button
          onClick={onRefresh}
          disabled={loading}
          className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
        >
          {loading ? "Refreshing…" : "Refresh now"}
        </button>
      </header>

      {!ig.apify_configured && (
        <p className="mb-3 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-700/20 dark:text-amber-200">
          Apify token not configured — set <code>APIFY_TOKEN</code> in the backend .env.
        </p>
      )}
      {error && (
        <p className="mb-3 rounded-md bg-rose-50 px-3 py-2 text-xs text-rose-700 dark:bg-rose-800/20 dark:text-rose-200">
          {error}
        </p>
      )}

      <div className="grid gap-4 md:grid-cols-3">
        <div className="md:col-span-1">
          <h4 className="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">Your account</h4>
          {ig.own ? (
            <ProfileCard p={ig.own} highlight />
          ) : (
            <p className="text-sm text-slate-500 dark:text-slate-500">No account linked yet.</p>
          )}
          <form onSubmit={submitOwn} className="mt-3 flex gap-2">
            <input
              value={ownHandle} onChange={(e) => setOwnHandle(e.target.value)}
              placeholder={ig.own ? "Change handle…" : "your_handle"}
              className="flex-1 rounded-md border border-slate-300 bg-white px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            />
            <button disabled={busy === "own"} className="rounded-md bg-emerald-600 px-3 py-1 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50">
              {busy === "own" ? "Saving…" : "Set"}
            </button>
          </form>
        </div>

        <div className="md:col-span-2">
          <h4 className="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">Competitors</h4>
          {ig.competitors?.length ? (
            <div className="overflow-x-auto -mx-4 sm:mx-0 rounded-md border border-slate-200 dark:border-slate-800">
              <table className="w-full text-sm">
                <thead className="bg-slate-50 text-left text-[11px] uppercase tracking-wide text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                  <tr>
                    <th className="px-3 py-2">Handle</th>
                    <th className="px-3 py-2 text-right">Followers</th>
                    <th className="px-3 py-2 text-right">Following</th>
                    <th className="px-3 py-2 text-right">Posts</th>
                    <th className="px-3 py-2 text-right">Synced</th>
                    <th className="px-3 py-2"></th>
                  </tr>
                </thead>
                <tbody>
                  {ig.competitors.map((c) => (
                    <tr key={c.id} className="border-t border-slate-200 dark:border-slate-800">
                      <td className="px-3 py-2">
                        <a href={`https://instagram.com/${c.handle}`} target="_blank" rel="noreferrer"
                           className="font-medium text-emerald-700 hover:underline dark:text-emerald-400">
                          @{c.handle}
                        </a>
                        {c.last_error && <div className="text-[10px] text-rose-600">{c.last_error}</div>}
                      </td>
                      <td className="px-3 py-2 text-right tabular-nums">{fmtN(c.followers)}</td>
                      <td className="px-3 py-2 text-right tabular-nums">{fmtN(c.follows)}</td>
                      <td className="px-3 py-2 text-right tabular-nums">{fmtN(c.posts_count)}</td>
                      <td className="px-3 py-2 text-right text-[11px] text-slate-500">{timeAgo(c.last_synced_at)}</td>
                      <td className="px-3 py-2 text-right">
                        <button onClick={() => onRemoveCompetitor(c.id)}
                          className="text-[11px] text-rose-600 hover:underline">Remove</button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : (
            <p className="text-sm text-slate-500 dark:text-slate-500">No competitors tracked yet.</p>
          )}

          <form onSubmit={submitComp} className="mt-3 flex gap-2">
            <input
              value={compHandle} onChange={(e) => setCompHandle(e.target.value)}
              placeholder="competitor_handle"
              className="flex-1 rounded-md border border-slate-300 bg-white px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            />
            <button disabled={busy === "comp"} className="rounded-md bg-slate-700 px-3 py-1 text-xs font-medium text-white hover:bg-slate-600 disabled:opacity-50">
              {busy === "comp" ? "Adding…" : "+ Add"}
            </button>
          </form>
        </div>
      </div>
    </section>
  );
}

function ProfileCard({ p, highlight }) {
  return (
    <div className={`rounded-md border p-3 ${highlight
      ? "border-emerald-300 bg-emerald-50/40 dark:border-emerald-700 dark:bg-emerald-700/10"
      : "border-slate-200 dark:border-slate-800"}`}>
      <div className="flex items-center gap-3">
        {p.profile_pic_url
          ? <img src={p.profile_pic_url} alt="" className="h-10 w-10 rounded-full object-cover" />
          : <div className="h-10 w-10 rounded-full bg-slate-200 dark:bg-slate-700" />}
        <div className="min-w-0">
          <div className="truncate font-medium text-slate-900 dark:text-slate-100">@{p.handle}</div>
          {p.full_name && <div className="truncate text-xs text-slate-500">{p.full_name}</div>}
        </div>
      </div>
      <div className="mt-3 grid grid-cols-3 gap-2 text-center">
        <Stat label="Followers" value={fmtN(p.followers)} />
        <Stat label="Following" value={fmtN(p.follows)} />
        <Stat label="Posts"     value={fmtN(p.posts_count)} />
      </div>
      <div className="mt-2 text-right text-[10px] text-slate-500">
        synced {timeAgo(p.last_synced_at)}
      </div>
      {p.last_error && <p className="mt-1 text-[11px] text-rose-600">{p.last_error}</p>}
    </div>
  );
}

function Stat({ label, value }) {
  return (
    <div>
      <div className="text-sm font-semibold tabular-nums text-slate-900 dark:text-slate-100">{value}</div>
      <div className="text-[10px] uppercase tracking-wide text-slate-500">{label}</div>
    </div>
  );
}
