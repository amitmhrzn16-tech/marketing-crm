import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";

const CHANNELS = [
  { value: "",         label: "All channels" },
  { value: "whatsapp", label: "WhatsApp" },
  { value: "email",    label: "Email" },
  { value: "sms",      label: "SMS" },
];

const STATUSES = ["", "queued", "sent", "failed", "received"];

export default function MessagesPage() {
  const [rows, setRows]       = useState([]);
  const [filters, setFilters] = useState({ channel: "", status: "", direction: "", q: "" });
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState("");

  useEffect(() => {
    const id = setTimeout(load, 200);
    return () => clearTimeout(id);
    // eslint-disable-next-line
  }, [filters]);

  async function load() {
    setLoading(true); setError("");
    try {
      const p = new URLSearchParams();
      Object.entries(filters).forEach(([k, v]) => { if (v) p.set(k, v); });
      const r = await api.get(`/messages?${p}`);
      setRows(r.data ?? []);
    } catch (e) { setError(e.message); }
    finally     { setLoading(false); }
  }

  return (
    <div className="space-y-4 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Messages</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            Unified log of outgoing & incoming WhatsApp, email, and SMS.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <input
            value={filters.q}
            onChange={(e) => setFilters({ ...filters, q: e.target.value })}
            placeholder="Search body or recipient"
            className="w-60 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          />
          <select
            value={filters.channel}
            onChange={(e) => setFilters({ ...filters, channel: e.target.value })}
            className={selectCls}
          >
            {CHANNELS.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
          </select>
          <select
            value={filters.direction}
            onChange={(e) => setFilters({ ...filters, direction: e.target.value })}
            className={selectCls}
          >
            <option value="">Any direction</option>
            <option value="out">Outgoing</option>
            <option value="in">Incoming</option>
          </select>
          <select
            value={filters.status}
            onChange={(e) => setFilters({ ...filters, status: e.target.value })}
            className={selectCls}
          >
            {STATUSES.map((s) => <option key={s} value={s}>{s || "Any status"}</option>)}
          </select>
        </div>
      </header>

      {error   && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}
      {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <Th>When</Th><Th>Channel</Th><Th>Dir.</Th><Th>Lead</Th><Th>To</Th><Th>Body / template</Th><Th>Status</Th>
            </tr>
          </thead>
          <tbody>
            {rows.map((m) => (
              <tr key={m.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <Td className="whitespace-nowrap text-slate-600 dark:text-slate-400">
                  {new Date(m.created_at).toLocaleString()}
                </Td>
                <Td><ChannelPill value={m.channel} /></Td>
                <Td><DirPill value={m.direction} /></Td>
                <Td>
                  {m.lead ? (
                    <Link to={`/admin/leads/${m.lead.id}`} className="text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">
                      {m.lead.name}
                    </Link>
                  ) : "—"}
                </Td>
                <Td className="text-slate-600 dark:text-slate-400">{m.to_addr ?? "—"}</Td>
                <Td className="max-w-[340px] truncate text-slate-900 dark:text-slate-100" title={m.body ?? m.template}>
                  {m.body ?? (m.template ? `[template: ${m.template}]` : "—")}
                </Td>
                <Td><StatusPill value={m.status} error={m.error} /></Td>
              </tr>
            ))}
            {rows.length === 0 && !loading && (
              <tr><td colSpan={7} className="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-500">No messages yet.</td></tr>
            )}
          </tbody>
        </table>
        </div>
      </div>
    </div>
  );
}

const selectCls =
  "rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 " +
  "dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100";

function Th({ children }) { return <th className="px-4 py-2 text-left font-medium">{children}</th>; }
function Td({ children, className = "" }) { return <td className={`px-4 py-3 align-top ${className}`}>{children}</td>; }

function ChannelPill({ value }) {
  const map = {
    whatsapp: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    email:    "bg-sky-100 text-sky-700 dark:bg-sky-700/30 dark:text-sky-300",
    sms:      "bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300",
  };
  return <span className={`rounded-full px-2 py-0.5 text-xs ${map[value] ?? ""}`}>{value}</span>;
}

function DirPill({ value }) {
  return (
    <span className={`text-xs ${value === "in" ? "text-sky-700 dark:text-sky-300" : "text-slate-500 dark:text-slate-400"}`}>
      {value === "in" ? "↓ in" : "↑ out"}
    </span>
  );
}

function StatusPill({ value, error }) {
  const map = {
    queued:   "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300",
    sent:     "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
    failed:   "bg-rose-100 text-rose-700 dark:bg-rose-800/40 dark:text-rose-300",
    received: "bg-emerald-100 text-emerald-700 dark:bg-emerald-700/30 dark:text-emerald-300",
  };
  return (
    <span className={`rounded-full px-2 py-0.5 text-xs ${map[value] ?? ""}`} title={error ?? ""}>
      {value}
    </span>
  );
}
