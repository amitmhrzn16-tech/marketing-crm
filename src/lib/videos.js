/** The words of the Videos page. */
export const KINDS = { story: "Story", song: "Song video", talking: "Talking or informative", packrs: "Packrs advert", trend: "Trend" };
export const LOOKS = { blox: "Blox 3D characters", real: "Real filmed clips", pictures: "Pictures that move" };
export const VOICES = { letter: "One calm narrator, like a letter", people: "The characters talk", none: "No voice, only sound" };
export const LANGUAGES = { ne: "Nepali", en: "English", hi: "Hindi" };
export const SECONDS = [15, 30, 60, 90];
export const PLATFORMS = { tiktok: "TikTok", instagram: "Instagram", facebook: "Facebook", youtube: "YouTube" };
export const BLANK = { title: "", kind: "story", look: "blox", voice: "people", language: "ne", seconds: 60, idea: "" };

export const ABOUT = { voice: "Voice", pictures: "Pictures", words: "Words on screen", sound: "Music and sound", story: "Story", other: "Other" };
export const SCORES = { start: "First 3 seconds", voice: "Voice", pictures: "Pictures", story: "Story" };
export const clock = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, "0")}`;
/** Out of 10, once all four parts have points. */
export function scoreOf(score) {
  const all = Object.keys(SCORES).map((k) => score?.[k]);
  return all.every(Boolean) ? (all.reduce((a, b) => a + b, 0) / all.length) * 2 : null;
}
/** Does the studio computer make this one without a person? null: it hasn't said what it can do. */
export const byItself = (v, can) => (can ? ["kind", "look", "voice", "language"].every((k) => can[k]?.includes(v[k])) : null);

/** Tone and words for where a video is. */
export function videoStateOf(v) {
  if (v.state === "making") return ["run", v.percent > 0 ? `Being made, ${v.percent}%` : "Being made"];
  return { waiting: ["none", "Waiting for the studio computer"], ready: ["warn", "Ready to check"], approved: ["ok", "Approved"], failed: ["bad", "Didn't work"] }[v.state] ?? ["none", v.state];
}

/** The studio computer asks every half a minute. Quiet for five minutes means it is off. */
export function makerOf(maker, now = Date.now()) {
  if (!maker.set) return ["none", "No studio computer is connected yet. Requests wait here until one is."];
  if (!maker.seen_at) return ["none", "The studio computer has a key, and hasn't called yet."];
  const minutes = Math.floor((now - new Date(maker.seen_at).getTime()) / 60_000);
  if (minutes < 5) return ["ok", "The studio computer is on"];
  const ago = minutes < 60 ? `${minutes} minutes` : minutes < 2880 ? `${Math.floor(minutes / 60)} hours` : `${Math.floor(minutes / 1440)} days`;
  return ["warn", `The studio computer is off. It last called ${ago} ago.`];
}

export const sizeOf = (bytes) => (bytes ? `${Math.max(0.1, bytes / 1_048_576).toFixed(1)} MB` : "");
