import { useState } from "react";
import { api } from "../lib/api";

const STATUSES   = ["New", "In-Progress", "Added"];
const PRIORITIES = ["Low", "Medium", "High", "Urgent"];

export default function AddClientDialog({ initial, onClose, onSaved }) {
  const isEdit = !!initial;
  const [form, setForm] = useState({
    name:                    initial?.name ?? "",
    mobile:                  initial?.mobile ?? "",
    email:                   initial?.email ?? "",
    address:                 initial?.address ?? "",
    business_type:           initial?.business_type ?? "",
    birthday:                initial?.birthday?.slice(0, 10) ?? "",
    status:                  initial?.status ?? "New",
    priority:                initial?.priority ?? "Medium",
    website:                 initial?.website ?? "",
    facebook_url:            initial?.facebook_url ?? "",
    instagram_url:           initial?.instagram_url ?? "",
    linkedin_url:            initial?.linkedin_url ?? "",
    twitter_url:             initial?.twitter_url ?? "",
    remarks:                 initial?.remarks ?? "",
    onboarding_date:         initial?.onboarding_date?.slice(0, 10) ?? new Date().toISOString().slice(0, 10),
    total_sale_value:        initial?.total_sale_value ?? 0,
    expected_annual_revenue: initial?.expected_annual_revenue ?? 0,
    projected_sales:         initial?.projected_sales ?? 0,
    pan_number:              initial?.pan_number ?? "",
    citizenship_id:          initial?.citizenship_id ?? "",
    kyc_business_complete:   initial?.kyc_business_complete ?? false,
    kyc_personal_complete:   initial?.kyc_personal_complete ?? false,
  });
  const [busy, setBusy]   = useState(false);
  const [error, setError] = useState("");

  async function submit(e) {
    e.preventDefault();
    setBusy(true); setError("");
    try {
      const body = {
        ...form,
        // Empty date input → clear the birthday rather than send "".
        birthday:                form.birthday || null,
        total_sale_value:        Number(form.total_sale_value) || 0,
        expected_annual_revenue: Number(form.expected_annual_revenue) || 0,
        projected_sales:         Number(form.projected_sales) || 0,
      };
      const saved = isEdit
        ? await api.patch(`/clients/${initial.id}`, body)
        : await api.post("/clients", body);
      onSaved(saved);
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
        className="w-full max-w-2xl mx-4 max-h-[90vh] overflow-y-auto space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:shadow-cardDk"
      >
        <div className="flex items-center justify-between">
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">
            {isEdit ? `Edit ${initial.name}` : "New client"}
          </h3>
          <button type="button" onClick={onClose} className="text-sm text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">✕</button>
        </div>

        <div className="grid gap-4 md:grid-cols-2">
          <Field label="Full name">
            <input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Mobile">
            <input required value={form.mobile} onChange={(e) => setForm({ ...form, mobile: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Email">
            <input required type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Business type">
            <input value={form.business_type} onChange={(e) => setForm({ ...form, business_type: e.target.value })} className={inputCls} placeholder="e.g. Retail · Services · Wholesale" />
          </Field>
          <div className="md:col-span-2">
            <Field label="Address">
              <input value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} className={inputCls} />
            </Field>
          </div>
          <Field label="Status">
            <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} className={inputCls}>
              {STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}
            </select>
          </Field>
          <Field label="Priority">
            <select value={form.priority} onChange={(e) => setForm({ ...form, priority: e.target.value })} className={inputCls}>
              {PRIORITIES.map((p) => <option key={p} value={p}>{p}</option>)}
            </select>
          </Field>
          <Field label="Birthday">
            <input
              type="date"
              max={new Date().toISOString().slice(0, 10)}
              value={form.birthday}
              onChange={(e) => setForm({ ...form, birthday: e.target.value })}
              className={inputCls}
            />
            <span className="mt-1 block text-[11px] text-slate-500 dark:text-slate-500">
              Shows on the dashboard birthday panel for the promo SMS.
            </span>
          </Field>
          <Field label="Onboarding date">
            <input type="date" value={form.onboarding_date} onChange={(e) => setForm({ ...form, onboarding_date: e.target.value })} className={inputCls} />
          </Field>

          <MoneyField label="Total sale value (NPR)"        value={form.total_sale_value}        onChange={(v) => setForm({ ...form, total_sale_value: v })} />
          <MoneyField label="Expected annual revenue (NPR)" value={form.expected_annual_revenue} onChange={(v) => setForm({ ...form, expected_annual_revenue: v })} />
          <MoneyField label="Projected sales (NPR)"         value={form.projected_sales}         onChange={(v) => setForm({ ...form, projected_sales: v })} />

          <Field label="PAN number">
            <input value={form.pan_number} onChange={(e) => setForm({ ...form, pan_number: e.target.value })} className={inputCls} />
          </Field>
          <Field label="Citizenship ID">
            <input value={form.citizenship_id} onChange={(e) => setForm({ ...form, citizenship_id: e.target.value })} className={inputCls} />
          </Field>

          <div className="md:col-span-2">
            <div className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">Social & web</div>
          </div>
          <Field label="Website">
            <input type="url" value={form.website} onChange={(e) => setForm({ ...form, website: e.target.value })} placeholder="https://example.com" className={inputCls} />
          </Field>
          <Field label="Facebook">
            <input type="url" value={form.facebook_url} onChange={(e) => setForm({ ...form, facebook_url: e.target.value })} placeholder="https://facebook.com/handle" className={inputCls} />
          </Field>
          <Field label="Instagram">
            <input type="url" value={form.instagram_url} onChange={(e) => setForm({ ...form, instagram_url: e.target.value })} placeholder="https://instagram.com/handle" className={inputCls} />
          </Field>
          <Field label="LinkedIn">
            <input type="url" value={form.linkedin_url} onChange={(e) => setForm({ ...form, linkedin_url: e.target.value })} placeholder="https://linkedin.com/in/handle" className={inputCls} />
          </Field>
          <Field label="Twitter / X">
            <input type="url" value={form.twitter_url} onChange={(e) => setForm({ ...form, twitter_url: e.target.value })} placeholder="https://x.com/handle" className={inputCls} />
          </Field>

          <div className="md:col-span-2">
            <Field label="Remarks">
              <textarea
                rows={3}
                value={form.remarks}
                onChange={(e) => setForm({ ...form, remarks: e.target.value })}
                placeholder="Any client-level notes…"
                className={inputCls}
              />
            </Field>
          </div>
        </div>

        <div className="flex gap-4 pt-1">
          <label className="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" checked={form.kyc_business_complete} onChange={(e) => setForm({ ...form, kyc_business_complete: e.target.checked })} className="accent-emerald-600" />
            Business KYC complete
          </label>
          <label className="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" checked={form.kyc_personal_complete} onChange={(e) => setForm({ ...form, kyc_personal_complete: e.target.checked })} className="accent-emerald-600" />
            Personal KYC complete
          </label>
        </div>

        {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

        <div className="flex justify-end gap-2 pt-2">
          <button type="button" onClick={onClose} className="rounded-md bg-slate-100 px-4 py-2 text-sm text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">Cancel</button>
          <button disabled={busy} className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:opacity-60">
            {busy ? "Saving…" : isEdit ? "Save changes" : "Create client"}
          </button>
        </div>
      </form>
    </div>
  );
}

const inputCls =
  "mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none " +
  "focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/30 " +
  "dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100";

function MoneyField({ label, value, onChange }) {
  return (
    <label className="block">
      <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">{label}</span>
      <div className="relative mt-1">
        <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-500 dark:text-slate-500">Rs.</span>
        <input
          type="number" min="0" step="0.01"
          value={value}
          onChange={(e) => onChange(e.target.value)}
          className={inputCls.replace("px-3", "pl-10 pr-3")}
        />
      </div>
    </label>
  );
}

function Field({ label, children }) {
  return (
    <label className="block">
      <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">{label}</span>
      {children}
    </label>
  );
}
