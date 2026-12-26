import { useEffect, useState } from "react";
import { api } from "../lib/api";
import { Loading, Panel, Trouble, noteCls, wordsOf } from "./ui.jsx";

const when = (iso) => `Last read ${new Date(iso).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", hour12: true })}.`;

const groups = (s) => !s.groups_read_at ? "The groups wait for the reader on the Mac." : `Groups: ${when(s.groups_read_at).replace("Last", "last")}`
  + (s.groups_without_a_vendor.length ? ` ${s.groups_without_a_vendor.length} groups with a problem have no vendor yet: choose it in accounting, WhatsApp Labels.` : "");

/** What is read for Vendors > Parcels and COD, and who sees the money. */
export default function CareSwitches() {
  const [s, setS] = useState(null);
  const [busy, setBusy] = useState("");
  const [trouble, setTrouble] = useState("");
  useEffect(() => { api.get("/admin/vendor-care").then(setS).catch((e) => setTrouble(wordsOf(e))); }, []);

  async function flip(key) {
    setBusy(key); setTrouble("");
    try { setS(await api.patch("/admin/vendor-care", { [key]: !s[key] })); } catch (e) { setTrouble(wordsOf(e)); } finally { setBusy(""); }
  }

  const rows = s && [
    ["figures_on", "Parcels and COD from accounting", "Every vendor's last 30 days in the DMS, read by accounting some times a day.", s.figures_on && (s.figures_problem || (s.figures_read_at && when(s.figures_read_at))), !!s.figures_problem],
    ["chats_on", "Problems in WhatsApp chats", "Notes late COD, missed pickups and the like, from vendors' own chats in WhatChimp every hour, and from their WhatsApp groups through the reader on your Mac. It sends nothing.", s.chats_on && [s.chats_problem || (s.chats_read_at && when(s.chats_read_at)), groups(s)].filter(Boolean).join(" "), !!s.chats_problem],
    ["sales_see_cod", "Sales can see the COD", "Off: only admins see the money. Everybody in sales sees parcels and problems.", "", false],
  ];

  return (
    <Panel title="Vendors' parcels, COD and problems">
      {trouble && <div className="px-5 pt-4"><Trouble>{trouble}</Trouble></div>}
      {!s ? !trouble && <Loading /> : rows.map(([key, name, about, note, bad]) => (
        <div key={key} className="panel-row items-start">
          <div className="min-w-0 flex-1">
            <span id={`care-${key}`} className="block font-semibold">{name}</span>
            <span className="soft block text-pretty text-sm">{about}</span>
            {note && <span className={`mt-1 block text-sm ${bad ? noteCls("warn") : "soft"}`}>{note}</span>}
          </div>
          <button type="button" role="switch" aria-checked={s[key]} aria-labelledby={`care-${key}`} disabled={!!busy} onClick={() => flip(key)}
            className={"relative h-11 w-[68px] shrink-0 rounded-full border-[1.5px] disabled:opacity-60 " + (s[key] ? "border-press bg-press" : "border-slate-500 bg-white dark:bg-slate-900")}>
            <span className={"absolute top-1/2 h-7 w-7 -translate-y-1/2 rounded-full transition-[left] " + (s[key] ? "left-[34px] bg-onpress" : "left-1.5 bg-slate-500")} />
            <span className="sr-only">{s[key] ? "On" : "Off"}</span>
          </button>
        </div>
      ))}
    </Panel>
  );
}
