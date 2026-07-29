import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api } from "../lib/api";
import { MyFieldPanel } from "../components/FieldAnalytics.jsx";
import BirthdayPanel from "../components/BirthdayPanel.jsx";

export default function SalesDashboard() {
  const [stats, setStats] = useState({ total: 0, byStatus: {} });

  useEffect(() => {
    api.get("/leads?").then((r) => {
      const rows = r.data ?? [];
      const byStatus = {};
      for (const l of rows) byStatus[l.status] = (byStatus[l.status] ?? 0) + 1;
      setStats({ total: r.total ?? rows.length, byStatus });
    }).catch(() => {});
  }, []);

  return (
    <div className="space-y-8 p-4 sm:p-6">
      <header>
        <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Pipeline overview</h2>
        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
          Lead pipeline, scraping, and WhatsApp/Email outreach.
        </p>
      </header>

      <section className="grid gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-4">
        <Kpi label="Leads (page)" value={stats.total} />
        <Kpi label="Qualified"    value={stats.byStatus.qualified ?? 0} />
        <Kpi label="Converted"    value={stats.byStatus.converted ?? 0} accent="emerald" />
        <Kpi label="Lost"         value={stats.byStatus.lost ?? 0}      accent="rose" />
      </section>

      {/* Client birthdays + promotional SMS (aakashsms) */}
      <BirthdayPanel />

      {/* Own field-work analytics (this month) */}
      <MyFieldPanel />

      <section>
        <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-500">
          Quick actions
        </h3>
        <div className="grid gap-4 md:grid-cols-3">
          <TileLink to="/sales_marketing/leads"       title="Leads"             body="Pipeline, profiles, WhatsApp quick-chat." />
          <TileLink to="/sales_marketing/scraper"     title="OpenClaw Scraper"  body="Trigger keyword scrapes." />
          <TileLink to="/sales_marketing/automations" title="Automations"       body="Brevo-style event → action → delay." />
        </div>
      </section>
    </div>
  );
}

function Kpi({ label, value, accent }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
    accent === "rose"    ? "text-rose-600 dark:text-rose-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">
        {label}
      </div>
      <div className={`mt-1 text-2xl font-semibold ${color}`}>{value}</div>
    </div>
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
