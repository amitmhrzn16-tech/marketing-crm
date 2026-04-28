/**
 * Inserts named placeholders like {{name}} into a controlled textarea/input.
 * Pass the bound textarea's ref as `targetRef` so insertion happens at the
 * cursor position; otherwise it appends to the end.
 */
export const DEFAULT_PLACEHOLDERS = [
  { key: "name",          label: "Name" },
  { key: "first_name",    label: "First name" },
  { key: "email",         label: "Email" },
  { key: "phone",         label: "Phone" },
  { key: "status",        label: "Status" },
  { key: "business_type", label: "Business" },
];

export default function PlaceholderToolbar({
  value = "",
  onChange,
  targetRef,
  placeholders = DEFAULT_PLACEHOLDERS,
  label = "Insert placeholder",
  className = "",
}) {
  function insert(key) {
    const token = `{{${key}}}`;
    const el    = targetRef?.current;

    if (!el || typeof el.selectionStart !== "number") {
      onChange?.((value ?? "") + token);
      return;
    }
    const start = el.selectionStart;
    const end   = el.selectionEnd ?? start;
    const next  = (value ?? "").slice(0, start) + token + (value ?? "").slice(end);
    onChange?.(next);

    requestAnimationFrame(() => {
      el.focus();
      const pos = start + token.length;
      el.setSelectionRange(pos, pos);
    });
  }

  return (
    <div className={`flex flex-wrap items-center gap-1.5 text-[11px] ${className}`}>
      <span className="text-slate-500 dark:text-slate-500">{label}:</span>
      {placeholders.map((p) => (
        <button
          type="button"
          key={p.key}
          onClick={() => insert(p.key)}
          title={`Insert {{${p.key}}}`}
          className="rounded-full border border-slate-300 bg-white px-2 py-0.5 text-slate-700 hover:border-emerald-400 hover:text-emerald-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-emerald-500 dark:hover:text-emerald-300"
        >
          {p.label}
        </button>
      ))}
    </div>
  );
}
