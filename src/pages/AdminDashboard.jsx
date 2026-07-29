import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { fmtNpr } from "../lib/money";
import { StatusPill } from "./Clients.jsx";
import PriorityPill from "../components/PriorityPill.jsx";
import AddLeadDialog from "../components/AddLeadDialog.jsx";
import AdminScraperDialog from "../components/AdminScraperDialog.jsx";
import { AdminFieldOpsPanel } from "../components/FieldAnalytics.jsx";
import BirthdayPanel from "../components/BirthdayPanel.jsx";

export default function AdminDashboard() {
  const [report, setReport]   = useState({ rows: [], totals: {} });
  const [clients, setClients] = useState([]);
  const [usage, setUsage]     = useState({ rows: [], totals: {} });
  const [expenses, setExpenses] = useState({ by_status: {}, by_category: {}, by_user: [] });
  const [content, setContent]   = useState({ by_status: {}, by_approval: {}, by_user: [] });
  const [loading, setLoading] = useState(true);
  const [addingLead, setAddingLead]     = useState(false);
  const [scraperOpen, setScraperOpen]   = useState(false);

  useEffect(() => {
    (async () => {
      try {
        const [r, cs, us, ex, ct] = await Promise.all([
          api.get("/admin/reports/users").catch(() => ({ rows: [], totals: {} })),
          api.get("/clients?status=Added").catch(() => ({ data: [] })),
          api.get("/messages/usage").catch(() => ({ rows: [], totals: {} })),
          api.get("/expenses/summary").catch(() => ({ by_status: {}, by_category: {}, by_user: [] })),
          api.get("/admin/content/summary").catch(() => ({ by_status: {}, by_approval: {}, by_user: [] })),
        ]);
        setReport(r);
        setClients(cs.data ?? []);
        setUsage(us);
        setExpenses(ex);
        setContent(ct);
      } finally {
        setLoading(false);
      }
    })();
  }, []);

  const totals = report.totals ?? {};
  const now = new Date();
  const monthStart = new Date(now.getFullYear(), now.getMonth(), 1);

  const newThisMonth = clients.filter(
    (c) => c.created_at && new Date(c.created_at) >= monthStart
  ).length;

  const topUsers = [...(report.rows ?? [])]
    .sort((a, b) => (b.revenue_npr ?? 0) - (a.revenue_npr ?? 0))
    .slice(0, 8);

  const recentRetained = [...clients]
    .sort((a, b) => new Date(b.updated_at ?? b.created_at) - new Date(a.updated_at ?? a.created_at))
    .slice(0, 8);

  return (
    <div className="space-y-8 p-4 sm:p-6">
      <header>
        <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">CRM Overview</h2>
        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
          Team performance, retained clients, and pipeline — all values in NPR.
        </p>
      </header>

      {/* KPIs */}
      <section className="grid gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-4">
        <Kpi label="Total revenue" value={fmtNpr(totals.revenue_npr)} loading={loading} accent="emerald" />
        <Kpi label="Clients Added" value={totals.clients_added ?? 0} loading={loading} accent="emerald" />
        <Kpi label="Clients total" value={totals.clients_total ?? 0} loading={loading} />
        <Kpi label="New this month" value={newThisMonth} loading={loading} />
      </section>

      {/* Client birthdays + promotional SMS (aakashsms) */}
      <BirthdayPanel />

      {/* Admin-set monthly target */}
      <TargetProgress totals={totals} loading={loading} />

      {/* Field operations: live duty status + this month's visit analytics */}
      <AdminFieldOpsPanel />

      {/* Message usage per user */}
      <UsagePanel usage={usage} loading={loading} />

      {/* Content (approvals + per-creator) */}
      <ContentPanel content={content} loading={loading} />

      {/* Expenses by user */}
      <ExpensesPanel expenses={expenses} loading={loading} />


      {/* Leaderboard + Recent retained */}
      <div className="grid gap-6 lg:grid-cols-2">
        <Panel
          title="User leaderboard"
          subtitle="Top performers by revenue (Added clients)"
          action={<Link to="/admin/reports" className="text-xs text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">Full report →</Link>}
        >
          {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}
          {!loading && topUsers.length === 0 && (
            <p className="text-sm text-slate-500 dark:text-slate-500">No users or no revenue yet.</p>
          )}
          <ol className="space-y-2">
            {topUsers.map((u, idx) => (
              <li key={u.id} className="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                <Rank n={idx + 1} />
                <div className="min-w-0 flex-1">
                  <div className="truncate text-sm font-medium text-slate-900 dark:text-slate-100">{u.name}</div>
                  <div className="truncate text-xs text-slate-500 dark:text-slate-500">
                    {u.clients_added} added · {u.clients_total} total
                    {u.progress_pct != null && (
                      <span className={"ml-2 " + progressClass(u.progress_pct)}>
                        · {u.progress_pct.toFixed(1)}% of target
                      </span>
                    )}
                  </div>
                </div>
                <div className="whitespace-nowrap text-right">
                  <div className="text-sm font-semibold text-slate-900 dark:text-slate-100">{fmtNpr(u.revenue_npr)}</div>
                </div>
              </li>
            ))}
          </ol>
        </Panel>

        <Panel
          title="Latest retained clients"
          subtitle="Most recently marked Added"
          action={<Link to="/admin/clients" className="text-xs text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">All clients →</Link>}
        >
          {loading && <p className="text-sm text-slate-500 dark:text-slate-500">Loading…</p>}
          {!loading && recentRetained.length === 0 && (
            <p className="text-sm text-slate-500 dark:text-slate-500">No retained clients yet.</p>
          )}
          <ul className="space-y-2">
            {recentRetained.map((c) => {
              const value = Number(c.total_sale_value ?? 0)
                + Number(c.expected_annual_revenue ?? 0)
                + Number(c.projected_sales ?? 0);
              return (
                <li key={c.id}>
                  <Link
                    to={`/admin/clients/${c.id}`}
                    className="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 hover:border-emerald-400 dark:border-slate-800 dark:bg-slate-950/40 dark:hover:border-emerald-500"
                  >
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-2">
                        <span className="truncate text-sm font-medium text-slate-900 dark:text-slate-100">{c.name}</span>
                        <StatusPill value={c.status} />
                        <PriorityPill value={c.priority ?? "Medium"} />
                      </div>
                      <div className="truncate text-xs text-slate-500 dark:text-slate-500">
                        {c.business_type ?? "—"} · assigned to {c.assigned_user?.name ?? "Unassigned"}
                      </div>
                    </div>
                    <div className="whitespace-nowrap text-right">
                      <div className="text-sm font-semibold text-emerald-700 dark:text-emerald-300">{fmtNpr(value)}</div>
                      <div className="text-xs text-slate-500 dark:text-slate-500">
                        {new Date(c.updated_at ?? c.created_at).toLocaleDateString()}
                      </div>
                    </div>
                  </Link>
                </li>
              );
            })}
          </ul>
        </Panel>
      </div>

      {/* Quick actions */}
      <section>
        <h3 className="mb-3 text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-500">
          Quick actions
        </h3>
        <div className="grid gap-4 md:grid-cols-3">
          <TileButton onClick={() => setAddingLead(true)}
            title="+ Add new lead"
            body="Manually add a lead with live duplicate check. Optionally also create as a client. Slack notified." />
          <TileButton onClick={() => setScraperOpen(true)}
            title="Run scraper"
            body="Dispatch an Apify scrape for any platform. New unique leads land in /admin/leads and ping Slack." />
          <TileLink to="/admin/leads"          title="All leads"        body="Browse, filter, and convert leads." />
          <TileLink to="/admin/clients"        title="Clients"          body="B2B onboarding pipeline with KYC." />
          <TileLink to="/admin/users"          title="Users & permissions" body="Add team members, set permissions." />
          <TileLink to="/admin/automations"    title="Automations"      body="Email / WhatsApp / SMS trigger rules." />
          <TileLink to="/admin/email-designer" title="Email Designer"   body="Design transactional email templates." />
          <TileLink to="/admin/reports"        title="User reports"     body="Per-user revenue & target progress." />
          <TileLink to="/admin/retention"      title="Retention report" body="Marketing leads revenue vs. spend." />
        </div>
      </section>

      {addingLead && (
        <AddLeadDialog
          onClose={() => setAddingLead(false)}
          onCreated={() => setAddingLead(false)}
        />
      )}
      {scraperOpen && (
        <AdminScraperDialog onClose={() => setScraperOpen(false)} />
      )}
    </div>
  );
}

function TileButton({ onClick, title, body }) {
  return (
    <button
      onClick={onClick}
      className="block w-full rounded-xl border border-emerald-300 bg-emerald-50 p-5 text-left shadow-card transition-colors hover:border-emerald-500 dark:border-emerald-700/40 dark:bg-emerald-900/20 dark:shadow-cardDk dark:hover:border-emerald-500"
    >
      <div className="font-medium text-emerald-700 dark:text-emerald-300">{title}</div>
      <div className="mt-1 text-sm text-slate-600 dark:text-slate-400">{body}</div>
    </button>
  );
}

function ContentPanel({ content, loading }) {
  const byApproval = content.by_approval ?? {};
  const byStatus   = content.by_status   ?? {};
  const byUser     = content.by_user     ?? [];
  const pending    = byApproval.pending?.total ?? 0;
  const approved   = byApproval.approved?.total ?? 0;
  const rejected   = byApproval.rejected?.total ?? 0;
  const published  = byStatus.published?.total ?? 0;

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header className="mb-3 flex flex-wrap items-baseline justify-between gap-3">
        <div>
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Content</h3>
          <p className="text-xs text-slate-500 dark:text-slate-500">Posts created by creators, awaiting review or live.</p>
        </div>
        <div className="flex flex-wrap gap-3 text-xs text-slate-500 dark:text-slate-400">
          <span>Pending <strong className="text-amber-600 dark:text-amber-400">{pending}</strong></span>
          <span>Approved <strong className="text-emerald-700 dark:text-emerald-300">{approved}</strong></span>
          <span>Rejected <strong className="text-rose-600 dark:text-rose-400">{rejected}</strong></span>
          <span>Published <strong className="text-slate-900 dark:text-slate-100">{published}</strong></span>
          <Link to="/admin/content" className="text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">Open content review →</Link>
        </div>
      </header>

      <div className="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <th className="px-3 py-2 text-left font-medium">Creator</th>
              <th className="px-3 py-2 text-right font-medium">Total</th>
              <th className="px-3 py-2 text-right font-medium">Pending</th>
              <th className="px-3 py-2 text-right font-medium">Approved</th>
              <th className="px-3 py-2 text-right font-medium">Published</th>
              <th className="px-3 py-2 text-right font-medium">Reach</th>
            </tr>
          </thead>
          <tbody>
            {loading && <tr><td colSpan={6} className="px-3 py-4 text-center text-xs text-slate-500 dark:text-slate-500">Loading…</td></tr>}
            {!loading && byUser.length === 0 && (
              <tr><td colSpan={6} className="px-3 py-4 text-center text-xs text-slate-500 dark:text-slate-500">No creator activity yet.</td></tr>
            )}
            {byUser.map((u) => (
              <tr key={u.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <td className="px-3 py-2 font-medium text-slate-900 dark:text-slate-100">{u.name}</td>
                <td className="px-3 py-2 text-right tabular-nums">{u.total}</td>
                <td className="px-3 py-2 text-right tabular-nums text-amber-600 dark:text-amber-400">{u.pending}</td>
                <td className="px-3 py-2 text-right tabular-nums text-emerald-700 dark:text-emerald-300">{u.approved}</td>
                <td className="px-3 py-2 text-right tabular-nums">{u.published}</td>
                <td className="px-3 py-2 text-right tabular-nums">{Number(u.reach ?? 0).toLocaleString()}</td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      </div>
    </section>
  );
}

function ExpensesPanel({ expenses, loading }) {
  const byStatus   = expenses.by_status   ?? {};
  const byCategory = expenses.by_category ?? {};
  const byUser     = expenses.by_user     ?? [];
  const pending  = byStatus.pending  ?? { total: 0, rows: 0 };
  const approved = byStatus.approved ?? { total: 0, rows: 0 };
  const categories = Object.entries(byCategory);

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header className="mb-3 flex flex-wrap items-baseline justify-between gap-3">
        <div>
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Expenses by user</h3>
          <p className="text-xs text-slate-500 dark:text-slate-500">
            Approved expenses per team member (SMS auto-charge + manual approvals).
          </p>
        </div>
        <div className="flex gap-4 text-xs text-slate-500 dark:text-slate-400">
          <span>Pending <strong className="text-amber-600 dark:text-amber-400">{fmtNpr(pending.total)}</strong> ({pending.rows})</span>
          <span>Approved <strong className="text-emerald-700 dark:text-emerald-300">{fmtNpr(approved.total)}</strong> ({approved.rows})</span>
          <Link to="/admin/expenses" className="text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">Full expenses →</Link>
        </div>
      </header>

      <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        {/* Per-user table */}
        <div className="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
          <div className="table-scroll">
          <table className="w-full text-sm">
            <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
              <tr>
                <th className="px-3 py-2 text-left font-medium">User</th>
                <th className="px-3 py-2 text-right font-medium">Entries</th>
                <th className="px-3 py-2 text-right font-medium">Approved total</th>
              </tr>
            </thead>
            <tbody>
              {loading && <tr><td colSpan={3} className="px-3 py-4 text-center text-xs text-slate-500 dark:text-slate-500">Loading…</td></tr>}
              {!loading && byUser.length === 0 && (
                <tr><td colSpan={3} className="px-3 py-4 text-center text-xs text-slate-500 dark:text-slate-500">No approved expenses yet.</td></tr>
              )}
              {byUser.map((u) => (
                <tr key={u.id} className="border-t border-slate-200 dark:border-slate-800/50">
                  <td className="px-3 py-2 font-medium text-slate-900 dark:text-slate-100">{u.name}</td>
                  <td className="px-3 py-2 text-right tabular-nums text-slate-600 dark:text-slate-400">{u.qty ?? u.rows ?? 0}</td>
                  <td className="px-3 py-2 text-right tabular-nums font-medium text-slate-900 dark:text-slate-100">{fmtNpr(u.total)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          </div>
        </div>

        {/* Approved by category */}
        <div className="rounded-lg border border-slate-200 p-3 dark:border-slate-800">
          <div className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-400">Approved by category</div>
          {categories.length === 0 && <p className="text-sm text-slate-500 dark:text-slate-500">No approved spend yet.</p>}
          <div className="space-y-1.5">
            {categories.map(([cat, info]) => (
              <div key={cat} className="flex items-center justify-between rounded-md bg-slate-50 px-3 py-1.5 text-sm dark:bg-slate-950/40">
                <span className="capitalize text-slate-700 dark:text-slate-300">{cat}</span>
                <span className="font-medium text-slate-900 dark:text-slate-100">{fmtNpr(info.total)}</span>
              </div>
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}

function UsagePanel({ usage, loading }) {
  const rows   = usage.rows ?? [];
  const totals = usage.totals ?? {};

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header className="mb-3 flex items-baseline justify-between gap-3">
        <div>
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Messaging usage by user</h3>
          <p className="text-xs text-slate-500 dark:text-slate-500">Count of successful sends per channel. Failures tracked separately.</p>
        </div>
        <div className="flex gap-4 text-xs text-slate-500 dark:text-slate-400">
          <span>Email <strong className="text-slate-900 dark:text-slate-100">{totals.email_sent ?? 0}</strong></span>
          <span>SMS <strong className="text-slate-900 dark:text-slate-100">{totals.sms_sent ?? 0}</strong></span>
          <span>WhatsApp <strong className="text-slate-900 dark:text-slate-100">{totals.whatsapp_sent ?? 0}</strong></span>
          <span className="text-rose-600 dark:text-rose-400">Failed {totals.failed ?? 0}</span>
        </div>
      </header>

      <div className="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
        <div className="table-scroll">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950/60 dark:text-slate-400">
            <tr>
              <th className="px-3 py-2 text-left font-medium">User</th>
              <th className="px-3 py-2 text-right font-medium">Email</th>
              <th className="px-3 py-2 text-right font-medium">SMS</th>
              <th className="px-3 py-2 text-right font-medium">WhatsApp</th>
              <th className="px-3 py-2 text-right font-medium">Failed</th>
            </tr>
          </thead>
          <tbody>
            {loading && <tr><td colSpan={5} className="px-3 py-4 text-center text-xs text-slate-500 dark:text-slate-500">Loading…</td></tr>}
            {!loading && rows.length === 0 && (
              <tr><td colSpan={5} className="px-3 py-4 text-center text-xs text-slate-500 dark:text-slate-500">No users.</td></tr>
            )}
            {rows.map((u) => (
              <tr key={u.id} className="border-t border-slate-200 dark:border-slate-800/50">
                <td className="px-3 py-2">
                  <div className="font-medium text-slate-900 dark:text-slate-100">{u.name}</div>
                  <div className="text-xs text-slate-500 dark:text-slate-500">{u.email}</div>
                </td>
                <td className="px-3 py-2 text-right tabular-nums">{u.email_sent}</td>
                <td className="px-3 py-2 text-right tabular-nums">{u.sms_sent}</td>
                <td className="px-3 py-2 text-right tabular-nums">{u.whatsapp_sent}</td>
                <td className="px-3 py-2 text-right tabular-nums text-rose-600 dark:text-rose-400">{u.failed}</td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      </div>
    </section>
  );
}

function TargetProgress({ totals, loading }) {
  const target  = Number(totals.monthly_target ?? 0);
  const revenue = Number(totals.revenue_npr ?? 0);
  const pct     = target > 0 ? (revenue / target) * 100 : null;
  const clamped = pct == null ? 0 : Math.max(0, Math.min(100, pct));
  const bar =
    pct == null  ? "bg-slate-400" :
    pct >= 100   ? "bg-emerald-500" :
    pct >= 60    ? "bg-amber-500" :
                   "bg-rose-500";

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header className="mb-3 flex items-baseline justify-between gap-3">
        <div>
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">Admin-set monthly target</h3>
          <p className="text-xs text-slate-500 dark:text-slate-500">
            Sum of per-user <code>monthly_target</code> vs. revenue from Added clients.
          </p>
        </div>
        <div className="text-right">
          <div className="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-500">Target</div>
          <div className="text-sm font-semibold text-slate-900 dark:text-slate-100">{fmtNpr(target)}</div>
        </div>
      </header>

      <div className="mb-2 flex items-baseline justify-between text-xs">
        <span className="text-slate-600 dark:text-slate-400">
          Revenue: <span className="font-medium text-slate-900 dark:text-slate-100">{fmtNpr(revenue)}</span>
        </span>
        <span className={
          pct == null ? "text-slate-500 dark:text-slate-500" :
          pct >= 100  ? "text-emerald-600 dark:text-emerald-400" :
          pct >= 60   ? "text-amber-600 dark:text-amber-400" :
                        "text-rose-600 dark:text-rose-400"
        }>
          {pct == null ? "No target set" : `${pct.toFixed(1)}% of target`}
        </span>
      </div>

      <div className="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
        <div className={`h-full rounded-full transition-all ${bar}`} style={{ width: `${clamped}%` }} />
      </div>

      {loading && <p className="mt-2 text-xs text-slate-500 dark:text-slate-500">Loading…</p>}
      {!loading && pct == null && (
        <p className="mt-2 text-xs text-slate-500 dark:text-slate-500">
          No targets set yet. Open <span className="font-medium">Users</span> → edit a user → set a <code>monthly_target</code> to track progress here.
        </p>
      )}
    </section>
  );
}

function Rank({ n }) {
  const base = "grid h-7 w-7 place-items-center rounded-full text-xs font-bold";
  if (n === 1) return <span className={`${base} bg-yellow-100 text-yellow-700 dark:bg-yellow-600/20 dark:text-yellow-300`}>1</span>;
  if (n === 2) return <span className={`${base} bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200`}>2</span>;
  if (n === 3) return <span className={`${base} bg-amber-100 text-amber-700 dark:bg-amber-700/30 dark:text-amber-300`}>3</span>;
  return <span className={`${base} bg-slate-100 text-slate-500 dark:bg-slate-900 dark:text-slate-400`}>{n}</span>;
}

function progressClass(pct) {
  if (pct >= 100) return "text-emerald-600 dark:text-emerald-400";
  if (pct >= 60)  return "text-amber-600 dark:text-amber-400";
  return "text-rose-600 dark:text-rose-400";
}

function Kpi({ label, value, loading, accent }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
    accent === "rose"    ? "text-rose-600 dark:text-rose-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={`mt-1 text-2xl font-semibold ${color}`}>
        {loading ? <span className="inline-block h-6 w-24 animate-pulse rounded bg-slate-200 dark:bg-slate-800" /> : value}
      </div>
    </div>
  );
}

function Panel({ title, subtitle, action, children }) {
  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <header className="mb-3 flex items-start justify-between gap-2">
        <div>
          <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">{title}</h3>
          {subtitle && <p className="text-xs text-slate-500 dark:text-slate-500">{subtitle}</p>}
        </div>
        {action}
      </header>
      {children}
    </section>
  );
}

function TileLink({ to, title, body }) {
  return (
    <Link
      to={to}
      className="block rounded-xl border border-slate-200 bg-white p-5 shadow-card transition-colors hover:border-emerald-400 dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk dark:hover:border-emerald-600"
    >
      <div className="font-medium text-slate-900 dark:text-slate-100">{title}</div>
      <div className="mt-1 text-sm text-slate-600 dark:text-slate-400">{body}</div>
    </Link>
  );
}
