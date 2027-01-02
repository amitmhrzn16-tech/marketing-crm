import { useEffect, useState } from "react";
import CareBlock from "../components/vendors/CareBlock.jsx";
import ClientVisits from "../components/ClientVisits.jsx";
import { Link, useNavigate, useParams } from "react-router-dom";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";
import { useAuth } from "../context/AuthContext.jsx";
import AddClientDialog from "../components/AddClientDialog.jsx";
import PriorityPill, { PRIORITIES } from "../components/PriorityPill.jsx";
import ComposeMessageDialog from "../components/ComposeMessageDialog.jsx";
import { StatusPill } from "./Clients.jsx";

const STATUSES = ["New", "In-Progress", "Added"];

export default function ClientDetail() {
  const { id } = useParams();
  const { user } = useAuth();
  const nav = useNavigate();
  const [client, setClient] = useState(null);
  const [users, setUsers]   = useState([]);
  const [comments, setComments]     = useState([]);
  const [activities, setActivities] = useState([]);
  const [attachments, setAttachments] = useState([]);
  const [triggers, setTriggers]     = useState([]);
  const [messages, setMessages]     = useState([]);
  const [composeOpen, setComposeOpen] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError]   = useState("");
  const [editing, setEditing] = useState(false);

  const backTo = user.role === "admin" ? "/admin/clients" : "/sales_marketing/clients";

  useEffect(() => { load(); /* eslint-disable-next-line */ }, [id]);

  async function load() {
    setLoading(true); setError("");
    try {
      const [c, cm, act, att, trg, msg] = await Promise.all([
        api.get(`/clients/${id}`),
        api.get(`/clients/${id}/comments`).catch(() => []),
        api.get(`/clients/${id}/activities`).catch(() => []),
        api.get(`/clients/${id}/attachments`).catch(() => []),
        api.get(`/automations`).catch(() => []),
        api.get(`/clients/${id}/messages`).catch(() => ({ messages: [] })),
      ]);
      setClient(c);
      setComments(cm);
      setActivities(act);
      setAttachments(att);
      setTriggers(trg);
      setMessages(msg.messages ?? []);
      if (user.role === "admin") {
        const u = await api.get("/admin/users").catch(() => ({ data: [] }));
        setUsers(u.data ?? []);
      }
    } catch (e) { setError(e.body?.message ?? e.message); }
    finally     { setLoading(false); }
  }

  async function patch(partial) {
    try {
      const updated = await api.patch(`/clients/${id}`, partial);
      setClient(updated);
      const act = await api.get(`/clients/${id}/activities`).catch(() => []);
      setActivities(act);
    } catch (e) {
      setError(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    }
  }

  async function addComment(body) {
    const c = await api.post(`/clients/${id}/comments`, { body });
    setComments((prev) => [c, ...prev]);
    const act = await api.get(`/clients/${id}/activities`).catch(() => []);
    setActivities(act);
  }

  async function deleteComment(commentId) {
    await api.del(`/clients/${id}/comments/${commentId}`);
    setComments((prev) => prev.filter((c) => c.id !== commentId));
  }

  async function removeClient() {
    if (!confirm(`Delete ${client.name}? This cannot be undone.`)) return;
    await api.del(`/clients/${id}`);
    nav(backTo);
  }

  async function uploadFile(file) {
    const fd = new FormData();
    fd.append("file", file);
    const token = localStorage.getItem("crm_token");
    const res = await fetch(`/api/clients/${id}/attachments`, {
      method: "POST",
      headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
      body: fd,
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.message ?? "Upload failed");
    setAttachments((prev) => [data, ...prev]);
    const act = await api.get(`/clients/${id}/activities`).catch(() => []);
    setActivities(act);
  }

  async function removeAttachment(attId) {
    await api.del(`/clients/${id}/attachments/${attId}`);
    setAttachments((prev) => prev.filter((a) => a.id !== attId));
  }

  // Fetch through /api (carries the auth token, bypasses the SPA catch-all and
  // the /storage symlink) and open the file via a blob URL.
  async function viewAttachment(attId) {
    const token = localStorage.getItem("crm_token");
    const res = await fetch(`/api/clients/${id}/attachments/${attId}`, {
      headers: { Authorization: `Bearer ${token}` },
    });
    if (!res.ok) {
      let detail = `${res.status} ${res.statusText}`;
      try {
        const body = await res.clone().json();
        if (body?.message) detail = body.message;
      } catch { /* not JSON */ }
      throw new Error(`Could not open attachment: ${detail}`);
    }
    const url = URL.createObjectURL(await res.blob());
    window.open(url, "_blank", "noopener");
    setTimeout(() => URL.revokeObjectURL(url), 60_000);
  }

  async function runTrigger(triggerId) {
    await api.post(`/clients/${id}/triggers/${triggerId}/run`);
    const [c, act] = await Promise.all([
      api.get(`/clients/${id}`),
      api.get(`/clients/${id}/activities`).catch(() => []),
    ]);
    setClient(c);
    setActivities(act);
  }

  if (loading) return <div className="p-6 text-sm text-slate-500 dark:text-slate-400">Loading…</div>;
  if (error)   return <div className="p-6 text-sm text-rose-600 dark:text-rose-400">{error}</div>;
  if (!client) return null;

  const totalValue =
    Number(client.total_sale_value ?? 0) +
    Number(client.expected_annual_revenue ?? 0) +
    Number(client.projected_sales ?? 0);

  return (
    <div className="space-y-6 p-4 sm:p-6">
      <div>
        <Link to={backTo} className="text-sm text-slate-500 hover:text-brand-600 dark:text-slate-400 dark:hover:text-brand-400">
          ← All clients
        </Link>
      </div>

      <header className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <div className="flex items-center gap-3">
            <h2 className="text-2xl font-semibold text-slate-900 dark:text-slate-100">{client.name}</h2>
            <PriorityPill value={client.priority ?? "Medium"} />
          </div>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            {client.business_type ?? "No business type"} · {client.email} · {client.mobile}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <select
            value={client.status}
            onChange={(e) => patch({ status: e.target.value })}
            className={selectCls}
          >
            {STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}
          </select>
          <select
            value={client.priority ?? "Medium"}
            onChange={(e) => patch({ priority: e.target.value })}
            className={selectCls}
            title="Priority"
          >
            {PRIORITIES.map((p) => <option key={p} value={p}>{p}</option>)}
          </select>
          {user.role === "admin" && (
            <select
              value={client.assigned_user_id ?? ""}
              onChange={(e) => patch({ assigned_user_id: e.target.value ? Number(e.target.value) : null })}
              className={selectCls}
            >
              <option value="">Unassigned</option>
              {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select>
          )}
          <button
            onClick={() => setComposeOpen(true)}
            className="rounded-md bg-press px-4 py-2 text-sm font-medium text-onpress hover:bg-press-over"
          >
            ＋ Message
          </button>
          <button
            onClick={() => setEditing(true)}
            className="rounded-md bg-slate-100 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
          >
            Edit
          </button>
          {user.role === "admin" && (
            <button
              onClick={removeClient}
              className="rounded-md bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-500"
            >
              Delete
            </button>
          )}
        </div>
      </header>

      <section className="grid gap-4 md:grid-cols-4">
        <Card label="Status"><div className="pt-1"><StatusPill value={client.status} /></div></Card>
        <Card label="Total revenue" value={fmtNpr(totalValue)} accent="emerald" />
        <Card label="Expected annual" value={fmtNpr(client.expected_annual_revenue)} />
        <Card label="Projected sales" value={fmtNpr(client.projected_sales)} />
      </section>

      <CareBlock id={client.id} className="panel grid gap-x-10 gap-y-5 p-5 sm:p-6 lg:grid-cols-2" />

      <div className="grid gap-6 lg:grid-cols-2">
        <Section title="Profile">
          <Row label="Full name"       value={client.name} />
          <Row label="Email"           value={client.email} />
          <Row label="Mobile"          value={client.mobile} />
          <Row label="Business type"   value={client.business_type ?? "—"} />
          <Row label="Address"         value={client.address ?? "—"} />
          <Row label="Birthday"        value={client.birthday ? new Date(client.birthday).toLocaleDateString() : "—"} />
          <Row label="Assigned user"   value={client.assigned_user?.name ?? "Unassigned"} />
          <Row label="Onboarding date" value={client.added_from ? "In the DMS before it was listed here" : client.onboarding_date ? new Date(client.onboarding_date).toLocaleDateString() : "—"} />
        </Section>

        <Section title="KYC documents">
          <Row label="PAN number"     value={client.pan_number ?? "—"} />
          <Row label="Citizenship ID" value={client.citizenship_id ?? "—"} />
          <div className="mt-3 space-y-2">
            <KycToggle label="Business KYC complete" on={client.kyc_business_complete} onChange={(v) => patch({ kyc_business_complete: v })} />
            <KycToggle label="Personal KYC complete" on={client.kyc_personal_complete} onChange={(v) => patch({ kyc_personal_complete: v })} />
          </div>
        </Section>

        <Section title="Sales & revenue (NPR)">
          <Row label="Total sale value"        value={fmtNpr(client.total_sale_value)} />
          <Row label="Expected annual revenue" value={fmtNpr(client.expected_annual_revenue)} />
          <Row label="Projected sales"         value={fmtNpr(client.projected_sales)} />
          <Row label="Combined"                value={fmtNpr(totalValue)} bold />
        </Section>

        <Socials client={client} />

        <Remarks value={client.remarks} onSave={(remarks) => patch({ remarks })} />

        <Comments items={comments} onAdd={addComment} onDelete={deleteComment} me={user} />

        <Attachments items={attachments} onUpload={uploadFile} onDelete={removeAttachment} onView={viewAttachment} me={user} />

        <Triggers triggers={triggers} onRun={runTrigger} lastTriggerType={client.last_trigger_type} lastTriggerSent={client.last_trigger_sent} />
      </div>

      <ClientVisits clientId={id} />

      <ClientMessages items={messages} onOpenCompose={() => setComposeOpen(true)} />

      <ActivityLog items={activities} />

      {composeOpen && (
        <ComposeMessageDialog
          client={client}
          onClose={() => setComposeOpen(false)}
          onSent={load}
        />
      )}

      {editing && (
        <AddClientDialog
          initial={client}
          onClose={() => setEditing(false)}
          onSaved={(c) => { setClient(c); setEditing(false); load(); }}
        />
      )}
    </div>
  );
}

function Comments({ items, onAdd, onDelete, me }) {
  const [body, setBody] = useState("");
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");

  async function submit(e) {
    e.preventDefault();
    if (!body.trim()) return;
    setBusy(true); setErr("");
    try { await onAdd(body.trim()); setBody(""); }
    catch (e) { setErr(e.body?.message ?? e.message); }
    finally { setBusy(false); }
  }

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <h3 className="mb-3 text-base font-semibold text-slate-900 dark:text-slate-100">
        Comments <span className="ml-1 text-xs font-normal text-slate-500 dark:text-slate-500">({items.length})</span>
      </h3>

      <form onSubmit={submit} className="mb-4 space-y-2">
        <textarea
          rows={2}
          value={body}
          onChange={(e) => setBody(e.target.value)}
          placeholder="Leave a remark for the team…"
          className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
        />
        <div className="flex items-center justify-between">
          {err && <span className="text-xs text-rose-600 dark:text-rose-400">{err}</span>}
          <div className="ml-auto">
            <button disabled={busy || !body.trim()} className="rounded-md bg-press px-3 py-1.5 text-sm text-onpress hover:bg-press-over disabled:opacity-50">
              {busy ? "Posting…" : "Post comment"}
            </button>
          </div>
        </div>
      </form>

      <ul className="space-y-3">
        {items.length === 0 && <p className="text-sm text-slate-500 dark:text-slate-500">No comments yet.</p>}
        {items.map((c) => (
          <li key={c.id} className="rounded-md border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-950/40">
            <div className="mb-1 flex items-center justify-between text-xs">
              <span className="font-medium text-slate-700 dark:text-slate-300">{c.user?.name ?? "Unknown"}</span>
              <span className="text-slate-500 dark:text-slate-500">{new Date(c.created_at).toLocaleString()}</span>
            </div>
            <div className="text-sm text-slate-900 dark:text-slate-100 whitespace-pre-wrap">{c.body}</div>
            {(c.user_id === me.id || me.role === "admin") && (
              <div className="mt-1 text-right">
                <button onClick={() => onDelete(c.id)} className="text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">
                  delete
                </button>
              </div>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}

function ActivityLog({ items }) {
  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <h3 className="mb-3 text-base font-semibold text-slate-900 dark:text-slate-100">
        Activity log <span className="ml-1 text-xs font-normal text-slate-500 dark:text-slate-500">({items.length})</span>
      </h3>
      {items.length === 0 && <p className="text-sm text-slate-500 dark:text-slate-500">No activity yet.</p>}
      <ol className="relative space-y-3 border-l border-slate-200 pl-4 dark:border-slate-800">
        {items.map((a) => (
          <li key={a.id} className="relative">
            <span className="absolute -left-[21px] top-1.5 inline-block h-2.5 w-2.5 rounded-full bg-emerald-500" />
            <div className="text-sm text-slate-900 dark:text-slate-100">
              <span className="font-medium">{a.user?.name ?? "System"}</span>{" "}
              <span className="text-slate-600 dark:text-slate-400">{describe(a)}</span>
            </div>
            <div className="text-xs text-slate-500 dark:text-slate-500">
              {new Date(a.created_at).toLocaleString()}
            </div>
          </li>
        ))}
      </ol>
    </section>
  );
}

function describe(a) {
  const f = (s) => s === "" || s == null ? "—" : s;
  switch (a.type) {
    case "created":          return `created this client`;
    case "status_changed":   return `changed status from ${f(a.from_value)} to ${f(a.to_value)}`;
    case "priority_changed": return `changed priority from ${f(a.from_value)} to ${f(a.to_value)}`;
    case "assigned":         return `changed assignee (${f(a.from_value)} → ${f(a.to_value)})`;
    case "kyc_business":     return `set Business KYC to ${a.to_value === "1" ? "complete" : "pending"}`;
    case "kyc_personal":     return `set Personal KYC to ${a.to_value === "1" ? "complete" : "pending"}`;
    case "comment_added":    return `commented: "${f(a.to_value)}"`;
    default:                 return `updated ${a.field} (${f(a.from_value)} → ${f(a.to_value)})`;
  }
}

function Card({ label, value, accent, children }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      {value !== undefined
        ? <div className={`mt-1 text-2xl font-semibold ${color}`}>{value}</div>
        : children}
    </div>
  );
}

function Section({ title, children }) {
  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <h3 className="mb-3 text-base font-semibold text-slate-900 dark:text-slate-100">{title}</h3>
      <dl className="space-y-1.5">{children}</dl>
    </section>
  );
}

function Row({ label, value, bold }) {
  return (
    <div className="flex items-baseline justify-between gap-3 text-sm">
      <dt className="text-slate-500 dark:text-slate-400">{label}</dt>
      <dd className={bold ? "font-semibold text-slate-900 dark:text-slate-100" : "text-slate-900 dark:text-slate-100"}>{value}</dd>
    </div>
  );
}

function KycToggle({ label, on, onChange }) {
  return (
    <label className="flex items-center justify-between gap-3 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm dark:border-slate-800 dark:bg-slate-950/40">
      <span className={on ? "text-emerald-700 dark:text-emerald-300" : "text-slate-600 dark:text-slate-400"}>
        {on ? "✓ " : "○ "}{label}
      </span>
      <input
        type="checkbox"
        checked={on}
        onChange={(e) => onChange(e.target.checked)}
        className="accent-brand-600"
      />
    </label>
  );
}

const selectCls =
  "rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 " +
  "dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100";

function Socials({ client }) {
  const items = [
    { key: "website",       label: "Website",   href: client.website },
    { key: "facebook_url",  label: "Facebook",  href: client.facebook_url },
    { key: "instagram_url", label: "Instagram", href: client.instagram_url },
    { key: "linkedin_url",  label: "LinkedIn",  href: client.linkedin_url },
    { key: "twitter_url",   label: "Twitter",   href: client.twitter_url },
  ].filter((i) => i.href);

  return (
    <Section title="Social & web">
      {items.length === 0
        ? <p className="text-sm text-slate-500 dark:text-slate-500">No links saved yet.</p>
        : (
          <ul className="space-y-1.5">
            {items.map((i) => (
              <li key={i.key} className="flex items-baseline justify-between gap-3 text-sm">
                <span className="text-slate-500 dark:text-slate-400">{i.label}</span>
                <a href={i.href} target="_blank" rel="noreferrer" className="max-w-[65%] truncate text-brand-600 hover:text-brand-500 dark:text-brand-400 dark:hover:text-brand-300">
                  {i.href}
                </a>
              </li>
            ))}
          </ul>
        )}
    </Section>
  );
}

function Remarks({ value, onSave }) {
  const [draft, setDraft] = useState(value ?? "");
  const [busy, setBusy]   = useState(false);
  const [msg, setMsg]     = useState("");

  useEffect(() => { setDraft(value ?? ""); }, [value]);

  async function save() {
    setBusy(true); setMsg("");
    try { await onSave(draft); setMsg("Saved."); setTimeout(() => setMsg(""), 1500); }
    finally { setBusy(false); }
  }

  return (
    <Section title="Remarks">
      <textarea
        rows={4}
        value={draft}
        onChange={(e) => setDraft(e.target.value)}
        placeholder="Long-form notes about this client…"
        className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
      />
      <div className="mt-2 flex items-center justify-end gap-3">
        {msg && <span className="text-xs text-emerald-600 dark:text-emerald-400">{msg}</span>}
        <button
          onClick={save}
          disabled={busy || draft === (value ?? "")}
          className="rounded-md bg-press px-3 py-1.5 text-sm text-onpress hover:bg-press-over disabled:opacity-50"
        >
          {busy ? "Saving…" : "Save remarks"}
        </button>
      </div>
    </Section>
  );
}

function Attachments({ items, onUpload, onDelete, onView, me }) {
  const [busy, setBusy] = useState(false);
  const [err, setErr]   = useState("");

  async function view(attId) {
    setErr("");
    try { await onView(attId); }
    catch (e) { setErr(e.message); }
  }
  const ref = (() => { let r; return (el) => { if (el) r = el; else return r; }; })();

  async function pick(e) {
    const f = e.target.files?.[0];
    if (!f) return;
    setBusy(true); setErr("");
    try { await onUpload(f); e.target.value = ""; }
    catch (e) { setErr(e.message); }
    finally { setBusy(false); }
  }

  return (
    <Section title={`Attachments (${items.length})`}>
      <div className="mb-3 flex items-center gap-2">
        <label className="cursor-pointer rounded-md bg-press px-3 py-1.5 text-sm font-medium text-onpress hover:bg-press-over">
          {busy ? "Uploading…" : "+ Upload file"}
          <input type="file" hidden disabled={busy} onChange={pick} />
        </label>
        {err && <span className="text-xs text-rose-600 dark:text-rose-400">{err}</span>}
      </div>
      {items.length === 0
        ? <p className="text-sm text-slate-500 dark:text-slate-500">No attachments yet.</p>
        : (
          <ul className="space-y-1.5">
            {items.map((a) => (
              <li key={a.id} className="flex items-center justify-between rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm dark:border-slate-800 dark:bg-slate-950/40">
                <div className="min-w-0 flex-1">
                  <button onClick={() => view(a.id)} className="block max-w-full truncate text-left font-medium text-brand-600 hover:text-brand-500 dark:text-brand-400 dark:hover:text-brand-300">
                    {a.original_name}
                  </button>
                  <div className="text-xs text-slate-500 dark:text-slate-500">
                    {fmtBytes(a.size_bytes)} · {a.user?.name ?? "System"} · {new Date(a.created_at).toLocaleDateString()}
                  </div>
                </div>
                {(a.user_id === me.id || me.role === "admin") && (
                  <button onClick={() => onDelete(a.id)} className="ml-2 text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">
                    delete
                  </button>
                )}
              </li>
            ))}
          </ul>
        )}
    </Section>
  );
}

function Triggers({ triggers, onRun, lastTriggerType, lastTriggerSent }) {
  const [busy, setBusy] = useState(false);
  const [picked, setPicked] = useState("");
  const [err, setErr]   = useState("");
  const active = triggers.filter((t) => t.is_active);

  async function run() {
    if (!picked) return;
    setBusy(true); setErr("");
    try { await onRun(Number(picked)); setPicked(""); }
    catch (e) { setErr(e.body?.message ?? e.message); }
    finally { setBusy(false); }
  }

  return (
    <Section title="Trigger / automation">
      {lastTriggerSent && (
        <p className="mb-2 text-xs text-slate-500 dark:text-slate-500">
          Last trigger: <span className="text-slate-700 dark:text-slate-300">{lastTriggerType ?? "—"}</span>
          {" · "}{new Date(lastTriggerSent).toLocaleString()}
        </p>
      )}
      {active.length === 0
        ? <p className="text-sm text-slate-500 dark:text-slate-500">No active triggers. Create one in Automations.</p>
        : (
          <div className="flex gap-2">
            <select
              value={picked}
              onChange={(e) => setPicked(e.target.value)}
              className="flex-1 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
            >
              <option value="">Pick a trigger to run…</option>
              {active.map((t) => (
                <option key={t.id} value={t.id}>
                  {t.name} — {t.action} {t.delay_minutes ? `(+${t.delay_minutes}m)` : ""}
                </option>
              ))}
            </select>
            <button
              onClick={run}
              disabled={!picked || busy}
              className="rounded-md bg-press px-4 py-2 text-sm font-medium text-onpress hover:bg-press-over disabled:opacity-50"
            >
              {busy ? "Queuing…" : "Run now"}
            </button>
          </div>
        )}
      {err && <p className="mt-2 text-xs text-rose-600 dark:text-rose-400">{err}</p>}
    </Section>
  );
}

function fmtBytes(n) {
  if (!n) return "0 B";
  const u = ["B", "KB", "MB", "GB"];
  let i = 0, v = Number(n);
  while (v >= 1024 && i < u.length - 1) { v /= 1024; i++; }
  return `${v.toFixed(1)} ${u[i]}`;
}

function ClientMessages({ items, onOpenCompose }) {
  const counts = items.reduce((m, x) => { m[x.channel] = (m[x.channel] ?? 0) + 1; return m; }, {});
  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header className="mb-3 flex items-center justify-between gap-2">
        <div>
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">
            Messages <span className="ml-1 text-xs font-normal text-slate-500 dark:text-slate-500">({items.length})</span>
          </h3>
          <p className="text-xs text-slate-500 dark:text-slate-500">
            Email {counts.email ?? 0} · SMS {counts.sms ?? 0} · WhatsApp {counts.whatsapp ?? 0}
          </p>
        </div>
        <button onClick={onOpenCompose} className="rounded-md bg-press px-3 py-1.5 text-sm font-medium text-onpress hover:bg-press-over">
          ＋ Send message
        </button>
      </header>

      {items.length === 0
        ? <p className="text-sm text-slate-500 dark:text-slate-500">No emails, SMS or WhatsApp sent yet.</p>
        : (
          <ul className="max-h-96 space-y-1.5 overflow-y-auto">
            {items.map((m) => (
              <li
                key={m.id}
                className="flex items-start justify-between gap-3 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm dark:border-slate-800 dark:bg-slate-950/40"
              >
                <div className="min-w-0 flex-1">
                  <div className="flex items-center gap-2">
                    <ChannelTag value={m.channel} />
                    <span className="text-[11px] uppercase tracking-wide text-slate-500 dark:text-slate-500">
                      {m.direction === "in" ? "↓ in" : "↑ out"}
                    </span>
                    <span className="text-[11px] text-slate-500 dark:text-slate-500">by {m.user?.name ?? "System"}</span>
                  </div>
                  <div className="mt-0.5 truncate text-slate-900 dark:text-slate-100" title={m.body ?? m.template}>
                    {m.body ?? (m.template ? `[template: ${m.template}]` : "—")}
                  </div>
                  <div className="text-xs text-slate-500 dark:text-slate-500">
                    {new Date(m.sent_at ?? m.created_at).toLocaleString()}
                    {m.status === "failed" && <span className="ml-2 text-rose-600 dark:text-rose-400">· failed</span>}
                    {m.opened_at && <span className="ml-2 text-emerald-600 dark:text-emerald-400">· opened</span>}
                    {m.clicked_at && <span className="ml-2 text-emerald-600 dark:text-emerald-400">· clicked</span>}
                  </div>
                </div>
              </li>
            ))}
          </ul>
        )}
    </section>
  );
}

function ChannelTag({ value }) {
  const map = {
    email:    "bg-sky-100 text-sky-700 dark:bg-sky-700/30 dark:text-sky-300",
    sms:      "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",
    whatsapp: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
  };
  return <span className={`rounded-full px-2 py-0.5 text-[10px] ${map[value] ?? ""}`}>{value}</span>;
}
