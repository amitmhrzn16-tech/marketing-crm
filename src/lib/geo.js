import { Capacitor, registerPlugin } from "@capacitor/core";
import { Geolocation } from "@capacitor/geolocation";
import { api } from "./api";

const BackgroundGeolocation = registerPlugin("BackgroundGeolocation");

const PING_INTERVAL_MS = 120_000; // one breadcrumb every 2 minutes
const QUEUE_KEY = "crm_ping_queue";

/** One-shot GPS fix. Works on web (navigator) and native (Capacitor). */
export async function getPosition() {
  const pos = await Geolocation.getCurrentPosition({
    enableHighAccuracy: true,
    timeout: 15_000,
  });
  return {
    latitude: pos.coords.latitude,
    longitude: pos.coords.longitude,
    accuracy: pos.coords.accuracy,
  };
}

function readQueue() {
  try { return JSON.parse(localStorage.getItem(QUEUE_KEY) ?? "[]"); }
  catch { return []; }
}
function writeQueue(q) {
  localStorage.setItem(QUEUE_KEY, JSON.stringify(q.slice(-500)));
}

/**
 * Queue a breadcrumb and flush the buffer to the server. Failed flushes
 * keep pings queued locally so offline stretches are backfilled later.
 */
export async function queuePing(coords) {
  const q = readQueue();
  q.push({
    latitude: coords.latitude,
    longitude: coords.longitude,
    accuracy: coords.accuracy ?? null,
    recorded_at: new Date().toISOString(),
  });
  writeQueue(q);
  return flushPings();
}

export async function flushPings() {
  const q = readQueue();
  if (q.length === 0) return true;
  try {
    await api.post("/duty/ping", { pings: q });
    writeQueue([]);
    return true;
  } catch (e) {
    // 409 = duty ended server-side; drop the buffer instead of retrying forever.
    if (e.status === 409) writeQueue([]);
    return false;
  }
}

// Module-level singleton so the tracker survives SPA navigation — only a
// real "End duty" (or app kill) stops it.
let activeStop = null;

export function trackingActive() {
  return activeStop !== null;
}

export async function ensureDutyTracking() {
  if (activeStop) return;
  activeStop = await startDutyTracking();
}

export async function stopDutyTracking() {
  if (!activeStop) return;
  const stop = activeStop;
  activeStop = null;
  await stop();
}

/**
 * Continuous duty tracking. On Android this uses a background watcher with
 * a foreground-service notification so pings continue with the screen off;
 * on web it falls back to a foreground interval. Returns an async stop().
 */
async function startDutyTracking() {
  let lastPingAt = 0;
  const onPosition = (coords) => {
    const now = Date.now();
    if (now - lastPingAt < PING_INTERVAL_MS) return;
    lastPingAt = now;
    queuePing(coords);
  };

  if (Capacitor.isNativePlatform()) {
    const watcherId = await BackgroundGeolocation.addWatcher(
      {
        backgroundMessage: "Packrs CRM is recording your duty route.",
        backgroundTitle: "On duty",
        requestPermissions: true,
        stale: false,
        distanceFilter: 30, // meters between callbacks
      },
      (location, error) => {
        if (error || !location) return;
        onPosition({
          latitude: location.latitude,
          longitude: location.longitude,
          accuracy: location.accuracy,
        });
      }
    );
    return async () => {
      await BackgroundGeolocation.removeWatcher({ id: watcherId });
      await flushPings();
    };
  }

  // Web fallback: interval polling while the tab is open.
  const tick = () => getPosition().then(onPosition).catch(() => {});
  tick();
  const timer = setInterval(tick, PING_INTERVAL_MS);
  return async () => {
    clearInterval(timer);
    await flushPings();
  };
}
