import { useEffect, useRef, useState } from "react";
import { api } from "../../lib/api";
import { fillBox } from "../../lib/box.js";
import { sayFound, tenDigits } from "../../lib/vendors.js";
import { noteCls, wordsOf } from "../ui.jsx";

const BLANK = { name: "", mobile: "", email: "", owner_first_name: "", owner_last_name: "", city: "", branch: "", address: "", business_type: "" };

/** One form for a new vendor and for correcting one. It looks for the shop while it is typed. */
export default function VendorForm({ start, id = null, setup, saveWords, onSave, onCancel }) {
  const [v, setV] = useState(() => Object.fromEntries(Object.keys(BLANK).map((k) => [k, start?.[k] ?? ""])));
  const [found, setFound] = useState(null);
  const [errors, setErrors] = useState({});
  const [trouble, setTrouble] = useState("");
  const [busy, setBusy] = useState(false);
  const asked = useRef(0);
  const box = useRef(null);
  const number = tenDigits(v.mobile);

  const full = Object.values(v).filter((x) => String(x).trim()).length / Object.keys(BLANK).length;
  useEffect(() => { if (!id) fillBox(full); }, [full, id]);
  useEffect(() => () => fillBox(0), []);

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
      await onSave(v);
    } catch (err) {
      const wrong = err.body?.errors ?? {};
      setErrors(Object.fromEntries(Object.entries(wrong).map(([k, m]) => [k, m[0]])));
      setTrouble(Object.keys(wrong).length ? "" : wordsOf(err));
      const first = Object.keys(wrong)[0];
      if (first) box.current?.querySelector(`#v-${first}`)?.focus();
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
      {input("owner_last_name", "Owner's last name")}
      {choose("city", "City", setup?.cities)}
      {choose("branch", "Packrs branch", setup?.branches)}
      {input("business_type", "What they sell")}
      {input("address", "Pickup address")}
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

function Field({ id, label, error, hint, wide, children }) {
  return (
    <div className={wide ? "sm:col-span-2" : ""}>
      <label htmlFor={id} className="text-sm font-medium">{label}</label>
      {children}
      <p id={`${id}-h`} className={`mt-1 text-sm ${error ? noteCls("bad") : "soft"}`}>{error || hint}</p>
    </div>
  );
}
