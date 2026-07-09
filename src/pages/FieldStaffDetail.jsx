import { useCallback, useEffect, useState } from "react";
import { Link, useParams, useSearchParams } from "react-router-dom";
import { MapContainer, TileLayer, Marker, Popup, Polyline } from "react-leaflet";
import { api } from "../lib/api";
import AuthImage from "../components/AuthImage.jsx";
import { visitIcon, DEFAULT_CENTER, TILE_URL, TILE_ATTRIBUTION } from "../lib/leafletSetup";

function defaultRange() {
  const to = new Date();
  const from = new Date();
  from.setDate(from.getDate() - 29);
  return { from: from.toISOString().slice(0, 10), to: to.toISOString().slice(0, 10) };
}

export default function FieldStaffDetail() {
  const { id } = useParams();
  const [params] = useSearchParams();
  const [range, setRange] = useState(() => ({
    from: params.get("from") ?? defaultRange().from,
    to:   params.get("to")   ?? defaultRange().to,
  }));
  const [data, setData]       = useState(null);
  const [trail, setTrail]     = useState(null);
  const [trailDate, setTrailDate] = useState(new Date().toISOString().slice(0, 10));
  const [error, setError]     = useState("");
  const [loading, setLoading] = useState(true);

  const load = useCallback(() => {
    setLoading(true);
    api.get(`/admin/reports/field/staff/${id}?from=${range.from}&to=${range.to}`)
      .then(setData)
      .catch((e) => setError(e.message))
      .finally(() => setLoading(false));
  }, [id, range.from, range.to]);

  useEffect(load, [load]);

  useEffect(() => {
    api.get(`/admin/tracking/users/${id}/trail?date=${trailDate}`)
      .then(setTrail)
      .catch(() => setTrail(null));
  }, [id, trailDate]);

  const s = data?.summary;
  const visits = data?.visits ?? [];
  const center = trail?.pings?.length
    ? [trail.pings[0].latitude, trail.pings[0].longitude]
    : DEFAULT_CENTER;

  return (
    <div className="space-y-6 p-4 sm:p-6">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <Link to="/admin/field-reports" className="text-sm text-emerald-600 hover:underline dark:text-emerald-400">← Staff reports</Link>
          <h2 className="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">
            {data?.user?.name ?? "Staff"} — field report
          </h2>
          <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">{data?.user?.email}</p>
        </div>
        <div className="flex items-center gap-2">
          <DateInput value={range.from} onChange={(v) => setRange((r) => ({ ...r, from: v }))} />
          <span className="text-sm text-slate-500">to</span>
          <DateInput value={range.to} onChange={(v) => setRange((r) => ({ ...r, to: v }))} />
        </div>
      </header>

      {error && <p className="text-sm text-rose-600 dark:text-rose-400">{error}</p>}

      <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
        <Kpi label="Clients visited" value={s?.clients_visited ?? 0} loading={loading} />
        <Kpi label="Visits" value={s?.visits_total ?? 0} loading={loading} />
        <Kpi label="Completed" value={s?.visits_completed ?? 0} loading={loading} accent="emerald" />
        <Kpi label="Follow-ups set" value={s?.follow_ups_set ?? 0} loading={loading} />
        <Kpi label="Duty hours" value={s?.duty_hours ?? 0} loading={loading} />
        <Kpi label="Distance (km)" value={s?.distance_km ?? 0} loading={loading} />
      </section>

      {/* Day trail map */}
      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
          <div className="text-sm font-semibold text-slate-900 dark:text-slate-100">Day trail</div>
          <div className="flex items-center gap-3 text-sm text-slate-600 dark:text-slate-400">
            {trail && <span>{trail.pings.length} pings · {(trail.distance_m / 1000).toFixed(1)} km</span>}
            <DateInput value={trailDate} onChange={setTrailDate} />
          </div>
        </div>
        <div className="h-80">
          <MapContainer center={center} zoom={13} className="h-full w-full" key={`${id}-${trailDate}`}>
            <TileLayer url={TILE_URL} attribution={TILE_ATTRIBUTION} />
            {trail?.pings?.length > 1 && (
              <Polyline
                positions={trail.pings.map((p) => [p.latitude, p.longitude])}
                pathOptions={{ color: "#059669", weight: 3, opacity: 0.75 }}
              />
            )}
            {trail?.visits?.map((v, i) => v.checkin_latitude && (
              <Marker key={v.id} position={[v.checkin_latitude, v.checkin_longitude]} icon={visitIcon(i + 1)}>
                <Popup>
                  <div className="text-sm">
                    <div className="font-semibold">{v.client?.name}</div>
                    <div className="text-xs text-slate-500">{new Date(v.checkin_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}</div>
                  </div>
                </Popup>
              </Marker>
            ))}
          </MapContainer>
        </div>
      </div>

      {/* Visit log */}
      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
        <div className="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-900 dark:border-slate-800 dark:text-slate-100">
          Visit log ({visits.length})
        </div>
        {visits.length === 0 && (
          <p className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">
            No visits in this period.
          </p>
        )}
        <div className="divide-y divide-slate-100 dark:divide-slate-800/60">
          {visits.map((v) => <VisitRow key={v.id} visit={v} />)}
        </div>
      </div>
    </div>
  );
}

function VisitRow({ visit: v }) {
  const duration = v.checkout_at
    ? Math.max(1, Math.round((new Date(v.checkout_at) - new Date(v.checkin_at)) / 60000))
    : null;
  const far = v.distance_from_client_m != null && v.distance_from_client_m > 300;

  return (
    <div className="px-4 py-3">
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
        <Link to={`/admin/clients/${v.client_id}`} className="font-medium text-slate-900 hover:underline dark:text-slate-100">
          {v.client?.name ?? `Client #${v.client_id}`}
        </Link>
        {v.outcome && <OutcomePill outcome={v.outcome} />}
        {!v.checkout_at && (
          <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">
            in progress
          </span>
        )}
        {far && (
          <span
            className="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-medium text-rose-700 dark:bg-rose-900/40 dark:text-rose-300"
            title="Check-in position was far from the client's saved pin"
          >
            {Math.round(v.distance_from_client_m)} m from client pin
          </span>
        )}
        <span className="ml-auto text-xs text-slate-500 dark:text-slate-500">
          {new Date(v.checkin_at).toLocaleString()}
          {duration && ` · ${duration} min`}
        </span>
      </div>
      {v.checkin_latitude != null && (
        <div className="mt-1 text-xs text-slate-500 dark:text-slate-500">
          Checked in at{" "}
          <a
            href={`https://www.openstreetmap.org/?mlat=${v.checkin_latitude}&mlon=${v.checkin_longitude}#map=17/${v.checkin_latitude}/${v.checkin_longitude}`}
            target="_blank"
            rel="noreferrer"
            className="text-emerald-600 hover:underline dark:text-emerald-400"
          >
            {Number(v.checkin_latitude).toFixed(5)}, {Number(v.checkin_longitude).toFixed(5)}
          </a>
          {v.checkout_latitude != null && (
            <> · out at {Number(v.checkout_latitude).toFixed(5)}, {Number(v.checkout_longitude).toFixed(5)}</>
          )}
        </div>
      )}
      {v.notes && <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">{v.notes}</p>}
      {v.next_follow_up_at && (
        <p className="mt-1 text-xs text-slate-500 dark:text-slate-500">
          Next follow-up: {new Date(v.next_follow_up_at).toLocaleDateString()}
        </p>
      )}
      {(v.photos ?? []).length > 0 && (
        <div className="mt-2 flex flex-wrap gap-2">
          {v.photos.map((p) => (
            <AuthImage
              key={p.id}
              path={`/visits/${v.id}/photos/${p.id}`}
              alt={p.original_name}
              className="h-20 w-20 rounded-lg object-cover"
            />
          ))}
        </div>
      )}
    </div>
  );
}

export function OutcomePill({ outcome }) {
  const styles = {
    interested:    "bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300",
    follow_up:     "bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300",
    closed:        "bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300",
    not_available: "bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400",
    other:         "bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400",
  };
  return (
    <span className={`rounded-full px-2 py-0.5 text-xs font-medium capitalize ${styles[outcome] ?? styles.other}`}>
      {String(outcome).replace("_", " ")}
    </span>
  );
}

function DateInput({ value, onChange }) {
  return (
    <input
      type="date"
      value={value}
      onChange={(e) => onChange(e.target.value)}
      className="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
    />
  );
}

function Kpi({ label, value, loading, accent }) {
  const color =
    accent === "emerald" ? "text-emerald-600 dark:text-emerald-400" :
                           "text-slate-900 dark:text-slate-100";
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-500">{label}</div>
      <div className={`mt-1 text-2xl font-semibold ${color}`}>
        {loading ? <span className="inline-block h-6 w-16 animate-pulse rounded bg-slate-200 dark:bg-slate-800" /> : value}
      </div>
    </div>
  );
}
