import L from "leaflet";
import "leaflet/dist/leaflet.css";

// All markers use divIcons (no image assets), so the default-icon URL
// problem under Vite never comes up and pins style with Tailwind-ish CSS.

export function staffIcon(name, { onDuty = true, active = false } = {}) {
  const initials = (name ?? "?")
    .split(/\s+/)
    .map((w) => w[0])
    .join("")
    .slice(0, 2)
    .toUpperCase();
  const bg = active ? "#f59e0b" : onDuty ? "#059669" : "#64748b";
  return L.divIcon({
    className: "",
    html: `<div style="width:34px;height:34px;border-radius:9999px;background:${bg};color:#fff;display:flex;align-items:center;justify-content:center;font:600 12px/1 Poppins,sans-serif;border:2.5px solid #fff;box-shadow:0 1px 4px rgba(15,23,42,.4)">${initials}</div>`,
    iconSize: [34, 34],
    iconAnchor: [17, 17],
    popupAnchor: [0, -18],
  });
}

export function clientIcon(color = "#0ea5e9") {
  return L.divIcon({
    className: "",
    html: `<div style="width:14px;height:14px;border-radius:9999px;background:${color};border:2px solid #fff;box-shadow:0 1px 3px rgba(15,23,42,.45)"></div>`,
    iconSize: [14, 14],
    iconAnchor: [7, 7],
    popupAnchor: [0, -8],
  });
}

export function visitIcon(n) {
  return L.divIcon({
    className: "",
    html: `<div style="width:24px;height:24px;border-radius:9999px;background:#7c3aed;color:#fff;display:flex;align-items:center;justify-content:center;font:600 11px/1 Poppins,sans-serif;border:2px solid #fff;box-shadow:0 1px 3px rgba(15,23,42,.45)">${n}</div>`,
    iconSize: [24, 24],
    iconAnchor: [12, 12],
    popupAnchor: [0, -13],
  });
}

// Kathmandu — sensible default center before any data arrives.
export const DEFAULT_CENTER = [27.7172, 85.324];
export const TILE_URL = "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png";
export const TILE_ATTRIBUTION =
  '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
