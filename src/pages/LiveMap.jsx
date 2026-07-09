import { useEffect, useMemo, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { MapContainer, TileLayer, Marker, Popup, Polyline, CircleMarker } from "react-leaflet";
import { api } from "../lib/api";
import {
  staffIcon, clientIcon, visitIcon,
  DEFAULT_CENTER, TILE_URL, TILE_ATTRIBUTION,
} from "../lib/leafletSetup";

const POLL_MS = 15_000;

export default function LiveMap() {
  const [rows, setRows]         = useState([]);
  const [clients, setClients]   = useState([]);
  const [showClients, setShowClients] = useState(false);
  const [trail, setTrail]       = useState(null); // {user, pings, visits, distance_m}
  const [error, setError]       = useState("");
  const [updatedAt, setUpdatedAt] = useState(null);
  const mapRef = useRef(null);

  useEffect(() => {
    let alive = true;
    const load = () =>
      api.get("/admin/tracking/live")
        .then((d) => {
          if (!alive) return;
          setRows(d.rows ?? []);
          setUpdatedAt(new Date());
          setError("");
        })
        .catch((e) => alive && setError(e.message));
    load();
    const t = setInterval(load, POLL_MS);
    return () => { alive = false; clearInterval(t); };
  }, []);

  useEffect(() => {
    if (!showClients || clients.length) return;
    api.get("/admin/tracking/clients")
      .then((d) => setClients(d.rows ?? []))
      .catch(() => {});
  }, [showClients, clients.length]);

  const located = useMemo(() => rows.filter((r) => r.last_ping), [rows]);
  const onDuty  = useMemo(() => rows.filter((r) => r.on_duty), [rows]);

  const focusUser = (r) => {
    if (r.last_ping && mapRef.current) {
      mapRef.current.setView([r.last_ping.latitude, r.last_ping.longitude], 15);
    }
    api.get(`/admin/tracking/users/${r.id}/trail`)
      .then(setTrail)
      .catch((e) => setError(e.message));
  };

  return (
    <div className="flex h-full flex-col gap-4 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold text-slate-900 dark:text-slate-100">Live staff map</h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
            {onDuty.length} on duty · refreshes every 15s
            {updatedAt && <> · updated {updatedAt.toLocaleTimeString()}</>}
          </p>
        </div>
        <label className="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-400">
          <input
            type="checkbox"
            checked={showClients}
            onChange={(e) => setShowClients(e.target.checked)}
            className="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
          />
          Show client pins
        </label>
      </header>

      {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

      <div className="grid min-h-0 flex-1 gap-4 lg:grid-cols-[280px_1fr]">
        {/* Staff list */}
        <div className="order-2 max-h-64 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk lg:order-1 lg:max-h-none">
          {rows.length === 0 && (
            <p className="p-4 text-sm text-slate-500 dark:text-slate-500">No field staff yet.</p>
          )}
          {rows.map((r) => (
            <button
              key={r.id}
              onClick={() => focusUser(r)}
              className={
                "flex w-full items-center gap-3 border-b border-slate-100 px-4 py-3 text-left last:border-0 hover:bg-slate-50 dark:border-slate-800/60 dark:hover:bg-slate-800/40 " +
                (trail?.user?.id === r.id ? "bg-emerald-50 dark:bg-emerald-900/20" : "")
              }
            >
              <span
                className={
                  "h-2.5 w-2.5 shrink-0 rounded-full " +
                  (r.current_visit ? "bg-amber-500" : r.on_duty ? "bg-emerald-500" : "bg-slate-400")
                }
              />
              <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-medium text-slate-900 dark:text-slate-100">{r.name}</span>
                <span className="block truncate text-xs text-slate-500 dark:text-slate-500">
                  {r.current_visit
                    ? `With ${r.current_visit.client_name}`
                    : r.on_duty
                    ? `On duty since ${new Date(r.duty_started_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}`
                    : "Off duty"}
                  {" · "}{r.today_visits} visit{r.today_visits === 1 ? "" : "s"} today
                </span>
              </span>
            </button>
          ))}
        </div>

        {/* Map */}
        <div className="order-1 h-[50vh] overflow-hidden rounded-xl border border-slate-200 shadow-card dark:border-slate-800 dark:shadow-cardDk lg:order-2 lg:h-auto">
          <MapContainer
            center={DEFAULT_CENTER}
            zoom={12}
            className="h-full w-full"
            ref={mapRef}
          >
            <TileLayer url={TILE_URL} attribution={TILE_ATTRIBUTION} />

            {located.map((r) => (
              <Marker
                key={r.id}
                position={[r.last_ping.latitude, r.last_ping.longitude]}
                icon={staffIcon(r.name, { onDuty: r.on_duty, active: !!r.current_visit })}
                eventHandlers={{ click: () => focusUser(r) }}
              >
                <Popup>
                  <div className="text-sm">
                    <div className="font-semibold">{r.name}</div>
                    <div>{r.on_duty ? "On duty" : "Off duty"} · {r.today_visits} visits today</div>
                    {r.current_visit && <div>Currently with {r.current_visit.client_name}</div>}
                    <div className="text-xs text-slate-500">
                      Seen {new Date(r.last_ping.recorded_at).toLocaleTimeString()}
                    </div>
                    <Link to={`/admin/field-reports/staff/${r.id}`} className="text-emerald-600">Full report →</Link>
                  </div>
                </Popup>
              </Marker>
            ))}

            {showClients && clients.map((c) => (
              <Marker key={`c${c.id}`} position={[c.latitude, c.longitude]} icon={clientIcon()}>
                <Popup>
                  <div className="text-sm">
                    <div className="font-semibold">{c.name}</div>
                    <div className="text-xs text-slate-500">{c.address}</div>
                    <Link to={`/admin/clients/${c.id}`} className="text-emerald-600">Open client →</Link>
                  </div>
                </Popup>
              </Marker>
            ))}

            {trail && trail.pings.length > 1 && (
              <Polyline
                positions={trail.pings.map((p) => [p.latitude, p.longitude])}
                pathOptions={{ color: "#059669", weight: 3, opacity: 0.75 }}
              />
            )}
            {trail && trail.pings.length > 0 && (
              <CircleMarker
                center={[trail.pings[0].latitude, trail.pings[0].longitude]}
                radius={5}
                pathOptions={{ color: "#0ea5e9" }}
              />
            )}
            {trail?.visits.map((v, i) => v.checkin_latitude && (
              <Marker
                key={`v${v.id}`}
                position={[v.checkin_latitude, v.checkin_longitude]}
                icon={visitIcon(i + 1)}
              >
                <Popup>
                  <div className="text-sm">
                    <div className="font-semibold">{v.client?.name}</div>
                    <div className="text-xs text-slate-500">
                      In {new Date(v.checkin_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}
                      {v.checkout_at && <> · out {new Date(v.checkout_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}</>}
                    </div>
                    {v.outcome && <div className="capitalize">{v.outcome.replace("_", " ")}</div>}
                  </div>
                </Popup>
              </Marker>
            ))}
          </MapContainer>
        </div>
      </div>

      {trail && (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
          <span className="font-medium text-slate-900 dark:text-slate-100">{trail.user.name} — today's trail</span>
          <span className="text-slate-600 dark:text-slate-400">{trail.pings.length} pings</span>
          <span className="text-slate-600 dark:text-slate-400">{trail.visits.length} visits</span>
          <span className="text-slate-600 dark:text-slate-400">{(trail.distance_m / 1000).toFixed(1)} km covered</span>
          <button
            onClick={() => setTrail(null)}
            className="ml-auto rounded-md bg-slate-100 px-2 py-1 text-xs text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700"
          >
            Clear trail
          </button>
        </div>
      )}
    </div>
  );
}
