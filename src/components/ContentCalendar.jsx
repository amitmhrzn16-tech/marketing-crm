import { useEffect, useMemo, useState } from "react";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";
import ImportContentDialog from "./ImportContentDialog.jsx";
import ContentComments, { CommentBadge } from "./ContentComments.jsx";

const PLATFORMS = [
  { value: "instagram", label: "Instagram" },
  { value: "tiktok",    label: "TikTok" },
  { value: "facebook",  label: "Facebook" },
  { value: "youtube",   label: "YouTube" },
];
const STATUSES = ["planned", "in_progress", "scheduled", "published", "failed"];

// Stage filter chips — friendlier labels mapped onto status + approval.
const STAGE_FILTERS = [
  { key: "all",         label: "All",         test: () => true },
  { key: "created",     label: "Created",     test: (s) => s.status === "planned" },
  { key: "in_process",  label: "In process",  test: (s) => s.status === "in_progress" },
  { key: "in_review",   label: "In review",   test: (s) => (s.approval_status ?? "pending") === "pending" && s.status !== "published" },
  { key: "approved",    label: "Approved",    test: (s) => s.approval_status === "approved" && s.status !== "published" },
  { key: "scheduled",   label: "Scheduled",   test: (s) => s.status === "scheduled" },
  { key: "posted",      label: "Posted",      test: (s) => s.status === "published" },
  { key: "rejected",    label: "Rejected",    test: (s) => s.approval_status === "rejected" },
  { key: "failed",      label: "Failed",      test: (s) => s.status === "failed" },
];

const STATUS_LABEL = {
  planned:     "Created",
  in_progress: "In process",
  scheduled:   "Scheduled",
  published:   "Posted",
  failed:      "Failed",
};

export default function ContentCalendar() {
  const [range, setRange] = useState(() => weekRange(new Date()));
  const [data, setData]   = useState({ schedules: [], targets: [] });
  const [todos, setTodos] = useState([]);
  const [selectedDate, setSelectedDate] = useState(new Date().toISOString().slice(0, 10));
  const [error, setError] = useState("");
  const [modalOpen, setModalOpen] = useState(false);
  const [modalDate, setModalDate] = useState(null);
  const [importOpen, setImportOpen] = useState(false);
  const [igSyncing, setIgSyncing]   = useState(false);
  const [igMessage, setIgMessage]   = useState("");
  const [stageFilter, setStageFilter] = useState("all");
  const [detailPost, setDetailPost] = useState(null);

  useEffect(() => { loadCalendar(); /* eslint-disable-next-line */ }, [range.from, range.to]);
  useEffect(() => { loadTodos();    /* eslint-disable-next-line */ }, [selectedDate]);

  async function loadCalendar() {
    try {
      const r = await api.get(`/content/calendar?from=${range.from}&to=${range.to}`);
      setData({ schedules: r.schedules, targets: r.targets });
    } catch (e) { setError(e.message); }
  }

  async function loadTodos() {
    try {
      const r = await api.get(`/content/todos?date=${selectedDate}`);
      setTodos(r.todos);
    } catch (e) { setError(e.message); }
  }

  async function toggleTodo(id) {
    const updated = await api.post(`/content/todos/${id}/toggle`);
    setTodos((prev) => prev.map((t) => (t.id === id ? updated : t)));
  }

  function openCreate(date) {
    setModalDate(date ?? selectedDate);
    setModalOpen(true);
  }

  async function onCreated(created) {
    setData((d) => ({ ...d, schedules: [...d.schedules, ...created] }));
    setModalOpen(false);
  }

  async function syncInstagram() {
    setIgSyncing(true); setIgMessage("");
    try {
      const r = await api.post("/integrations/instagram/sync");
      setIgMessage(`IG: ${r.posts_seen} posts seen · ${r.matched} matched calendar rows`);
      await loadCalendar();
    } catch (e) {
      setIgMessage(e.body?.error ?? e.body?.message ?? e.message);
    } finally {
      setIgSyncing(false);
      setTimeout(() => setIgMessage(""), 6000);
    }
  }

  const days = useMemo(() => buildDays(range.from, range.to), [range]);
  const filteredSchedules = useMemo(() => {
    const f = STAGE_FILTERS.find((x) => x.key === stageFilter) ?? STAGE_FILTERS[0];
    return data.schedules.filter(f.test);
  }, [data.schedules, stageFilter]);
  const schedulesByDay = useMemo(
    () => groupBy(filteredSchedules, (s) => dayKey(s.scheduled_date)),
    [filteredSchedules]
  );
  const stageCounts = useMemo(() => {
    const out = {};
    for (const sf of STAGE_FILTERS) out[sf.key] = data.schedules.filter(sf.test).length;
    return out;
  }, [data.schedules]);
  const targetsByKey   = useMemo(() => {
    const m = {};
    for (const t of data.targets) m[`${dayKey(t.target_date)}:${t.platform}`] = t;
    return m;
  }, [data.targets]);

  return (
    <div className="space-y-6 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Content Calendar</h2>
          <p className="text-sm text-slate-600 dark:text-slate-400">
            {range.from} → {range.to}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <NavButton onClick={() => setRange(shiftWeek(range, -1))}>← Prev</NavButton>
          <NavButton onClick={() => setRange(weekRange(new Date()))}>Today</NavButton>
          <NavButton onClick={() => setRange(shiftWeek(range, +1))}>Next →</NavButton>
          <button
            onClick={() => setImportOpen(true)}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500"
          >
            Import (CSV / XLSX)
          </button>
          <button
            onClick={syncInstagram}
            disabled={igSyncing}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-700 hover:border-emerald-400 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
            title="Pull post metrics from Instagram and match to calendar by post URL"
          >
            {igSyncing ? "Syncing…" : "↻ Sync Instagram"}
          </button>
          <button
            onClick={() => openCreate(selectedDate)}
            className="rounded-md bg-emerald-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-emerald-500"
          >
            + New post
          </button>
        </div>
      </header>

      {/* Stage filter chips */}
      <div className="flex flex-wrap items-center gap-1.5">
        {STAGE_FILTERS.map((sf) => {
          const active = stageFilter === sf.key;
          const n = stageCounts[sf.key] ?? 0;
          return (
            <button
              key={sf.key}
              type="button"
              onClick={() => setStageFilter(sf.key)}
              className={
                "rounded-full border px-3 py-1 text-xs transition " +
                (active
                  ? "border-emerald-500 bg-emerald-600 text-white"
                  : "border-slate-200 bg-white text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300")
              }
            >
              {sf.label} <span className="ml-1 opacity-70">{n}</span>
            </button>
          );
        })}
      </div>

      {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}
      {igMessage && <p className="text-xs text-slate-600 dark:text-slate-400">{igMessage}</p>}

      <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
      <div className="grid grid-cols-7 gap-3 min-w-[640px]">
        {days.map((day) => {
          const items = schedulesByDay[day] ?? [];
          const selected = day === selectedDate;
          return (
            <div
              key={day}
              className={
                "group relative min-h-[170px] rounded-xl border p-3 transition " +
                (selected
                  ? "border-emerald-400 bg-emerald-50 dark:border-emerald-500 dark:bg-emerald-950/40"
                  : "border-slate-200 bg-white hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900/40 dark:hover:border-slate-700")
              }
            >
              <button
                onClick={() => setSelectedDate(day)}
                className="text-left w-full"
              >
                <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">
                  {new Date(day + "T00:00:00").toLocaleDateString(undefined, { weekday: "short" })}
                </div>
                <div className="text-lg font-semibold text-slate-900 dark:text-slate-100">
                  {new Date(day + "T00:00:00").getDate()}
                </div>
              </button>

              <button
                onClick={(e) => { e.stopPropagation(); openCreate(day); }}
                title="Add post to this day"
                className="absolute right-2 top-2 rounded-md border border-transparent bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600 opacity-0 transition hover:border-emerald-400 hover:text-emerald-600 group-hover:opacity-100 dark:bg-slate-800 dark:text-slate-300 dark:hover:border-emerald-500 dark:hover:text-emerald-300"
              >
                +
              </button>

              <div className="mt-2 space-y-1.5">
                {items.length === 0 && (
                  <div className="text-xs text-slate-500 dark:text-slate-500">No posts planned</div>
                )}
                {items.map((s) => {
                  const t = targetsByKey[`${dayKey(s.scheduled_date)}:${s.platform}`];
                  const pct = t?.target_reach
                    ? Math.round((s.actual_reach / t.target_reach) * 100)
                    : null;
                  return (
                    <div
                      key={s.id}
                      role="button"
                      tabIndex={0}
                      onClick={(e) => { e.stopPropagation(); setDetailPost(s); }}
                      onKeyDown={(e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); setDetailPost(s); } }}
                      title={s.caption ?? ""}
                      className="cursor-pointer rounded-md border border-slate-200 bg-slate-50 px-2 py-1.5 hover:border-emerald-400 dark:border-slate-800 dark:bg-slate-950/60 dark:hover:border-emerald-500"
                    >
                      <div className="flex items-center gap-1">
                        <span className="truncate text-xs font-medium text-slate-700 dark:text-slate-300">{s.title}</span>
                        {s.post_url && (
                          <a href={s.post_url} target="_blank" rel="noreferrer" onClick={(e) => e.stopPropagation()}
                             className="text-emerald-600 hover:text-emerald-500 dark:text-emerald-400" title={s.post_url}>↗</a>
                        )}
                      </div>
                      <div className="flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-500">
                        <span className="capitalize">
                          {s.platform}{s.scheduled_time ? ` · ${s.scheduled_time.slice(0,5)}` : ""}
                        </span>
                        <ApprovalDot status={s.approval_status} />
                        {pct !== null && (
                          <span className={
                            pct >= 100 ? "text-emerald-600 dark:text-emerald-400" :
                            pct >= 60  ? "text-amber-600 dark:text-amber-400" :
                                         "text-rose-600 dark:text-rose-400"
                          }>
                            {pct}%
                          </span>
                        )}
                      </div>
                      <div className="mt-1 flex items-center gap-1">
                        <StatusPill value={s.status} />
                        <CommentBadge count={s.review_comments_count ?? 0} />
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>
          );
        })}
      </div>
      </div>

      <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <h3 className="mb-3 text-base font-semibold text-slate-900 dark:text-slate-100">To-do for {selectedDate}</h3>
        {todos.length === 0 && <p className="text-sm text-slate-500 dark:text-slate-500">Nothing scheduled.</p>}
        <ul className="space-y-2">
          {todos.map((t) => (
            <li key={t.id} className="flex items-start gap-3">
              <input
                type="checkbox"
                checked={!!t.is_done}
                onChange={() => toggleTodo(t.id)}
                className="mt-1 accent-emerald-600"
              />
              <div className="flex-1">
                <div className={`text-sm ${t.is_done ? "text-slate-400 line-through dark:text-slate-500" : "text-slate-900 dark:text-slate-100"}`}>{t.title}</div>
                {t.description && <div className="text-xs text-slate-500 dark:text-slate-400">{t.description}</div>}
              </div>
            </li>
          ))}
        </ul>
      </section>

      {modalOpen && (
        <NewPostModal
          date={modalDate}
          onClose={() => setModalOpen(false)}
          onCreated={onCreated}
        />
      )}

      {importOpen && (
        <ImportContentDialog
          onClose={() => setImportOpen(false)}
          onImported={() => { setImportOpen(false); loadCalendar(); }}
        />
      )}

      {detailPost && (
        <ContentDetailDialog
          post={detailPost}
          onClose={() => setDetailPost(null)}
          onChanged={() => { setDetailPost(null); loadCalendar(); }}
        />
      )}
    </div>
  );
}

function NewPostModal({ date, onClose, onCreated }) {
  const [form, setForm] = useState({
    title:     "",
    caption:   "",
    hashtags:  "",
    post_url:  "",
    notes:     "",
    date:      date,
    time:      "",
    status:    "planned",
    platforms: ["instagram"],
  });
  const [busy, setBusy]   = useState(false);
  const [error, setError] = useState("");

  function togglePlatform(p) {
    setForm((f) => ({
      ...f,
      platforms: f.platforms.includes(p)
        ? f.platforms.filter((x) => x !== p)
        : [...f.platforms, p],
    }));
  }

  async function submit(e) {
    e.preventDefault();
    if (form.platforms.length === 0) {
      setError("Pick at least one platform.");
      return;
    }
    setBusy(true); setError("");

    try {
      const hashtags = form.hashtags
        .split(/[,\s]+/)
        .map((t) => t.replace(/^#/, "").trim())
        .filter(Boolean);

      const created = [];
      for (const platform of form.platforms) {
        const body = {
          scheduled_date: form.date,
          platform,
          title:    form.title,
          caption:  form.caption || null,
          hashtags,
          status:   form.status,
        };
        if (form.time)     body.scheduled_time = form.time;
        if (form.post_url) body.post_url       = form.post_url;
        if (form.notes)    body.notes          = form.notes;
        created.push(await api.post("/content/schedules", body));
      }
      onCreated(created);
    } catch (e) {
      setError(
        e.body?.errors
          ? Object.values(e.body.errors).flat().join(" ")
          : (e.body?.message ?? e.message)
      );
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form
        onSubmit={submit}
        className="w-full max-w-lg space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk"
      >
        <div className="flex items-center justify-between">
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">New content post</h3>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </div>

        <Field label="Title">
          <input
            required autoFocus
            value={form.title}
            onChange={(e) => setForm({ ...form, title: e.target.value })}
            placeholder="e.g. Monday morning packaging reel"
            className={inputCls}
          />
        </Field>

        <Field label="Caption / subject">
          <textarea
            rows={3}
            value={form.caption}
            onChange={(e) => setForm({ ...form, caption: e.target.value })}
            placeholder="What this post is about — the hook, the CTA, the vibe."
            className={inputCls}
          />
        </Field>

        <Field label="Hashtags" hint="Comma or space separated. The # is optional.">
          <input
            value={form.hashtags}
            onChange={(e) => setForm({ ...form, hashtags: e.target.value })}
            placeholder="handmade, kathmandu, smallbiz"
            className={inputCls}
          />
        </Field>

        <Field label="Post URL (optional — paste once published)">
          <input
            type="url"
            value={form.post_url}
            onChange={(e) => setForm({ ...form, post_url: e.target.value })}
            placeholder="https://instagram.com/p/..."
            className={inputCls}
          />
        </Field>

        <Field label="Internal notes">
          <textarea
            rows={2}
            value={form.notes}
            onChange={(e) => setForm({ ...form, notes: e.target.value })}
            placeholder="Anything for the admin reviewer…"
            className={inputCls}
          />
        </Field>

        <div className="grid grid-cols-2 gap-3">
          <Field label="Date">
            <input
              required type="date"
              value={form.date}
              onChange={(e) => setForm({ ...form, date: e.target.value })}
              className={inputCls}
            />
          </Field>
          <Field label="Time (optional)">
            <input
              type="time"
              value={form.time}
              onChange={(e) => setForm({ ...form, time: e.target.value })}
              className={inputCls}
            />
          </Field>
        </div>

        <div>
          <div className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
            Post to platforms
          </div>
          <div className="mt-2 flex flex-wrap gap-2">
            {PLATFORMS.map((p) => {
              const on = form.platforms.includes(p.value);
              return (
                <button
                  key={p.value} type="button"
                  onClick={() => togglePlatform(p.value)}
                  className={
                    "rounded-full border px-3 py-1 text-sm transition-colors " +
                    (on
                      ? "border-emerald-500 bg-emerald-600 text-white"
                      : "border-slate-300 bg-white text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500")
                  }
                >
                  {p.label}
                </button>
              );
            })}
          </div>
          <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
            {form.platforms.length === 0
              ? "Select one or more."
              : `Will create ${form.platforms.length} schedule${form.platforms.length > 1 ? "s" : ""} (one per platform).`}
          </p>
        </div>

        <Field label="Status">
          <select
            value={form.status}
            onChange={(e) => setForm({ ...form, status: e.target.value })}
            className={inputCls}
          >
            {STATUSES.map((s) => <option key={s} value={s}>{STATUS_LABEL[s] ?? s.replace("_", " ")}</option>)}
          </select>
        </Field>

        {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose}
            className="rounded-md bg-slate-100 px-4 py-2 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
            Cancel
          </button>
          <button disabled={busy}
            className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
            {busy ? "Saving…" : "Save post"}
          </button>
        </div>
      </form>
    </div>
  );
}

export function ContentDetailDialog({ post, onClose, onChanged }) {
  const { user } = useAuth();
  const isAdmin   = user.role === "admin";
  const isOwner   = post.creator_id === user.id;

  const [form, setForm] = useState({
    title:    post.title ?? "",
    caption:  post.caption ?? "",
    hashtags: Array.isArray(post.hashtags) ? post.hashtags.join(", ") : "",
    post_url: post.post_url ?? "",
    video_url: post.video_url ?? "",
    notes:    post.notes ?? "",
    platform: post.platform ?? "instagram",
    status:   post.status ?? "planned",
    scheduled_date: dayKey(post.scheduled_date),
    scheduled_time: post.scheduled_time ? String(post.scheduled_time).slice(0,5) : "",
    creator_id: post.creator_id ?? user.id,
    actual_reach: post.actual_reach ?? 0,
    likes:        post.likes ?? 0,
    comments:     post.comments ?? 0,
    shares:       post.shares ?? 0,
  });
  const [users, setUsers]   = useState([]);
  const [clonePicks, setClonePicks] = useState([]);
  const [busy, setBusy]   = useState(false);
  const [err, setErr]     = useState("");
  const [ok, setOk]       = useState("");

  useEffect(() => {
    if (isAdmin) {
      api.get("/admin/users").then((r) => setUsers(r.data ?? [])).catch(() => {});
    }
  }, [isAdmin]);

  async function save(e) {
    e?.preventDefault();
    if (!isOwner && !isAdmin) return;
    setBusy(true); setErr(""); setOk("");
    try {
      const body = {
        title:          form.title,
        caption:        form.caption || null,
        hashtags:       form.hashtags.split(/[,\s]+/).map((t) => t.replace(/^#/, "").trim()).filter(Boolean),
        post_url:       form.post_url || null,
        video_url:      form.video_url || null,
        notes:          form.notes || null,
        platform:       form.platform,
        status:         form.status,
        scheduled_date: form.scheduled_date,
        actual_reach:   Number(form.actual_reach) || 0,
        likes:          Number(form.likes) || 0,
        comments:       Number(form.comments) || 0,
        shares:         Number(form.shares) || 0,
      };
      if (form.scheduled_time) body.scheduled_time = form.scheduled_time;
      if (isAdmin && form.creator_id) body.creator_id = Number(form.creator_id);
      await api.patch(`/content/schedules/${post.id}`, body);
      setOk("Saved.");
      setTimeout(onChanged, 500);
    } catch (e) {
      setErr(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally {
      setBusy(false);
    }
  }

  async function approve() {
    setBusy(true); setErr("");
    try { await api.patch(`/admin/content/schedules/${post.id}/approve`); onChanged(); }
    catch (e) { setErr(e.body?.message ?? e.message); }
    finally { setBusy(false); }
  }
  async function reject() {
    const reason = prompt("Rejection reason (optional):", "");
    setBusy(true); setErr("");
    try { await api.patch(`/admin/content/schedules/${post.id}/reject`, { rejection_reason: reason ?? "" }); onChanged(); }
    catch (e) { setErr(e.body?.message ?? e.message); }
    finally { setBusy(false); }
  }
  async function remove() {
    if (!confirm("Delete this post?")) return;
    setBusy(true); setErr("");
    try { await api.del(`/content/schedules/${post.id}`); onChanged(); }
    catch (e) { setErr(e.body?.message ?? e.message); }
    finally { setBusy(false); }
  }

  async function verify() {
    setBusy(true); setErr("");
    try { await api.patch(`/admin/content/schedules/${post.id}/verify`); onChanged(); }
    catch (e) { setErr(e.body?.message ?? e.message); }
    finally { setBusy(false); }
  }
  async function unverify() {
    setBusy(true); setErr("");
    try { await api.patch(`/admin/content/schedules/${post.id}/unverify`); onChanged(); }
    catch (e) { setErr(e.body?.message ?? e.message); }
    finally { setBusy(false); }
  }

  async function resubmitForReview() {
    setBusy(true); setErr("");
    try {
      // PATCH with no field changes other than this triggers controller's
      // "non-admin edits an approved/rejected post → reset to pending" rule.
      await api.patch(`/content/schedules/${post.id}`, { notes: form.notes ?? "" });
      onChanged();
    } catch (e) { setErr(e.body?.message ?? e.message); }
    finally { setBusy(false); }
  }

  async function cloneToOtherPlatforms() {
    if (clonePicks.length === 0) { setErr("Pick at least one other platform."); return; }
    setBusy(true); setErr("");
    try {
      const r = await api.post(`/content/schedules/${post.id}/clone`, { platforms: clonePicks });
      setOk(`Cloned to ${r.created.length} platform${r.created.length !== 1 ? "s" : ""}.`);
      setClonePicks([]);
      setTimeout(onChanged, 700);
    } catch (e) { setErr(e.body?.message ?? e.message); }
    finally { setBusy(false); }
  }
  function toggleClonePlatform(p) {
    setClonePicks((prev) => prev.includes(p) ? prev.filter((x) => x !== p) : [...prev, p]);
  }

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form
        onSubmit={save}
        className="w-full max-w-2xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk"
      >
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <div className="flex items-center gap-2">
              <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">{post.title}</h3>
              <StatusPill value={post.status} />
              <ApprovalChip status={post.approval_status} />
            </div>
            <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
              by {post.creator?.name ?? "—"} · {post.platform} · created {post.created_at ? new Date(post.created_at).toLocaleString() : "—"}
              {post.metrics_last_synced_at && (
                <> · metrics synced {new Date(post.metrics_last_synced_at).toLocaleString()}</>
              )}
            </p>
            {post.rejection_reason && (
              <p className="mt-1 text-xs text-rose-600 dark:text-rose-400">Rejected: {post.rejection_reason}</p>
            )}
          </div>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </div>

        {/* Approval / verification action bar — visible to all roles. */}
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-700/40 dark:bg-emerald-900/10">
          <div className="flex flex-wrap items-center gap-2 text-xs">
            <span className="text-slate-600 dark:text-slate-300">Approval:</span>
            <ApprovalChip status={post.approval_status} />
            {post.verified_at
              ? <span className="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-medium text-sky-700 dark:bg-sky-700/30 dark:text-sky-300">✓ Verified by {post.verifier?.name ?? "admin"}</span>
              : <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] text-slate-500 dark:bg-slate-800 dark:text-slate-400">Unverified</span>}
            {post.rejection_reason && (
              <span className="text-[10px] text-rose-600 dark:text-rose-400">— {post.rejection_reason}</span>
            )}
          </div>

          <div className="flex flex-wrap gap-2">
            {isAdmin ? (
              <>
                {post.approval_status !== "approved" && (
                  <button type="button" onClick={approve} disabled={busy}
                    className="rounded-md bg-emerald-600 px-3 py-1 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50">
                    Approve
                  </button>
                )}
                {post.approval_status !== "rejected" && (
                  <button type="button" onClick={reject} disabled={busy}
                    className="rounded-md bg-amber-600 px-3 py-1 text-xs font-medium text-white hover:bg-amber-500 disabled:opacity-50">
                    Reject
                  </button>
                )}
                {!post.verified_at ? (
                  <button type="button" onClick={verify} disabled={busy}
                    className="rounded-md bg-sky-600 px-3 py-1 text-xs font-medium text-white hover:bg-sky-500 disabled:opacity-50"
                    title="Final admin verification — also approves if not already.">
                    ✓ Verify
                  </button>
                ) : (
                  <button type="button" onClick={unverify} disabled={busy}
                    className="rounded-md bg-slate-100 px-3 py-1 text-xs text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200">
                    Unverify
                  </button>
                )}
              </>
            ) : isOwner ? (
              <>
                {post.approval_status === "rejected" ? (
                  <button type="button" onClick={resubmitForReview} disabled={busy}
                    className="rounded-md bg-emerald-600 px-3 py-1 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50">
                    Resubmit for review
                  </button>
                ) : post.approval_status === "approved" ? (
                  <span className="text-[11px] text-emerald-700 dark:text-emerald-400">Approved by admin</span>
                ) : (
                  <span className="text-[11px] text-slate-500 dark:text-slate-400">Awaiting admin review</span>
                )}
              </>
            ) : (
              <span className="text-[11px] text-slate-500 dark:text-slate-400">Read-only — admin approves.</span>
            )}
          </div>
        </div>

        <ContentPreview post={post} form={form} />

        <div className="grid gap-3 md:grid-cols-2">
          <Field label="Title">
            <input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Platform">
            <select value={form.platform} onChange={(e) => setForm({ ...form, platform: e.target.value })} className={inputCls}>
              {PLATFORMS.map((p) => <option key={p.value} value={p.value}>{p.label}</option>)}
            </select>
          </Field>

          <Field label="Date">
            <input type="date" value={form.scheduled_date} onChange={(e) => setForm({ ...form, scheduled_date: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Time (optional)">
            <input type="time" value={form.scheduled_time} onChange={(e) => setForm({ ...form, scheduled_time: e.target.value })} className={inputCls} />
          </Field>

          <Field label="Status">
            <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} className={inputCls}>
              {STATUSES.map((s) => <option key={s} value={s}>{STATUS_LABEL[s] ?? s}</option>)}
            </select>
          </Field>
          <Field label="Post URL (live link)">
            <input type="url" value={form.post_url} onChange={(e) => setForm({ ...form, post_url: e.target.value })} placeholder="https://instagram.com/p/..." className={inputCls} />
          </Field>

          <Field label="Video / asset URL (raw upload link)">
            <input type="url" value={form.video_url} onChange={(e) => setForm({ ...form, video_url: e.target.value })} placeholder="https://drive.google.com/... or wetransfer link" className={inputCls} />
          </Field>

          {isAdmin && (
            <Field label="Assigned to (creator)">
              <select value={form.creator_id} onChange={(e) => setForm({ ...form, creator_id: e.target.value })} className={inputCls}>
                {users.map((u) => (
                  <option key={u.id} value={u.id}>{u.name} · {(u.role || "").replace("_", " ")}</option>
                ))}
              </select>
            </Field>
          )}
        </div>

        <Field label="Caption">
          <textarea rows={3} value={form.caption} onChange={(e) => setForm({ ...form, caption: e.target.value })} className={inputCls} />
        </Field>
        <Field label="Hashtags">
          <input value={form.hashtags} onChange={(e) => setForm({ ...form, hashtags: e.target.value })} placeholder="comma or space separated" className={inputCls} />
        </Field>
        <Field label="Internal notes">
          <textarea rows={2} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} className={inputCls} />
        </Field>

        {/* Multi-platform clone */}
        {(isOwner || isAdmin) && (
          <div className="rounded-md border border-slate-200 p-3 dark:border-slate-800">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2 text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
              <span>Also post on</span>
              <span className="text-[10px] normal-case text-slate-500 dark:text-slate-500">creates a fresh pending row per platform</span>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              {PLATFORMS.filter((p) => p.value !== form.platform).map((p) => {
                const on = clonePicks.includes(p.value);
                return (
                  <button key={p.value} type="button" onClick={() => toggleClonePlatform(p.value)}
                    className={
                      "rounded-full border px-3 py-1 text-xs " +
                      (on
                        ? "border-emerald-500 bg-emerald-600 text-white"
                        : "border-slate-300 bg-white text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300")
                    }>
                    {p.label}
                  </button>
                );
              })}
              <button type="button" onClick={cloneToOtherPlatforms}
                disabled={busy || clonePicks.length === 0}
                className="ml-auto rounded-md bg-emerald-600 px-3 py-1 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50">
                Clone to {clonePicks.length || 0}
              </button>
            </div>
          </div>
        )}

        {/* Metrics */}
        <div className="rounded-md border border-slate-200 p-3 dark:border-slate-800">
          <div className="mb-2 text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
            Performance metrics
          </div>
          <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
            {[
              ["actual_reach", "Reach"],
              ["likes",        "Likes"],
              ["comments",     "Comments"],
              ["shares",       "Shares"],
            ].map(([k, label]) => (
              <Field key={k} label={label}>
                <input type="number" min="0" value={form[k]} onChange={(e) => setForm({ ...form, [k]: e.target.value })} className={inputCls} />
              </Field>
            ))}
          </div>
        </div>

        <ContentComments scheduleId={post.id} />

        {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}
        {ok  && <p className="text-sm text-emerald-600 dark:text-emerald-400">{ok}</p>}

        <div className="flex flex-wrap items-center justify-end gap-2 pt-2">
          {post.post_url && (
            <a href={post.post_url} target="_blank" rel="noreferrer" className="mr-auto text-xs text-emerald-600 hover:text-emerald-500 dark:text-emerald-400">
              ↗ open live post
            </a>
          )}
          {(isOwner || isAdmin) && (
            <button type="button" onClick={remove} disabled={busy}
              className="rounded-md bg-rose-600 px-3 py-1.5 text-xs text-white hover:bg-rose-500 disabled:opacity-50">
              Delete
            </button>
          )}
          {isAdmin && post.approval_status !== "approved" && (
            <button type="button" onClick={approve} disabled={busy}
              className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50">
              Approve
            </button>
          )}
          {isAdmin && post.approval_status !== "rejected" && (
            <button type="button" onClick={reject} disabled={busy}
              className="rounded-md bg-amber-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-amber-500 disabled:opacity-50">
              Reject
            </button>
          )}
          <button type="button" onClick={onClose} className="rounded-md bg-slate-100 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200">
            Close
          </button>
          {(isOwner || isAdmin) && (
            <button disabled={busy}
              className="rounded-md bg-emerald-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
              {busy ? "Saving…" : "Save changes"}
            </button>
          )}
        </div>
      </form>
    </div>
  );
}

function ContentPreview({ post, form }) {
  const platform = (form?.platform || post.platform || "instagram").toLowerCase();
  const tags = (form?.hashtags ?? "")
    .split(/[\s,]+/)
    .map((t) => t.replace(/^#/, "").trim())
    .filter(Boolean);
  const caption  = form?.caption ?? post.caption ?? "";
  const title    = form?.title   ?? post.title   ?? "";
  const postUrl  = form?.post_url ?? post.post_url ?? "";
  const time     = form?.scheduled_time || (post.scheduled_time ? String(post.scheduled_time).slice(0,5) : "");
  const date     = form?.scheduled_date || dayKey(post.scheduled_date);

  // Media thumbnail (if a MediaVault item is attached).
  const mediaUrl = post.media?.thumbnail_path
    ? `/storage/${post.media.thumbnail_path}`
    : null;

  return (
    <section className="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950/40">
      <div className="mb-2 flex items-center justify-between text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">
        <span>Content preview</span>
        <span className="capitalize">{platform} · {date}{time ? ` ${time}` : ""}</span>
      </div>

      <div className="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        {/* Mock platform header */}
        <div className="flex items-center gap-2 border-b border-slate-200 px-3 py-2 dark:border-slate-800">
          <div className={"grid h-7 w-7 place-items-center rounded-full text-[10px] font-bold text-white " +
            (platform === "instagram" ? "bg-gradient-to-br from-amber-500 via-rose-500 to-violet-600" :
             platform === "tiktok"    ? "bg-slate-900" :
             platform === "facebook"  ? "bg-blue-600" :
             platform === "youtube"   ? "bg-rose-600" :
                                        "bg-slate-500")}>
            {platform.slice(0,2).toUpperCase()}
          </div>
          <div>
            <div className="text-sm font-medium text-slate-900 dark:text-slate-100">
              {post.creator?.name ?? "Creator"}
            </div>
            <div className="text-[10px] text-slate-500 dark:text-slate-500">
              {time ? `at ${time}` : "draft"}
            </div>
          </div>
        </div>

        {/* Media or placeholder */}
        {mediaUrl ? (
          <img src={mediaUrl} alt="" className="h-56 w-full object-cover" />
        ) : (
          <div className="grid h-40 w-full place-items-center bg-slate-100 text-xs text-slate-500 dark:bg-slate-950 dark:text-slate-500">
            (no media attached)
          </div>
        )}

        {/* Body */}
        <div className="space-y-2 px-3 py-3">
          {title && <div className="text-sm font-semibold text-slate-900 dark:text-slate-100">{title}</div>}
          {caption ? (
            <p className="whitespace-pre-wrap text-sm text-slate-800 dark:text-slate-200">{caption}</p>
          ) : (
            <p className="text-xs italic text-slate-500 dark:text-slate-500">No caption yet.</p>
          )}
          {tags.length > 0 && (
            <div className="flex flex-wrap gap-1">
              {tags.map((t) => (
                <span key={t} className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700 dark:bg-emerald-700/20 dark:text-emerald-300">
                  #{t}
                </span>
              ))}
            </div>
          )}

          {/* Engagement row — shows live numbers from the form */}
          <div className="mt-2 flex items-center gap-4 border-t border-slate-200 pt-2 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-500">
            <span title="Reach">👁 {Number(form?.actual_reach ?? post.actual_reach ?? 0).toLocaleString()}</span>
            <span title="Likes">❤ {Number(form?.likes ?? post.likes ?? 0).toLocaleString()}</span>
            <span title="Comments">💬 {Number(form?.comments ?? post.comments ?? 0).toLocaleString()}</span>
            <span title="Shares">↗ {Number(form?.shares ?? post.shares ?? 0).toLocaleString()}</span>
            {postUrl && (
              <a href={postUrl} target="_blank" rel="noreferrer" className="ml-auto text-emerald-600 hover:text-emerald-500 dark:text-emerald-400">
                View on {platform} →
              </a>
            )}
          </div>
        </div>
      </div>
    </section>
  );
}

function ApprovalChip({ status }) {
  const map = {
    pending:  { cls: "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",   label: "In review" },
    approved: { cls: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300", label: "Approved" },
    rejected: { cls: "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-200",       label: "Rejected" },
  };
  const v = map[status ?? "pending"];
  return <span className={`rounded-full px-2 py-0.5 text-[10px] ${v.cls}`}>{v.label}</span>;
}

function StatusPill({ value }) {
  const map = {
    planned:     "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200",
    in_progress: "bg-sky-100 text-sky-700 dark:bg-sky-700/30 dark:text-sky-300",
    scheduled:   "bg-indigo-100 text-indigo-700 dark:bg-indigo-700/30 dark:text-indigo-300",
    published:   "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    failed:      "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-200",
  };
  const label =
    value === "planned"     ? "Created" :
    value === "in_progress" ? "In process" :
    value === "scheduled"   ? "Scheduled" :
    value === "published"   ? "Posted" :
    value === "failed"      ? "Failed" :
    String(value ?? "—");
  return (
    <span className={`rounded-full px-2 py-0.5 text-[10px] ${map[value] ?? "bg-slate-100 dark:bg-slate-800"}`}>
      {label}
    </span>
  );
}

function ApprovalDot({ status }) {
  const map = {
    pending:  { dot: "bg-amber-500",   label: "pending approval" },
    approved: { dot: "bg-emerald-500", label: "approved" },
    rejected: { dot: "bg-rose-500",    label: "rejected" },
  };
  const v = map[status ?? "pending"];
  return <span title={v.label} className={`inline-block h-1.5 w-1.5 rounded-full ${v.dot}`} />;
}

function NavButton({ onClick, children }) {
  return (
    <button
      onClick={onClick}
      className="rounded-md bg-slate-100 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
    >
      {children}
    </button>
  );
}

function Field({ label, hint, children }) {
  return (
    <label className="block">
      <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">{label}</span>
      <div className="mt-1">{children}</div>
      {hint && <span className="text-xs text-slate-500 dark:text-slate-500">{hint}</span>}
    </label>
  );
}

const inputCls =
  "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none " +
  "focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/30 " +
  "dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100";

function weekRange(d) {
  const date = new Date(d);
  const day  = (date.getDay() + 6) % 7;
  const mon  = new Date(date); mon.setDate(date.getDate() - day);
  const sun  = new Date(mon);  sun.setDate(mon.getDate() + 6);
  return { from: iso(mon), to: iso(sun) };
}

function shiftWeek({ from }, delta) {
  const d = new Date(from + "T00:00:00");
  d.setDate(d.getDate() + 7 * delta);
  return weekRange(d);
}

function buildDays(from, to) {
  const out = [];
  const a = new Date(from + "T00:00:00");
  const b = new Date(to + "T00:00:00");
  for (let d = new Date(a); d <= b; d.setDate(d.getDate() + 1)) out.push(iso(d));
  return out;
}

function iso(d) { return d.toISOString().slice(0, 10); }

/**
 * Normalize whatever the API returned (`"2026-04-28T00:00:00.000000Z"`,
 * `"2026-04-28"`, or a Date) to a canonical YYYY-MM-DD key.
 */
function dayKey(v) {
  if (!v) return "";
  if (v instanceof Date) return iso(v);
  const s = String(v);
  return s.length >= 10 ? s.slice(0, 10) : s;
}

function groupBy(arr, keyFn) {
  const m = {};
  for (const x of arr) (m[keyFn(x)] ||= []).push(x);
  return m;
}
