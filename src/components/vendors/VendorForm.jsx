import { useEffect, useRef, useState } from "react";
import { api } from "../../lib/api";
import { DAYS, sayFound, tenDigits } from "../../lib/vendors.js";
import { noteCls, wordsOf } from "../ui.jsx";

const BLANK = { name: "", mobile: "", email: "", owner_first_name: "", owner_middle_name: "", owner_last_name: "", other_phone: "", city: "", branch: "", address: "", postal_code: "", business_type: "" };
const BANK = { name: "", branch: "", holder: "", number: "" };

/** One form for a new vendor and for correcting one. It looks for the shop while it is typed. */
export default function VendorForm({ start, id = null, setup, saveWords, onSave, onCancel }) {
  const [v, setV] = useState(() => Object.fromEntries(Object.keys(BLANK).map((k) => [k, start?.[k] ?? ""])));
  const [days, setDays] = useState(() => start?.cod_days ?? []);
  const [bank, setBank] = useState(() => ({ ...BANK, ...start?.bank }));
  // A bank account that is there is only for an admin and who added the vendor.
  const bankShut = start?.has_bank && !start.may_read;
  const [found, setFound] = useState(null);
  const [errors, setErrors] = useState({});
  const [trouble, setTrouble] = useState("");
  const [busy, setBusy] = useState(false);
  const asked = useRef(0);
  const box = useRef(null);
  const number = tenDigits(v.mobile);

  // Ask once the number is whole or the name is there, a moment after the last letter.
  useEffect(() => {
    if (!number && v.name.trim().length < 4) { setFound(null); return; }
    const mine = ++asked.current;
    const t = setTimeout(() => {
      api.post("/vendors/check", { name: v.name, mobile: number || null, id })
        .then((r) => { if (mine === asked.current) setFound(r); })
        .catch(() => { if (mine === asked.current) setFound(null); });
    }, 600);
    return () => clearTimeout(t);
  }, [number, v.name, id]);

  async function submit(e) {
    e.preventDefault();
    setBusy(true); setTrouble(""); setErrors({});
    try {
      await onSave({ ...v, cod_days: days, ...(bankShut ? {} : { bank }) });
    } catch (err) {
      const wrong = err.body?.errors ?? {};
      setErrors(Object.fromEntries(Object.entries(wrong).map(([k, m]) => [k, m[0]])));
      setTrouble(Object.keys(wrong).length ? "" : wordsOf(err));
      const first = Object.keys(wrong)[0];
      if (first) box.current?.querySelector(`#v-${first.replace(".", "-")}`)?.focus();
      setBusy(false);
    }
  }

  const input = (key, label, more = {}, hint = "") => (
    <Field id={`v-${key}`} label={label} error={errors[key]} hint={hint} wide={more.wide}>
      <input id={`v-${key}`} value={v[key]} onChange={(e) => setV({ ...v, [key]: e.target.value })} className="field" autoComplete="off"
        aria-invalid={!!errors[key]} aria-describedby={`v-${key}-h`} type={more.type} inputMode={more.inputMode} />
    </Field>
  );
  // Until accounting has read the DMS's lists there is nothing to choose from, so it is typed.
  const choose = (key, label, choices) => choices?.length ? (
    <Field id={`v-${key}`} label={label} error={errors[key]}>
      <select id={`v-${key}`} value={v[key]} onChange={(e) => setV({ ...v, [key]: e.target.value })} className="field" aria-invalid={!!errors[key]} aria-describedby={`v-${key}-h`}>
        <option value="">Choose</option>
        {(choices.includes(v[key]) || !v[key] ? choices : [v[key], ...choices]).map((c) => <option key={c}>{c}</option>)}
      </select>
    </Field>
  ) : input(key, label);

  return (
    <form ref={box} onSubmit={submit} noValidate className="grid gap-x-5 gap-y-4 p-4 sm:grid-cols-2 sm:p-5">
      {input("name", "Shop name", { wide: true })}
      {input("mobile", "Mobile number", { inputMode: "tel" }, "Ten digits. The same number is the same vendor everywhere.")}
      {input("email", "Email", { type: "email" }, "The DMS needs one.")}
      {input("owner_first_name", "Owner's first name")}
      {input("owner_middle_name", "Middle name, if any")}
      {input("owner_last_name", "Owner's last name")}
      {input("other_phone", "Second phone, if any", { inputMode: "tel" })}
      {choose("city", "City", setup?.cities)}
      {choose("branch", "Packrs branch", setup?.branches)}
      {input("business_type", "What they sell")}
      {input("address", "Pickup address")}
      {input("postal_code", "Postal code, if any", { inputMode: "numeric" })}

      <fieldset className="sm:col-span-2">
        <legend className="text-sm font-medium">COD days</legend>
        <p className="soft text-sm">The weekdays this vendor's COD is paid out. Leave them empty and accounting goes by past payments.</p>
        <div className="mt-2 flex flex-wrap gap-2">
          {DAYS.map((d) => (
            <label key={d} className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-slate-300 px-3 has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-600 dark:border-slate-700 dark:has-[:checked]:bg-slate-800">
              <input type="checkbox" className="h-4 w-4 accent-brand-600" checked={days.includes(d)} onChange={(e) => setDays(e.target.checked ? [...days, d] : days.filter((x) => x !== d))} />{d}
            </label>
          ))}
        </div>
      </fieldset>
      <fieldset className="grid gap-x-5 gap-y-4 sm:col-span-2 sm:grid-cols-2">
        <legend className="text-sm font-medium">Bank account for COD</legend>
        {bankShut ? <p className="soft text-sm sm:col-span-2">Given. Only an admin or who added this vendor can see or change it.</p>
          : [["name", "Bank or wallet"], ["branch", "Its branch"], ["holder", "Name on the account"], ["number", "Account number"]].map(([k, label]) => (
            <Field key={k} id={`v-bank-${k}`} label={label} error={errors[`bank.${k}`]}>
              <input id={`v-bank-${k}`} value={bank[k] ?? ""} onChange={(e) => setBank({ ...bank, [k]: e.target.value })} className="field" autoComplete="off" aria-describedby={`v-bank-${k}-h`} />
            </Field>
          ))}
      </fieldset>
      <div aria-live="polite" className="space-y-1.5 sm:col-span-2">
        {sayFound(found).map(([tone, words]) => <p key={words} className={noteCls(tone)}>{words}</p>)}
      </div>
      {trouble && <p role="alert" className={`${noteCls("bad")} sm:col-span-2`}>{trouble}</p>}
      <div className="flex flex-wrap gap-2.5 sm:col-span-2">
        <button className="btn-main" disabled={busy || !!found?.here}>{busy ? "Saving" : saveWords}</button>
        <button type="button" className="btn" onClick={onCancel}>Cancel</button>
      </div>
    </form>
  );
}

export function Field({ id, label, error, hint, wide, children }) {
  return (
    <div className={wide ? "sm:col-span-2" : ""}>
      <label htmlFor={id} className="text-sm font-medium">{label}</label>
      {children}
      <p id={`${id}-h`} className={`mt-1 text-sm ${error ? noteCls("bad") : "soft"}`}>{error || hint}</p>
    </div>
  );
}
