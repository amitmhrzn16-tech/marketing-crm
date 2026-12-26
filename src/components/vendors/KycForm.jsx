import { useState } from "react";
import { api } from "../../lib/api";
import { DOCUMENTS, owner } from "../../lib/vendors.js";
import { noteCls, wordsOf } from "../ui.jsx";
import { Field } from "./VendorForm.jsx";

const START = { full_name: "", gender: "", father_name: "", grandfather_name: "", nationality: "Nepal", occupation: "Business", address: "", current_address: "", document_type: "citizenship", document_number: "", pan: "" };

/** The fields of the DMS's own KYC form. The names on it are the ones the DMS starts from too. */
export default function KycForm({ vendor, laterWords = "Cancel", onSaved, onLater }) {
  const had = vendor.kyc?.typed;
  const [k, setK] = useState(() => Object.fromEntries(Object.keys(START).map((x) => [x, had?.[x] ?? (x === "full_name" ? owner(vendor) : START[x])])));
  const [file, setFile] = useState(null);
  const [errors, setErrors] = useState({});
  const [trouble, setTrouble] = useState("");
  const [busy, setBusy] = useState(false);
  const set = (x) => (e) => setK({ ...k, [x]: e.target.value });

  async function submit(e) {
    e.preventDefault();
    const form = e.currentTarget;
    if (file?.size > 5 * 1024 * 1024) { setErrors({ document: "The file is larger than 5 MB." }); return; }
    setBusy(true); setTrouble(""); setErrors({});
    const body = new FormData();
    Object.entries(k).forEach(([x, value]) => body.append(x, value));
    if (file) body.append("document", file);
    try {
      onSaved(await api.post(`/vendors/${vendor.id}/kyc`, body));
    } catch (err) {
      const wrong = err.body?.errors ?? {};
      setErrors(Object.fromEntries(Object.entries(wrong).map(([x, m]) => [x, m[0]])));
      setTrouble(Object.keys(wrong).length ? "" : wordsOf(err));
      const first = Object.keys(wrong)[0];
      if (first) form.querySelector(`#k-${first}`)?.focus();
      setBusy(false);
    }
  }

  const input = (x, label, hint = "") => (
    <Field id={`k-${x}`} label={label} error={errors[x]} hint={hint}>
      <input id={`k-${x}`} value={k[x]} onChange={set(x)} className="field" autoComplete="off" aria-invalid={!!errors[x]} aria-describedby={`k-${x}-h`} />
    </Field>
  );
  const choose = (x, label, choices) => (
    <Field id={`k-${x}`} label={label} error={errors[x]}>
      <select id={`k-${x}`} value={k[x]} onChange={set(x)} className="field" aria-invalid={!!errors[x]} aria-describedby={`k-${x}-h`}>
        <option value="">Choose</option>
        {Object.entries(choices).map(([value, words]) => <option key={value} value={value}>{words}</option>)}
      </select>
    </Field>
  );

  return (
    <form onSubmit={submit} noValidate className="grid gap-x-5 gap-y-4 p-4 sm:grid-cols-2 sm:p-5">
      {input("full_name", "Full name, as on the document")}
      {choose("gender", "Gender", { male: "Male", female: "Female", other: "Other" })}
      {input("father_name", "Father's name")}
      {input("grandfather_name", "Grandfather's name")}
      {input("nationality", "Nationality")}
      {input("occupation", "Occupation")}
      {input("address", "Permanent address")}
      {input("current_address", "Current address", "Leave it empty when it is the same.")}
      {choose("document_type", "Document", DOCUMENTS)}
      {input("document_number", "Its number, if you have it")}
      {input("pan", "PAN or VAT number, if any")}
      <Field id="k-document" label="Photo or PDF of the document" error={errors.document} hint={vendor.kyc?.has_document ? "One is here already. Choose a file only to replace it." : "JPG, PNG or PDF, up to 5 MB."}>
        <input id="k-document" type="file" accept="image/jpeg,image/png,application/pdf" onChange={(e) => setFile(e.target.files[0] ?? null)} className="field py-2" aria-invalid={!!errors.document} aria-describedby="k-document-h" />
      </Field>
      {trouble && <p role="alert" className={`${noteCls("bad")} sm:col-span-2`}>{trouble}</p>}
      <div className="flex flex-wrap gap-2.5 sm:col-span-2">
        <button className="btn-main" disabled={busy}>{busy ? "Saving" : "Save KYC"}</button>
        <button type="button" className="btn" onClick={onLater}>{laterWords}</button>
      </div>
    </form>
  );
}
