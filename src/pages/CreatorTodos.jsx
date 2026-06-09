import { useEffect, useState } from "react";
import { api } from "../lib/api";

export default function CreatorTodos() {
  const [date, setDate]   = useState(() => new Date().toISOString().slice(0, 10));
  const [todos, setTodos] = useState([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    setLoading(true);
    api.get(`/content/todos?date=${date}`)
      .then((r) => setTodos(r.todos))
      .catch(() => setTodos([]))
      .finally(() => setLoading(false));
  }, [date]);

  async function toggle(id) {
    const updated = await api.post(`/content/todos/${id}/toggle`);
    setTodos((prev) => prev.map((t) => (t.id === id ? updated : t)));
  }

  const done      = todos.filter((t) => t.is_done).length;
  const remaining = todos.length - done;

  return (
    <div className="space-y-6 p-4 sm:p-6">
      <header className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Daily todos</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            {done} done · {remaining} remaining
          </p>
        </div>
        <label className="text-xs">
          <span className="mr-2 uppercase tracking-wide text-slate-500 dark:text-slate-500">Date</span>
          <input
            type="date" value={date} onChange={(e) => setDate(e.target.value)}
            className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
          />
        </label>
      </header>

      <div className="rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        {loading && <div className="p-6 text-sm text-slate-500 dark:text-slate-500">Loading…</div>}
        {!loading && todos.length === 0 && (
          <div className="p-6 text-sm text-slate-500 dark:text-slate-500">No todos for this date.</div>
        )}
        <ul className="divide-y divide-slate-200 dark:divide-slate-800">
          {todos.map((t) => (
            <li key={t.id} className="flex items-start gap-3 px-5 py-3">
              <input
                type="checkbox"
                checked={!!t.is_done}
                onChange={() => toggle(t.id)}
                className="mt-1 accent-emerald-600"
              />
              <div className={t.is_done
                ? "text-sm text-slate-400 line-through dark:text-slate-500"
                : "text-sm text-slate-900 dark:text-slate-100"}>
                <div className="font-medium">{t.title}</div>
                {t.description && (
                  <div className="text-xs text-slate-500 dark:text-slate-400">{t.description}</div>
                )}
              </div>
            </li>
          ))}
        </ul>
      </div>
    </div>
  );
}
