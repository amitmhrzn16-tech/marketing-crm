import { useEffect, useState } from "react";
import { api } from "../lib/api";
import AuthImage from "./AuthImage.jsx";
import { OutcomePill } from "../pages/FieldStaffDetail.jsx";

export function osmLink(lat, lng) {
  return `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lng}#map=17/${lat}/${lng}`;
}

/** Field visit history for one client — shown on the client detail page. */
export default function ClientVisits({ clientId }) {
  const [visits, setVisits]   = useState([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    setLoading(true);
    api.get(`/clients/${clientId}/visits`)
      .then((d) => setVisits(d.data ?? []))
      .catch(() => setVisits([]))
      .finally(() => setLoading(false));
  }, [clientId]);

  return (
    <div className="rounded-xl border border-slate-200 bg-white shadow-card dark:border-slate-800 dark:bg-slate-900/40 dark:shadow-cardDk">
      <div className="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-900 dark:border-slate-800 dark:text-slate-100">
        Field visits {loading ? "" : `(${visits.length})`}
      </div>
      {loading && (
        <p className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">Loading…</p>
      )}
      {!loading && visits.length === 0 && (
        <p className="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-500">
          No field visits recorded for this client yet.
        </p>
      )}
      <div className="divide-y divide-slate-100 dark:divide-slate-800/60">
        {visits.map((v) => {
          const duration = v.checkout_at
            ? Math.max(1, Math.round((new Date(v.checkout_at) - new Date(v.checkin_at)) / 60000))
            : null;
          return (
            <div key={v.id} className="px-4 py-3">
              <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span className="font-medium text-slate-900 dark:text-slate-100">
                  {v.user?.name ?? "Unknown staff"}
                </span>
                {v.outcome
                  ? <OutcomePill outcome={v.outcome} />
                  : <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">in progress</span>}
                <span className="ml-auto text-xs text-slate-500 dark:text-slate-500">
                  {new Date(v.checkin_at).toLocaleString()}
                  {duration && ` · ${duration} min`}
                </span>
              </div>
              {v.checkin_latitude != null && (
                <div className="mt-1 text-xs text-slate-500 dark:text-slate-500">
                  Checked in at{" "}
                  <a
                    href={osmLink(v.checkin_latitude, v.checkin_longitude)}
                    target="_blank"
                    rel="noreferrer"
                    className="text-emerald-600 hover:underline dark:text-emerald-400"
                  >
                    {Number(v.checkin_latitude).toFixed(5)}, {Number(v.checkin_longitude).toFixed(5)}
                  </a>
                  {v.distance_from_client_m != null && <> · {Math.round(v.distance_from_client_m)} m from client pin</>}
                </div>
              )}
              {v.notes && <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">{v.notes}</p>}
              {v.next_follow_up_at && (
                <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-500">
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
        })}
      </div>
    </div>
  );
}
