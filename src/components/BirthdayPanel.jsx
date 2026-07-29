import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { useAuth } from "../context/AuthContext.jsx";

/**
 * Dashboard panel: client birthdays today + the next few days, with the
 * promotional SMS (aakashsms) sent straight from here.
 */
export default function BirthdayPanel() {
  const { user } = useAuth();
  const clientsBase = user?.role === "admin" ? "/admin/clients" : "/sales_marketing/clients";

  const [data, setData]       = useState({ today: [], upcoming: [], window_days: 7 });
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");
  const [notice, setNotice]   = useState("");
  const [message, setMessage] = useState("");
  const [editing, setEditing] = useState(false);
  const [busyId, setBusyId]   = useState(null);   // client id, or "all"

  useEffect(() => { load(); /* eslint-disable-next-line */ }, []);

  async function load() {
    setLoading(true);
    try {
      const r = await api.get("/birthdays");
      setData(r);
      setMessage((m) => (m === "" ? (r.default_message ?? "") : m));
      setError("");
    } catch (e) {
      setError(e.body?.message ?? e.message);
    } finally {
      setLoading(false);
    }
  }

  const today    = data.today ?? [];
  const upcoming = data.upcoming ?? [];
  const canSend  = data.can_send && data.provider_ready;

  const pending = useMemo(
    () => today.filter((b) => !b.already_greeted && b.has_mobile),
    [today]
  );

  async function sendOne(row) {
    setBusyId(row.id); setNotice(""); setError("");
    try {
      await api.post(`/birthdays/${row.id}/send`, { message });
      setNotice(`Birthday SMS sent to ${row.name}.`);
      await load();
    } catch (e) {
      setError(e.body?.message ?? e.message);
    } finally {
      setBusyId(null);
    }
  }

  async function sendAll() {
    if (!confirm(`Send the promotional birthday SMS to ${pending.length} client(s)?`)) return;
    setBusyId("all"); setNotice(""); setError("");
    try {
      const r = await api.post("/birthdays/send", { message });
      setNotice(`Sent ${r.sent}, failed ${r.failed}, skipped ${r.skipped}.`);
      if (r.errors?.length) setError(r.errors.join(" "));
      await load();
    } catch (e) {
      setError(e.body?.message ?? e.message);
    } finally {
      setBusyId(null);
    }
  }

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h3 className="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-slate-100">
            <span aria-hidden="true">🎂</span> Birthdays
            {today.length > 0 && (
              <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                {today.length} today
              </span>
            )}
          </h3>
          <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
            Client birthdays today and over the next {data.window_days ?? 7} days · promo SMS via{" "}
            {data.provider === "aakashsms" ? "aakashsms" : (data.provider ?? "—")}
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => setEditing((v) => !v)}
            className="rounded-md border border-slate-200 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-100 dark:border-slate-800 dark:text-slate-200 dark:hover:bg-slate-800"
          >
            {editing ? "Hide message" : "Edit message"}
          </button>
          {canSend && pending.length > 0 && (
            <button
              type="button"
              disabled={busyId !== null}
              onClick={sendAll}
              className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-60"
            >
              {busyId === "all" ? "Sending…" : `Send to all (${pending.length})`}
            </button>
          )}
        </div>
      </div>

      {editing && (
        <div className="mt-4">
          <label className="block">
            <span className="text-[11px] font-medium uppercase tracking-wide text-slate-600 dark:text-slate-400">
              Promotional message
            </span>
            <textarea
              rows={4}
              value={message}
              onChange={(e) => setMessage(e.target.value)}
              className="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/30 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            />
          </label>
          <div className="mt-1 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 dark:text-slate-500">
            <span>
              Placeholders: <code>{"{{first_name}}"}</code> <code>{"{{name}}"}</code>{" "}
              <code>{"{{company}}"}</code> <code>{"{{offer}}"}</code> <code>{"{{offer_code}}"}</code>
            </span>
            <span>{message.length} chars</span>
          </div>
          <button
            type="button"
            onClick={() => setMessage(data.default_message ?? "")}
            className="mt-1 text-[11px] text-emerald-600 hover:text-emerald-500 dark:text-emerald-400"
          >
            Reset to default
          </button>
        </div>
      )}

      {!data.provider_ready && !loading && (
        <p className="mt-4 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-700 dark:bg-amber-500/10 dark:text-amber-300">
          No SMS provider configured — set <code>AAKASHSMS_AUTH_TOKEN</code> to enable sending.
        </p>
      )}
      {notice && <p className="mt-3 text-xs text-emerald-600 dark:text-emerald-400">{notice}</p>}
      {error  && <p className="mt-3 text-xs text-rose-600 dark:text-rose-400">{error}</p>}

      {loading && <p className="mt-4 text-sm text-slate-500 dark:text-slate-500">Loading…</p>}

      {!loading && today.length === 0 && upcoming.length === 0 && (
        <p className="mt-4 text-sm text-slate-500 dark:text-slate-500">
          No birthdays in the next {data.window_days ?? 7} days. Add a birthday on a client to see them here.
        </p>
      )}

      {!loading && today.length > 0 && (
        <ul className="mt-4 space-y-2">
          {today.map((b) => (
            <li
              key={b.id}
              className="flex flex-wrap items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50/60 px-3 py-2 dark:border-emerald-900/60 dark:bg-emerald-500/5"
            >
              <div className="min-w-0 flex-1">
                <Link
                  to={`${clientsBase}/${b.id}`}
                  className="truncate text-sm font-medium text-slate-900 hover:text-emerald-600 dark:text-slate-100 dark:hover:text-emerald-400"
                >
                  {b.name}
                </Link>
                <div className="truncate text-xs text-slate-500 dark:text-slate-400">
                  Today{b.turning ? ` · turning ${b.turning}` : ""} · {b.mobile || "no mobile"}
                  {b.assigned_user ? ` · ${b.assigned_user.name}` : ""}
                </div>
              </div>

              {b.already_greeted ? (
                <span className="rounded-full bg-slate-200 px-2 py-0.5 text-[11px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                  Sent
                </span>
              ) : canSend && b.has_mobile ? (
                <button
                  type="button"
                  disabled={busyId !== null}
                  onClick={() => sendOne(b)}
                  className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-60"
                >
                  {busyId === b.id ? "Sending…" : "Send promo SMS"}
                </button>
              ) : (
                <span className="text-[11px] text-slate-500 dark:text-slate-500">
                  {b.has_mobile ? "No SMS permission" : "No mobile"}
                </span>
              )}
            </li>
          ))}
        </ul>
      )}

      {!loading && upcoming.length > 0 && (
        <>
          <div className="mt-5 text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-500">
            Coming up
          </div>
          <ul className="mt-2 divide-y divide-slate-200 dark:divide-slate-800">
            {upcoming.map((b) => (
              <li key={b.id} className="flex items-center gap-3 py-2">
                <div className="min-w-0 flex-1">
                  <Link
                    to={`${clientsBase}/${b.id}`}
                    className="truncate text-sm text-slate-800 hover:text-emerald-600 dark:text-slate-200 dark:hover:text-emerald-400"
                  >
                    {b.name}
                  </Link>
                  <div className="truncate text-xs text-slate-500 dark:text-slate-500">
                    {b.mobile || "no mobile"}
                    {b.assigned_user ? ` · ${b.assigned_user.name}` : ""}
                  </div>
                </div>
                <div className="whitespace-nowrap text-right text-xs text-slate-500 dark:text-slate-400">
                  <div>{b.birthday_label}</div>
                  <div className="text-[11px]">
                    in {b.days_until} day{b.days_until === 1 ? "" : "s"}
                  </div>
                </div>
              </li>
            ))}
          </ul>
        </>
      )}
    </section>
  );
}
