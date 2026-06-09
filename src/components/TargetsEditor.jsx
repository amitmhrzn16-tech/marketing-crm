import { useState } from "react";
import { api } from "../lib/api";

export default function TargetsEditor() {
  const [form, setForm] = useState({
    creator_id: "",
    target_date: new Date().toISOString().slice(0, 10),
    platform: "instagram",
    target_reach: 10000,
    target_posts: 2,
    target_conversions: 5,
    notes: "",
  });
  const [saving, setSaving] = useState(false);
  const [msg, setMsg]       = useState("");
  const [error, setError]   = useState("");

  async function save(e) {
    e.preventDefault();
    setSaving(true); setMsg(""); setError("");
    try {
      const res = await api.post("/admin/targets", {
        ...form,
        creator_id:         Number(form.creator_id),
        target_reach:       Number(form.target_reach),
        target_posts:       Number(form.target_posts),
        target_conversions: Number(form.target_conversions),
      });
      setMsg(`Target saved (#${res.id}).`);
    } catch (e) {
      setError(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : e.message);
    } finally {
      setSaving(false);
    }
  }

  const input =
    "mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 " +
    "dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100";

  const labelCls = "text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400";

  return (
    <div className="max-w-2xl space-y-5 p-4 sm:p-6">
      <header>
        <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Set Daily Target</h2>
        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">Per creator, per platform, per day.</p>
      </header>

      <form onSubmit={save} className="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="grid gap-4 md:grid-cols-2">
          <label className="block">
            <span className={labelCls}>Creator user ID</span>
            <input required type="number" className={input} value={form.creator_id}
              onChange={(e) => setForm({ ...form, creator_id: e.target.value })} />
          </label>
          <label className="block">
            <span className={labelCls}>Date</span>
            <input required type="date" className={input} value={form.target_date}
              onChange={(e) => setForm({ ...form, target_date: e.target.value })} />
          </label>
          <label className="block">
            <span className={labelCls}>Platform</span>
            <select className={input} value={form.platform}
              onChange={(e) => setForm({ ...form, platform: e.target.value })}>
              <option value="instagram">Instagram</option>
              <option value="tiktok">TikTok</option>
              <option value="facebook">Facebook</option>
              <option value="youtube">YouTube</option>
            </select>
          </label>
          <label className="block">
            <span className={labelCls}>Target reach</span>
            <input type="number" min="0" className={input} value={form.target_reach}
              onChange={(e) => setForm({ ...form, target_reach: e.target.value })} />
          </label>
          <label className="block">
            <span className={labelCls}>Target posts</span>
            <input type="number" min="0" className={input} value={form.target_posts}
              onChange={(e) => setForm({ ...form, target_posts: e.target.value })} />
          </label>
          <label className="block">
            <span className={labelCls}>Target conversions</span>
            <input type="number" min="0" className={input} value={form.target_conversions}
              onChange={(e) => setForm({ ...form, target_conversions: e.target.value })} />
          </label>
        </div>

        <label className="block">
          <span className={labelCls}>Notes</span>
          <textarea rows={2} className={input} value={form.notes}
            onChange={(e) => setForm({ ...form, notes: e.target.value })} />
        </label>

        {msg   && <p className="text-sm text-emerald-600 dark:text-emerald-400">{msg}</p>}
        {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

        <button disabled={saving} className="rounded-md bg-emerald-600 px-4 py-2 text-sm text-white hover:bg-emerald-500 disabled:opacity-60">
          {saving ? "Saving…" : "Save target"}
        </button>
      </form>
    </div>
  );
}
