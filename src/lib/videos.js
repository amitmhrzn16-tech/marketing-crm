/** The words of the Videos page. */
export const KINDS = { story: "Story", song: "Song video", talking: "Talking or informative", packrs: "Packrs advert", trend: "Trend" };
export const LOOKS = { blox: "Blox 3D characters", cartoon: "Cartoon, bold outlines", clay: "Clay, moving in small steps", storybook: "Storybook, soft colours", comic: "Comic, black and white", cubes: "World of tiny cubes", tiles: "Glittering tiles, like a wedding film", real: "Real filmed clips", pictures: "Pictures that move" };
export const VOICES = { letter: "One calm narrator, like a letter", people: "The characters talk", none: "No voice, only sound" };
export const LANGUAGES = { ne: "Nepali", en: "English", hi: "Hindi" };
/** Somebody's own video, redesigned. Not in KINDS, because it is made from a file and not from an idea. */
export const kindOf = (v) => (v.kind === "redesign" ? "Your own video, redesigned" : KINDS[v.kind]);
/** Colours and letters of the scenes: name, ground, letters, accent. */
export const STYLES = {
  auto: ["The studio chooses"], packrs: ["Packrs, with 3D Blox riders", "#3d1180", "#ffffff", "#ffd400"], stopper: ["Scroll stopper", "#0b0b0c", "#ffffff", "#ffe600"], lime: ["Lime pop", "#0f3d2e", "#fff8e7", "#c6ff3d"], marker: ["Red marker", "#f7f3e8", "#141414", "#f0301c"],
  dark: ["Dark and calm", "#0b0d12", "#f6f4ee", "#ffc53d"], light: ["Light and clean", "#eef0f4", "#14161d", "#3355ff"], blue: ["Blue professional", "#fdfae7", "#111111", "#1e2bfa"], poster: ["Bold poster", "#ffffff", "#1c1410", "#d8000f"], blockframe: ["Block frame", "#fffdf5", "#000000", "#f7cb46"],
  creative: ["Creative pink", "#efe9d9", "#0f0f0f", "#f06ca8"], daisy: ["Daisy, friendly", "#f5f0e6", "#2d2d2d", "#f8635f"], coral: ["Coral", "#e85d5d", "#1a1a1a", "#f5f0e8"], forest: ["Forest", "#2e4a2a", "#efe7d4", "#e89cb1"], broadside: ["Dark and orange", "#111111", "#f0ece5", "#e85d26"],
  cobalt: ["Cobalt blue", "#f0ebde", "#1f2be0", "#1f2be0"], biennale: ["Yellow and navy", "#e9e5db", "#1b2566", "#f1ee2e"], capsule: ["Capsule", "#f5f5f0", "#1a1a1a", "#e85d4e"], warm: ["Warm paper", "#faf9f5", "#141413", "#cc785c"], cartesian: ["Quiet and serious", "#ede8e0", "#1a1a1a", "#6f665d"],
};
export const MIXES = { mix: "Keep changing: animation, you, both", both: "Always both: animation above, you below" };
export const TURNS = { slide: "Slide", fade: "Soft fade", zoom: "Zoom", cut: "Hard cut" };
export const CAPTIONS = { word: "Spoken word in colour", box: "Spoken word in a box", plain: "White words", bar: "Words on a dark bar", none: "No words on the screen" };
export const SIZES = { small: "Small", normal: "Normal", large: "Large" };
export const PLACES = { low: "Low", mid: "Middle", top: "Top" };
export const COLOURS = { yellow: ["Yellow", "#ffd400"], green: ["Green", "#3ee68a"], blue: ["Blue", "#4cc9ff"], pink: ["Pink", "#ff7ac6"], white: ["White", "#ffffff"] };
export const MUSIC = { none: "No music", calm: "Calm", bright: "Bright", focus: "Focused", wonder: "Wonder" };
export const LOOK_SET = { style: "auto", mix: "mix", turn: "slide", caption: "word", size: "normal", place: "low", colour: "yellow", music: "calm", extras: true };
export const DESIGNS = { mix: "Three different ones", face: "One big face", scene: "The person in the animated world", split: "Animation above, person below" };
export const WAYS = { mix: "Three different ways", offer: "The offer first", question: "A question first", story: "A small story", steps: "A list that people save" };

/** What makes a caption work on Instagram: [good or not, words]. */
export function captionHelp(text) {
  const t = text.trim(), first = t.split("\n")[0], tags = t.match(/#[\p{L}\p{M}\p{N}_]+/gu) ?? [];
  if (!t) return [];
  return [
    [first.length <= 125, first.length <= 125 ? `The first line fits: ${first.length} of 125 characters are seen before people tap "more".` : `The first line is cut off after 125 characters. It has ${first.length}.`],
    [!/^(#|\p{Extended_Pictographic}|hi\b|hello\b|hey\b|namaste\b|नमस्ते|नमस्कार)/iu.test(t), "Begin with the strongest point, not with a greeting, a hashtag or an emoji."],
    [tags.length >= 1 && tags.length <= 5, tags.length > 5 ? `${tags.length} hashtags. Instagram allows 5.` : tags.length ? `${tags.length} ${tags.length === 1 ? "hashtag" : "hashtags"}. Up to 5 is right.` : "Add 3 to 5 fitting hashtags at the end."],
    [!/https?:\/\/|www\./i.test(t), "A web address can't be pressed in an Instagram caption. Put it in the profile."],
    [/\b(comment|save|share|send|dm|message|call|apply|follow|tag)\b|कमेन्ट|सेयर|सेभ|पठा|मेसेज|सम्पर्क|आवेदन|फलो|कल गर/iu.test(t), "Ask for one thing: save it, send it to a friend, or write a message."],
  ];
}
export const SECONDS = [15, 30, 45, 60, 90, 120, 180];
const said = (s) => (s < 60 ? `${s} seconds` : s === 60 ? "1 minute" : s % 60 ? `${Math.floor(s / 60)} and a half minutes` : `${s / 60} minutes`);
/** 0 is first, so the length follows the script unless somebody chooses another. */
export const LENGTHS = [[0, "As long as the script needs"], ...SECONDS.map((s) => [s, said(s)])];
export const lengthOf = (v) => (v.seconds ? `${v.seconds} seconds` : "length follows the script");
/** About how long a script takes when it is spoken. */
export const spokenSeconds = (text) => Math.round(text.split(/\s+/).filter((w) => /[\p{L}\p{N}]/u.test(w)).length / 1.9);
export const PLATFORMS = { tiktok: "TikTok", instagram: "Instagram", facebook: "Facebook", youtube: "YouTube" };
/** Tone and words for one post on Facebook or Instagram. */
export const postStateOf = (p) => ({ waiting: ["none", "Waiting for its time"], sending: ["run", "Going up"], checking: ["run", "Meta is preparing it"], publishing: ["run", "Going online"], posted: ["ok", "Online"], failed: ["bad", "Not posted"], stopped: ["none", "Stopped"] })[p.state] ?? ["none", p.state];
export const postGoing = (v) => v.posts.some((p) => ["sending", "checking", "publishing"].includes(p.state) || (p.state === "waiting" && new Date(p.due_at) - Date.now() < 120_000));
export const BLANK = { title: "", kind: "story", look: "blox", voice: "people", language: "ne", seconds: 0, idea: "" };

export const ABOUT = { voice: "Voice", pictures: "Pictures", words: "Words on screen", sound: "Music and sound", story: "Story", other: "Other" };
export const SCORES = { start: "First 3 seconds", voice: "Voice", pictures: "Pictures", story: "Story" };
export const clock = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, "0")}`;
/** The points the studio's own check gives, before a person looks. */
export const CHECKED = { hook: "First 3 seconds", pictures: "Pictures", match: "Pictures fit the words", story: "Story", voice: "Clear words", brand: "Packrs branding" };
/** Tone and words for that check. */
export const checkedAs = (r) => (r.score >= 9 ? ["ok", "Passed the check"] : r.score >= 7.5 ? ["warn", "Good, but not 9 yet"] : ["bad", "Not good enough yet"]);
/** Out of 10, once all four parts have points. */
export function scoreOf(score) {
  const all = Object.keys(SCORES).map((k) => score?.[k]);
  return all.every(Boolean) ? (all.reduce((a, b) => a + b, 0) / all.length) * 2 : null;
}
/** Does the studio computer make this one without a person? null: it hasn't said what it can do. */
export const byItself = (v, can) => (can ? ["kind", "look", "voice", "language"].every((k) => can[k]?.includes(v[k])) : null);

/** Tone and words for where a video is. */
export function videoStateOf(v) {
  if (v.state === "uploading") return ["none", "Upload not finished"];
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
