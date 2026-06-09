import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";

const PLATFORMS = [
  { value: "instagram", label: "Instagram" },
  { value: "tiktok",    label: "TikTok" },
  { value: "facebook",  label: "Facebook" },
  { value: "youtube",   label: "YouTube" },
];

/**
 * Submit a new content post. Used by:
 *   - Creators on /content_creator/content (creator_id = self, locked)
 *   - Admins on /admin/content via "+ New content" (creator_id picker required)
 *
 * Picking multiple platforms creates one schedule per platform with the same
 * brief — same caption, same hashtags, same attachments.
 */
export default function AddContentDialog({ onClose, onCreated, defaultDate }) {
  const { user } = useAuth();
  const isAdmin = user.role === "admin";

  const today = defaultDate || new Date().toISOString().slice(0, 10);

  const [form, setForm] = useState({
    title:          "",
    video_url:      "",
    caption:        "",
    hashtags:       "",
    scheduled_date: today,
    scheduled_time: "",
    notes:          "",
    creator_id:     isAdmin ? "" : user.id,
  });
  const [platforms, setPlatforms]   = useState(["instagram"]);
  const [extraLinks, setExtraLinks] = useState([]);  // [{label, url}]
  const [files, setFiles]           = useState([]);  // File[]
  const [creators, setCreators]     = useState([]);
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");

  useEffect(() => {
    if (!isAdmin) return;
    api.get("/admin/users")
      .then((r) => {
        const list = (r.data ?? []).filter((u) => u.role === "content_creator");
        setCreators(list);
        if (list.length === 1) setForm((f) => ({ ...f, creator_id: list[0].id }));
      })
      .catch(() => {});
  }, [isAdmin]);

  function togglePlatform(value) {
    setPlatforms((prev) => prev.includes(value) ? prev.filter((p) => p !== value) : [...prev, value]);
  }
  function updateExtraLink(idx, key, value) {
    setExtraLinks((prev) => prev.map((l, i) => i === idx ? { ...l, [key]: value } : l));
  }
  function addExtraLink() { setExtraLinks((prev) => [...prev, { label: "", url: "" }]); }
  function removeExtraLink(idx) { setExtraLinks((prev) => prev.filter((_, i) => i !== idx)); }

  function onFilePick(e) {
    const picked = Array.from(e.target.files || []);
    setFiles((prev) => [...prev, ...picked]);
    e.target.value = ""; // allow re-picking the same file
  }
  function removeFile(idx) {
    setFiles((prev) => prev.filter((_, i) => i !== idx));
  }

  async function submit(e) {
    e.preventDefault();
    setErr("");

    if (!form.title.trim())        return setErr("Title is required.");
    if (platforms.length === 0)    return setErr("Pick at least one platform.");
    if (isAdmin && !form.creator_id) return setErr("Pick a creator to assign this to.");

    setBusy(true);
    try {
      const fd = new FormData();
      fd.append("title",          form.title.trim());
      fd.append("scheduled_date", form.scheduled_date);
      if (form.scheduled_time)  fd.append("scheduled_time", form.scheduled_time);
      if (form.video_url.trim()) fd.append("video_url", form.video_url.trim());
      if (form.caption)         fd.append("caption", form.caption);
      if (form.notes)           fd.append("notes", form.notes);
      if (isAdmin && form.creator_id) fd.append("creator_id", String(form.creator_id));

      // platforms[]
      platforms.forEach((p) => fd.append("platforms[]", p));
      // hashtags[] — server expects array
      form.hashtags
        .split(/[,\s]+/)
        .map((t) => t.replace(/^#/, "").trim())
        .filter(Boolean)
        .forEach((tag) => fd.append("hashtags[]", tag));
      // extra_links — JSON-encoded; backend parses
      const validLinks = extraLinks
        .map((l) => ({ label: l.label?.trim() || "", url: l.url?.trim() || "" }))
        .filter((l) => l.url);
      if (validLinks.length > 0) fd.append("extra_links", JSON.stringify(validLinks));
      // attachments[]
      files.forEach((f) => fd.append("attachments[]", f));

      await api.post("/content/schedules", fd);
      onCreated?.();
    } catch (e) {
      setErr(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-slate-950/40 p-4 pt-[5vh] pb-[5vh] backdrop-blur-sm">
      <form
        onSubmit={submit}
        className="w-full max-w-xl mx-4 max-h-[90vh] overflow-y-auto space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk"
      >
        <header className="flex items-start justify-between">
          <div>
            <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">
              {isAdmin ? "Assign new content" : "Submit new content"}
            </h3>
            <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
              {isAdmin
                ? "Pick a creator and the platforms to publish on. Each platform gets its own pending review row."
                : "Submit a brief — pick the platforms, attach the video and any other files. Admin reviews each platform's post separately before it goes live."}
            </p>
          </div>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </header>

        {isAdmin && (
          <Field label="Assign to creator">
            <select required value={form.creator_id}
              onChange={(e) => setForm({ ...form, creator_id: e.target.value })}
              className={inputCls}>
              <option value="">— pick a content creator —</option>
              {creators.map((c) => (
                <option key={c.id} value={c.id}>{c.name} · {c.email}</option>
              ))}
            </select>
            {creators.length === 0 && (
              <p className="mt-1 text-[11px] text-amber-600 dark:text-amber-400">
                No users with role <code>content_creator</code> found.
              </p>
            )}
          </Field>
        )}

        <Field label="Title">
          <input required value={form.title}
            onChange={(e) => setForm({ ...form, title: e.target.value })}
            placeholder="Short headline for this post"
            className={inputCls} />
        </Field>

        <Field label="Platforms">
          <div className="flex flex-wrap gap-2">
            {PLATFORMS.map((p) => {
              const on = platforms.includes(p.value);
              return (
                <button type="button" key={p.value} onClick={() => togglePlatform(p.value)}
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
          </div>
          {platforms.length > 1 && (
            <p className="mt-1 text-[11px] text-slate-500">One pending post will be created per platform.</p>
          )}
        </Field>

        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Scheduled date">
            <input type="date" required value={form.scheduled_date}
              onChange={(e) => setForm({ ...form, scheduled_date: e.target.value })}
              className={inputCls} />
          </Field>
          <Field label="Scheduled time (optional)">
            <input type="time" value={form.scheduled_time}
              onChange={(e) => setForm({ ...form, scheduled_time: e.target.value })}
              className={inputCls} />
          </Field>
        </div>

        <Field label="Video link (optional)">
          <input type="url" value={form.video_url}
            onChange={(e) => setForm({ ...form, video_url: e.target.value })}
            placeholder="https://drive.google.com/..., wetransfer link, .mp4"
            className={inputCls} />
        </Field>

        <Field label="Caption / description">
          <textarea rows={4} value={form.caption}
            onChange={(e) => setForm({ ...form, caption: e.target.value })}
            placeholder="Full post copy as it should appear when published…"
            className={inputCls} />
        </Field>

        <Field label="Hashtags">
          <input value={form.hashtags}
            onChange={(e) => setForm({ ...form, hashtags: e.target.value })}
            placeholder="#fashion, #newdrop, autumn23"
            className={inputCls} />
        </Field>

        {/* External / reference links */}
        <Section
          title="Other external links"
          hint="Reference docs, mood-boards, briefs, music sources — anything else useful for review.">
          {extraLinks.length === 0 && (
            <p className="text-[11px] italic text-slate-500 dark:text-slate-500">No links yet.</p>
          )}
          <ul className="space-y-2">
            {extraLinks.map((l, i) => (
              <li key={i} className="grid grid-cols-1 sm:grid-cols-[1fr_2fr_auto] gap-2">
                <input value={l.label} onChange={(e) => updateExtraLink(i, "label", e.target.value)}
                  placeholder="Label (e.g. Brief)" className={inputCls} />
                <input type="url" value={l.url} onChange={(e) => updateExtraLink(i, "url", e.target.value)}
                  placeholder="https://…" className={inputCls} />
                <button type="button" onClick={() => removeExtraLink(i)}
                  className="rounded-md bg-rose-50 px-2 text-xs text-rose-600 hover:bg-rose-100 dark:bg-rose-900/30 dark:text-rose-300">
                  ✕
                </button>
              </li>
            ))}
          </ul>
          <button type="button" onClick={addExtraLink}
            className="mt-2 text-xs text-emerald-600 hover:text-emerald-500 dark:text-emerald-400">
            + Add link
          </button>
        </Section>

        {/* File attachments */}
        <Section title="Attachments" hint="Stills, design files, alternative cuts, voice-over scripts… up to 50 MB each.">
          <label className="inline-block cursor-pointer rounded-md border border-dashed border-slate-300 px-3 py-2 text-xs text-slate-600 hover:border-emerald-400 dark:border-slate-700 dark:text-slate-300">
            <input type="file" multiple onChange={onFilePick} className="hidden" />
            + Pick files
          </label>
          {files.length > 0 && (
            <ul className="mt-2 space-y-1">
              {files.map((f, i) => (
                <li key={i} className="flex items-center justify-between rounded-md bg-slate-50 px-2 py-1 text-xs dark:bg-slate-900/40">
                  <span className="truncate text-slate-700 dark:text-slate-300">
                    {f.name} <span className="text-slate-400">· {humanSize(f.size)}</span>
                  </span>
                  <button type="button" onClick={() => removeFile(i)}
                    className="text-rose-500 hover:text-rose-400">remove</button>
                </li>
              ))}
            </ul>
          )}
        </Section>

        <Field label="Internal notes (optional)">
          <textarea rows={2} value={form.notes}
            onChange={(e) => setForm({ ...form, notes: e.target.value })}
            placeholder="Anything the reviewer should know"
            className={inputCls} />
        </Field>

        {err && <p className="text-sm text-rose-600 dark:text-rose-400">{err}</p>}

        <div className="flex items-center justify-end gap-2 pt-2">
          <button type="button" onClick={onClose}
            className="rounded-md bg-slate-100 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200">
            Cancel
          </button>
          <button disabled={busy}
            className="rounded-md bg-emerald-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
            {busy ? "Submitting…" : (isAdmin ? `Assign to ${platforms.length} platform${platforms.length === 1 ? "" : "s"}` : `Submit ${platforms.length} post${platforms.length === 1 ? "" : "s"} for review`)}
          </button>
        </div>
      </form>
    </div>
  );
}

const inputCls =
  "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100";

function Field({ label, children }) {
  return (
    <label className="block">
      <span className="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">{label}</span>
      {children}
    </label>
  );
}

function Section({ title, hint, children }) {
  return (
    <section className="rounded-md border border-slate-200 p-3 dark:border-slate-800">
      <div className="mb-2">
        <div className="text-xs font-medium text-slate-700 dark:text-slate-300">{title}</div>
        {hint && <div className="text-[11px] text-slate-500 dark:text-slate-500">{hint}</div>}
      </div>
      {children}
    </section>
  );
}

function humanSize(bytes) {
  if (!bytes) return "0 B";
  const units = ["B", "KB", "MB", "GB"];
  let i = 0; let n = bytes;
  while (n >= 1024 && i < units.length - 1) { n /= 1024; i++; }
  return `${n.toFixed(n < 10 && i > 0 ? 1 : 0)} ${units[i]}`;
}
