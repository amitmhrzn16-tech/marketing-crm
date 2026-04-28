import { useEffect, useRef, useState } from "react";
import { api } from "../lib/api";

export default function EmailDesigner() {
  const [list, setList]     = useState([]);
  const [active, setActive] = useState(null);
  const [stats, setStats]   = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError]   = useState("");

  useEffect(() => { load(); }, []);

  async function load() {
    setLoading(true); setError("");
    try { setList(await api.get("/admin/email-templates")); }
    catch (e) { setError(e.message); }
    finally   { setLoading(false); }
  }

  async function openTemplate(t) {
    const full = await api.get(`/admin/email-templates/${t.id}`).catch(() => t);
    setActive(full);
    const s = await api.get(`/admin/email-templates/${t.id}/stats`).catch(() => null);
    setStats(s);
  }

  function newTemplate() {
    setActive({
      id: null, name: "", subject: "",
      body_html: welcomeHtml(),
      is_active: true, attachments: [],
    });
    setStats(null);
  }

  async function save() {
    try {
      const body = {
        name: active.name, subject: active.subject,
        body_html: active.body_html, is_active: active.is_active,
      };
      const saved = active.id
        ? await api.patch(`/admin/email-templates/${active.id}`, body)
        : await api.post("/admin/email-templates", body);
      const full = await api.get(`/admin/email-templates/${saved.id}`);
      setActive(full);
      load();
    } catch (e) {
      setError(e.body?.errors ? Object.values(e.body.errors).flat().join(" ") : (e.body?.message ?? e.message));
    }
  }

  async function remove(t) {
    if (!confirm(`Delete "${t.name}"?`)) return;
    await api.del(`/admin/email-templates/${t.id}`);
    setActive(null); setStats(null);
    load();
  }

  async function uploadAtt(file) {
    if (!active?.id) { setError("Save the template first, then upload attachments."); return; }
    const fd = new FormData();
    fd.append("file", file);
    const token = localStorage.getItem("crm_token");
    const res = await fetch(`/api/admin/email-templates/${active.id}/attachments`, {
      method: "POST",
      headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
      body: fd,
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.message ?? "Upload failed");
    setActive((a) => ({ ...a, attachments: [data, ...(a.attachments ?? [])] }));
  }

  async function deleteAtt(attId) {
    await api.del(`/admin/email-templates/${active.id}/attachments/${attId}`);
    setActive((a) => ({ ...a, attachments: (a.attachments ?? []).filter((x) => x.id !== attId) }));
  }

  return (
    <div className="flex h-[calc(100vh-3.5rem)]">
      {/* Template list */}
      <aside className="flex w-72 shrink-0 flex-col border-r border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900/40">
        <div className="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
          <h3 className="text-sm font-semibold text-slate-900 dark:text-slate-100">Templates</h3>
          <button onClick={newTemplate} className="rounded-md bg-emerald-600 px-3 py-1 text-xs font-medium text-white hover:bg-emerald-500">+ New</button>
        </div>
        <div className="flex-1 overflow-y-auto">
          {loading && <p className="p-4 text-sm text-slate-500 dark:text-slate-500">Loading…</p>}
          {!loading && list.length === 0 && (
            <p className="p-4 text-sm text-slate-500 dark:text-slate-500">No templates yet.</p>
          )}
          {list.map((t) => {
            const on = active?.id === t.id;
            return (
              <button
                key={t.id}
                onClick={() => openTemplate(t)}
                className={
                  "flex w-full flex-col items-start border-b border-slate-100 px-4 py-3 text-left transition-colors dark:border-slate-800/60 " +
                  (on ? "bg-emerald-50 dark:bg-emerald-950/30" : "hover:bg-slate-50 dark:hover:bg-slate-900")
                }
              >
                <span className="text-sm font-medium text-slate-900 dark:text-slate-100">{t.name}</span>
                <span className="truncate text-xs text-slate-500 dark:text-slate-500">{t.subject}</span>
                <span className={"mt-1 text-[10px] " + (t.is_active ? "text-emerald-600 dark:text-emerald-400" : "text-slate-500 dark:text-slate-500")}>
                  {t.is_active ? "● active" : "○ disabled"}
                </span>
              </button>
            );
          })}
        </div>
      </aside>

      <section className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
          <div>
            <h2 className="text-base font-semibold text-slate-900 dark:text-slate-100">
              {active ? (active.id ? "Edit template" : "New template") : "Email Designer"}
            </h2>
            <p className="text-xs text-slate-500 dark:text-slate-500">
              Insert blocks, format text, add variables and attachments. Live preview on the right.
            </p>
          </div>
          {active && (
            <div className="flex gap-2">
              {active.id && (
                <button onClick={() => remove(active)} className="rounded-md bg-rose-600 px-3 py-1.5 text-sm text-white hover:bg-rose-500">Delete</button>
              )}
              <button onClick={save} className="rounded-md bg-emerald-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-emerald-500">
                {active.id ? "Save changes" : "Create template"}
              </button>
            </div>
          )}
        </header>

        {error && <p className="px-5 py-2 text-sm text-rose-600 dark:text-rose-400">{error}</p>}

        {!active ? (
          <div className="grid flex-1 place-items-center text-sm text-slate-500 dark:text-slate-500">
            Pick a template from the left, or click "+ New" to start.
          </div>
        ) : (
          <div className="grid flex-1 gap-0 overflow-hidden lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            <Editor
              active={active}
              setActive={setActive}
              onRequestAttach={uploadAtt}
            />
            <RightRail
              active={active}
              stats={stats}
              onUpload={uploadAtt}
              onDeleteAtt={deleteAtt}
            />
          </div>
        )}
      </section>
    </div>
  );
}

/* ------------------------------------------------------------- */
/* Rich editor with block-insert + formatting toolbar.           */
/* Uses contentEditable; emits HTML back into active.body_html.  */
/* ------------------------------------------------------------- */

const VARIABLES = ["name", "first_name", "company", "email", "mobile", "assignee", "status"];

function Editor({ active, setActive, onRequestAttach }) {
  const editorRef    = useRef(null);
  const imgFileRef   = useRef(null);
  const [uploading, setUploading] = useState(false);
  const [uploadErr, setUploadErr] = useState("");

  // Keep editor DOM in sync when we switch templates or insert programmatically.
  useEffect(() => {
    if (editorRef.current && editorRef.current.innerHTML !== (active.body_html || "")) {
      editorRef.current.innerHTML = active.body_html || "";
    }
  }, [active.id]); // only on template switch, not on every keystroke

  function commit() {
    if (!editorRef.current) return;
    setActive((a) => ({ ...a, body_html: editorRef.current.innerHTML }));
  }

  function exec(cmd, value = null) {
    editorRef.current?.focus();
    document.execCommand(cmd, false, value);
    commit();
  }

  function insertAtCursor(html) {
    editorRef.current?.focus();
    const sel = window.getSelection();
    if (!sel?.rangeCount) {
      editorRef.current.innerHTML += html;
    } else {
      const range = sel.getRangeAt(0);
      const frag = range.createContextualFragment(html);
      range.deleteContents();
      range.insertNode(frag);
      // move caret to end of inserted
      sel.collapseToEnd();
    }
    commit();
  }

  function insertBlock(kind) {
    insertAtCursor(blockHtml(kind));
  }

  function insertVariable(v) {
    insertAtCursor(`{{${v}}}`);
  }

  function insertLink() {
    const url = prompt("Link URL:", "https://");
    if (!url) return;
    exec("createLink", url);
  }

  function insertImageUrl() {
    const url = prompt("Image URL:", "https://");
    if (!url) return;
    insertAtCursor(`<img src="${url}" alt="" style="max-width:100%;border-radius:8px;" />`);
  }

  async function uploadImage(file) {
    setUploading(true); setUploadErr("");
    try {
      const fd = new FormData();
      fd.append("file", file);
      const token = localStorage.getItem("crm_token");
      const res = await fetch("/api/admin/email-assets", {
        method: "POST",
        headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
        body: fd,
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.message ?? "Upload failed");
      insertAtCursor(`<img src="${data.url}" alt="" style="max-width:100%;border-radius:8px;" />`);
    } catch (e) {
      setUploadErr(e.message);
    } finally {
      setUploading(false);
    }
  }

  function pickImageFile() { imgFileRef.current?.click(); }
  function onImagePicked(e) {
    const f = e.target.files?.[0];
    if (!f) return;
    uploadImage(f);
    e.target.value = "";
  }

  function setColor(c) { exec("foreColor", c); }
  function setBg(c)    { exec("hiliteColor", c); }

  return (
    <div className="flex min-w-0 flex-col border-r border-slate-200 dark:border-slate-800">
      {/* Metadata */}
      <div className="grid gap-2 border-b border-slate-200 p-3 dark:border-slate-800">
        <input
          placeholder="Template name (e.g. welcome_client)"
          value={active.name}
          onChange={(e) => setActive({ ...active, name: e.target.value })}
          className={inputCls}
        />
        <input
          placeholder="Subject (merge vars OK — e.g. Welcome, {{name}}!)"
          value={active.subject}
          onChange={(e) => setActive({ ...active, subject: e.target.value })}
          className={inputCls}
        />
        <label className="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
          <input
            type="checkbox"
            checked={!!active.is_active}
            onChange={(e) => setActive({ ...active, is_active: e.target.checked })}
            className="accent-emerald-600"
          />
          Active
        </label>
      </div>

      {/* Toolbar */}
      <div className="flex flex-wrap items-center gap-1 border-b border-slate-200 bg-slate-50 p-2 text-xs dark:border-slate-800 dark:bg-slate-950/40">
        <ToolbarGroup>
          <Btn onClick={() => exec("formatBlock", "H1")} title="Heading 1">H1</Btn>
          <Btn onClick={() => exec("formatBlock", "H2")} title="Heading 2">H2</Btn>
          <Btn onClick={() => exec("formatBlock", "H3")} title="Heading 3">H3</Btn>
          <Btn onClick={() => exec("formatBlock", "P")}  title="Paragraph">¶</Btn>
        </ToolbarGroup>
        <ToolbarGroup>
          <Btn onClick={() => exec("bold")}      title="Bold"><strong>B</strong></Btn>
          <Btn onClick={() => exec("italic")}    title="Italic"><em>I</em></Btn>
          <Btn onClick={() => exec("underline")} title="Underline"><u>U</u></Btn>
          <Btn onClick={() => exec("strikeThrough")} title="Strike"><s>S</s></Btn>
        </ToolbarGroup>
        <ToolbarGroup>
          <Btn onClick={() => exec("justifyLeft")}   title="Align left">⯇</Btn>
          <Btn onClick={() => exec("justifyCenter")} title="Center">≡</Btn>
          <Btn onClick={() => exec("justifyRight")}  title="Align right">⯈</Btn>
        </ToolbarGroup>
        <ToolbarGroup>
          <Btn onClick={() => exec("insertUnorderedList")} title="Bulleted list">• list</Btn>
          <Btn onClick={() => exec("insertOrderedList")}   title="Numbered list">1. list</Btn>
        </ToolbarGroup>
        <ToolbarGroup>
          <Btn onClick={insertLink} title="Insert link">🔗 Link</Btn>
          <Dropdown label={uploading ? "Uploading…" : "🖼 Image"}>
            <DropdownItem onClick={pickImageFile}>Upload image file…</DropdownItem>
            <DropdownItem onClick={insertImageUrl}>Insert from URL…</DropdownItem>
          </Dropdown>
          <AttachBtn
            disabled={!active.id}
            onPick={(file) => onRequestAttach(file).catch((e) => setUploadErr(e.message))}
            hint={active.id ? "" : "Save template first"}
          />
          <input
            ref={imgFileRef}
            type="file"
            accept="image/png,image/jpeg,image/webp,image/gif"
            hidden
            onChange={onImagePicked}
          />
        </ToolbarGroup>
        <ToolbarGroup>
          <ColorSwatch onPick={setColor} label="Text" />
          <ColorSwatch onPick={setBg} label="BG" bg />
        </ToolbarGroup>

        <div className="ml-auto flex items-center gap-1">
          <Dropdown label="+ Block">
            {[
              ["heading", "Heading"],
              ["paragraph", "Paragraph"],
              ["button", "Button"],
              ["image", "Image"],
              ["divider", "Divider"],
              ["two-col", "Two-column"],
              ["hero", "Hero banner"],
              ["footer", "Footer"],
            ].map(([k, l]) => (
              <DropdownItem key={k} onClick={() => insertBlock(k)}>{l}</DropdownItem>
            ))}
          </Dropdown>
          <Dropdown label="+ Variable">
            {VARIABLES.map((v) => (
              <DropdownItem key={v} onClick={() => insertVariable(v)}>{`{{${v}}}`}</DropdownItem>
            ))}
          </Dropdown>
        </div>
      </div>

      {uploadErr && (
        <p className="border-b border-rose-200 bg-rose-50 px-3 py-1 text-xs text-rose-700 dark:border-rose-900/40 dark:bg-rose-900/20 dark:text-rose-300">
          {uploadErr}
        </p>
      )}

      {/* Editor canvas */}
      <div
        ref={editorRef}
        contentEditable
        suppressContentEditableWarning
        onInput={commit}
        onBlur={commit}
        className="flex-1 overflow-y-auto bg-white p-6 text-sm text-slate-900 outline-none dark:bg-slate-950 dark:text-slate-100 [&_h1]:text-2xl [&_h1]:font-bold [&_h2]:text-xl [&_h2]:font-semibold [&_h3]:text-lg [&_h3]:font-semibold [&_p]:my-2 [&_ul]:my-2 [&_ul]:ml-6 [&_ul]:list-disc [&_ol]:my-2 [&_ol]:ml-6 [&_ol]:list-decimal [&_a]:text-emerald-600 [&_a]:underline dark:[&_a]:text-emerald-400"
      />
    </div>
  );
}

function ToolbarGroup({ children }) {
  return <div className="mr-1 flex items-center gap-0.5 rounded-md border border-slate-200 bg-white px-1 py-0.5 dark:border-slate-800 dark:bg-slate-900">{children}</div>;
}

function Btn({ children, onClick, title }) {
  return (
    <button
      type="button"
      onClick={onClick}
      title={title}
      className="rounded px-2 py-1 text-xs text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
    >
      {children}
    </button>
  );
}

function AttachBtn({ disabled, onPick, hint }) {
  const ref = useRef(null);
  return (
    <>
      <button
        type="button"
        onClick={() => ref.current?.click()}
        disabled={disabled}
        title={hint || "Attach file to this template"}
        className={
          "rounded px-2 py-1 text-xs " +
          (disabled
            ? "cursor-not-allowed text-slate-400 dark:text-slate-600"
            : "text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800")
        }
      >
        📎 Attach
      </button>
      <input
        ref={ref}
        type="file"
        hidden
        onChange={(e) => {
          const f = e.target.files?.[0];
          e.target.value = "";
          if (f) onPick(f);
        }}
      />
    </>
  );
}

function ColorSwatch({ onPick, label, bg }) {
  const colors = ["#0f172a", "#475569", "#059669", "#2563eb", "#d97706", "#dc2626", "#7c3aed", "#f5f5f5"];
  const [open, setOpen] = useState(false);
  return (
    <div className="relative">
      <button type="button" onClick={() => setOpen((o) => !o)} className="rounded px-2 py-1 text-xs text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800">
        {bg ? "🖌" : "🎨"} {label}
      </button>
      {open && (
        <div className="absolute right-0 z-10 mt-1 grid grid-cols-4 gap-1 rounded-md border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-800 dark:bg-slate-900">
          {colors.map((c) => (
            <button key={c} type="button" onClick={() => { onPick(c); setOpen(false); }} className="h-6 w-6 rounded border border-slate-200 dark:border-slate-700" style={{ background: c }} aria-label={c} />
          ))}
        </div>
      )}
    </div>
  );
}

function Dropdown({ label, children }) {
  const [open, setOpen] = useState(false);
  const ref = useRef(null);
  useEffect(() => {
    if (!open) return;
    function close(e) { if (ref.current && !ref.current.contains(e.target)) setOpen(false); }
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, [open]);
  return (
    <div ref={ref} className="relative">
      <button type="button" onClick={() => setOpen((o) => !o)} className="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
        {label}
      </button>
      {open && (
        <div className="absolute right-0 z-10 mt-1 min-w-[160px] overflow-hidden rounded-md border border-slate-200 bg-white shadow-xl dark:border-slate-800 dark:bg-slate-900" onClick={() => setOpen(false)}>
          {children}
        </div>
      )}
    </div>
  );
}

function DropdownItem({ children, onClick }) {
  return (
    <button type="button" onClick={onClick} className="block w-full px-3 py-1.5 text-left text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">
      {children}
    </button>
  );
}

/* ------------------------------------------------------------- */
/* Right rail: preview + analytics + attachments.                */
/* ------------------------------------------------------------- */

function RightRail({ active, stats, onUpload, onDeleteAtt }) {
  const [tab, setTab] = useState("preview");
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");

  async function pick(e) {
    const f = e.target.files?.[0];
    if (!f) return;
    setBusy(true); setErr("");
    try { await onUpload(f); e.target.value = ""; }
    catch (e) { setErr(e.message); }
    finally { setBusy(false); }
  }

  return (
    <div className="flex min-w-0 flex-col bg-slate-50 dark:bg-slate-950/50">
      <div className="flex gap-1 border-b border-slate-200 bg-white px-3 dark:border-slate-800 dark:bg-slate-900/40">
        {[
          ["preview",     "Preview"],
          ["analytics",   "Analytics"],
          ["attachments", `Attachments (${active.attachments?.length ?? 0})`],
        ].map(([k, l]) => (
          <button
            key={k}
            onClick={() => setTab(k)}
            className={
              "border-b-2 px-3 py-2 text-xs font-medium transition-colors " +
              (tab === k
                ? "border-emerald-500 text-emerald-700 dark:text-emerald-300"
                : "border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400")
            }
          >
            {l}
          </button>
        ))}
      </div>

      <div className="flex-1 overflow-y-auto p-5">
        {tab === "preview" && <Preview active={active} />}

        {tab === "analytics" && <Analytics stats={stats} active={active} />}

        {tab === "attachments" && (
          <div className="space-y-3">
            <div className="flex items-center gap-2">
              <label className="cursor-pointer rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-500">
                {busy ? "Uploading…" : "+ Upload attachment"}
                <input type="file" hidden disabled={busy || !active.id} onChange={pick} />
              </label>
              {!active.id && (
                <span className="text-xs text-slate-500 dark:text-slate-500">Save the template first.</span>
              )}
              {err && <span className="text-xs text-rose-600 dark:text-rose-400">{err}</span>}
            </div>
            <AttachmentList items={active.attachments ?? []} onDelete={onDeleteAtt} />
          </div>
        )}
      </div>
    </div>
  );
}

function Preview({ active }) {
  return (
    <div>
      <div className="mb-3 text-xs text-slate-500 dark:text-slate-500">
        <span className="mr-1 uppercase tracking-wide">Subject</span>
        <span className="text-slate-700 dark:text-slate-300">{active.subject || "(no subject)"}</span>
      </div>
      <div
        className="prose prose-sm max-w-none rounded-lg border border-slate-200 bg-white p-6 text-slate-900 shadow-card dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100 dark:shadow-cardDk"
        dangerouslySetInnerHTML={{ __html: active.body_html || "<p><em>Empty body</em></p>" }}
      />
    </div>
  );
}

function Analytics({ stats, active }) {
  if (!active.id) {
    return <p className="text-sm text-slate-500 dark:text-slate-500">Save the template to see stats.</p>;
  }
  if (!stats) {
    return <p className="text-sm text-slate-500 dark:text-slate-500">Loading stats…</p>;
  }
  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
        <StatTile label="Sent"        value={stats.sent}       tone="emerald" />
        <StatTile label="Delivered"   value={stats.delivered} />
        <StatTile label="Opened"      value={stats.opened}     tone="emerald" />
        <StatTile label="Clicked"     value={stats.clicked}    tone="emerald" />
        <StatTile label="Didn't open" value={stats.not_opened} tone="amber" />
        <StatTile label="Failed"      value={stats.failed}     tone="rose" />
      </div>
      <div className="grid grid-cols-2 gap-3">
        <StatTile label="Open rate"  value={`${stats.open_rate}%`}  tone="emerald" />
        <StatTile label="Click rate" value={`${stats.click_rate}%`} tone="emerald" />
      </div>
      <div className="rounded-lg border border-slate-200 bg-white p-4 text-xs text-slate-600 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:text-slate-400 dark:shadow-cardDk">
        <div className="mb-1 font-semibold text-slate-900 dark:text-slate-100">By channel</div>
        <ul className="space-y-0.5">
          <li>Email: {stats.by_channel?.email ?? 0}</li>
          <li>SMS: {stats.by_channel?.sms ?? 0}</li>
          <li>WhatsApp: {stats.by_channel?.whatsapp ?? 0}</li>
        </ul>
      </div>
      <p className="text-xs text-slate-500 dark:text-slate-500">
        Open / click tracking fills in once you wire Brevo webhooks to <code>/api/messages/events</code>.
      </p>
    </div>
  );
}

function StatTile({ label, value, tone }) {
  const color =
    tone === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
    tone === "amber"   ? "text-amber-600 dark:text-amber-400" :
    tone === "rose"    ? "text-rose-600 dark:text-rose-400" :
                         "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-lg border border-slate-200 bg-white p-3 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[10px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={`mt-1 text-lg font-semibold ${color}`}>{value ?? 0}</div>
    </div>
  );
}

function AttachmentList({ items, onDelete }) {
  if (items.length === 0) return <p className="text-sm text-slate-500 dark:text-slate-500">No attachments.</p>;
  return (
    <ul className="space-y-1.5">
      {items.map((a) => (
        <li key={a.id} className="flex items-center justify-between rounded-md border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-800 dark:bg-slate-900/40">
          <div className="min-w-0 flex-1">
            <a href={a.url} target="_blank" rel="noreferrer" className="truncate font-medium text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300">{a.original_name}</a>
            <div className="text-xs text-slate-500 dark:text-slate-500">{fmtBytes(a.size_bytes)} · {a.user?.name ?? "System"}</div>
          </div>
          <button onClick={() => onDelete(a.id)} className="ml-2 text-xs text-rose-600 hover:text-rose-500 dark:text-rose-400 dark:hover:text-rose-300">delete</button>
        </li>
      ))}
    </ul>
  );
}

function fmtBytes(n) {
  if (!n) return "0 B";
  const u = ["B", "KB", "MB", "GB"];
  let i = 0, v = Number(n);
  while (v >= 1024 && i < u.length - 1) { v /= 1024; i++; }
  return `${v.toFixed(1)} ${u[i]}`;
}

const inputCls =
  "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none " +
  "focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/30 " +
  "dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100";

function welcomeHtml() {
  return `<h1 style="text-align:center">Welcome, {{name}}!</h1>
<p>Thanks for joining <strong>Packrs</strong>. Your assigned account manager will reach out within 24 hours.</p>
<p><a href="https://packrs.example/get-started" style="display:inline-block;background:#059669;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none">Get started</a></p>
<hr/>
<p style="color:#64748b;font-size:12px">— The Packrs Team</p>`;
}

function blockHtml(kind) {
  switch (kind) {
    case "heading":   return `<h2>New heading</h2>`;
    case "paragraph": return `<p>Write something here…</p>`;
    case "button":    return `<p><a href="https://" style="display:inline-block;background:#059669;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none">Call to action</a></p>`;
    case "image":     return `<p><img src="https://via.placeholder.com/600x200" alt="" style="max-width:100%;border-radius:8px" /></p>`;
    case "divider":   return `<hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0"/>`;
    case "two-col":
      return `<table role="presentation" width="100%" style="border-spacing:0"><tr>
<td valign="top" style="padding:8px;vertical-align:top">
  <h3>Column one</h3><p>Content…</p>
</td>
<td valign="top" style="padding:8px;vertical-align:top">
  <h3>Column two</h3><p>Content…</p>
</td></tr></table>`;
    case "hero":
      return `<table role="presentation" width="100%" style="border-spacing:0;background:#059669;color:#fff;border-radius:12px">
<tr><td style="padding:32px;text-align:center">
  <h1 style="color:#fff;margin:0">Big announcement</h1>
  <p style="margin:8px 0 16px">Subheadline goes here.</p>
  <a href="https://" style="display:inline-block;background:#fff;color:#059669;padding:10px 20px;border-radius:8px;font-weight:600;text-decoration:none">Learn more</a>
</td></tr></table>`;
    case "footer":
      return `<hr/><p style="color:#64748b;font-size:12px;text-align:center">You're receiving this because you signed up on Packrs.<br/>
<a href="{{unsubscribe_url}}" style="color:#64748b">Unsubscribe</a></p>`;
    default: return "";
  }
}
