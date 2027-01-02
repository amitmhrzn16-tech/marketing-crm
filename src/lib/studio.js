/** The words of the "Ideas and scripts" page. */
import { KINDS, LANGUAGES, PLATFORMS, SECONDS } from "./videos.js";

const pick = (label, all) => ({ label, all });
const LENGTHS = Object.fromEntries(SECONDS.map((s) => [s, `${s} seconds`]));
export const HELP = {
  ideas: { name: "Find ideas", about: "What people watch most this month, and ten new videos made from it.", takes: "about 3 to 10 minutes",
    blank: { about: "", sort: "mix", where: "np" }, pick: { sort: pick("Kind", { mix: "A mix", song: "Songs", story: "Stories", lesson: "Lessons" }), where: pick("Who watches", { np: "Nepal", in: "India", all: "Everywhere" }) },
    text: { key: "about", label: "Anything special? You can leave it empty", hint: "Dashain, small shops, sending parcels home", most: 400 } },
  script: { name: "Write a script", about: "Every spoken line, with what the viewer sees.", takes: "about 1 minute",
    blank: { about: "", sort: "story", language: "ne", seconds: 60 }, pick: { sort: pick("Kind", KINDS), language: pick("Language", LANGUAGES), seconds: pick("Length", LENGTHS) },
    text: { key: "about", label: "What is it about?", hint: "A rider brings medicine through the rain at night", most: 3000, must: true } },
  caption: { name: "Write a caption", about: "Three captions to choose from, with hashtags.", takes: "about 1 minute",
    blank: { about: "", platform: "instagram", language: "ne" }, pick: { platform: pick("Where", PLATFORMS), language: pick("Language", LANGUAGES) },
    text: { key: "about", label: "What happens in the video?", hint: "A bride's sari arrives just before the wedding", most: 2000, must: true } },
  study: { name: "Study a video", file: true, about: "Why a video works, what is weak, and openings you can test.", takes: "about 1 to 10 minutes",
    blank: { link: "" }, pick: {}, text: { key: "link", label: "Link to the video", hint: "https://www.instagram.com/reel/...", most: 500, must: true, line: true } },
};

/** Files the studio can study. The server checks the same. */
export const FILES = ".mp4,.mov,.m4v,.webm,.mkv";
export const MOST_MB = 300;
/** What is wrong with a chosen file, or nothing. */
export function fileTrouble(f) {
  if (!FILES.split(",").some((x) => f.name.toLowerCase().endsWith(x))) return "Choose an MP4, MOV, WebM or MKV video.";
  if (!f.size) return "This file is empty.";
  return f.size > MOST_MB * 1_048_576 ? `The video is larger than ${MOST_MB} MB. Choose a smaller one.` : "";
}

const PIECE = 900 * 1024; // under the 1 MB that many web servers allow
/** Sends a file in pieces. After a broken connection it goes on where the site stopped. post(at, piece) gives { have }. */
export async function sendFile(file, post, tell, wait = (ms) => new Promise((r) => setTimeout(r, ms))) {
  for (let at = 0, bad = 0; at < file.size; ) {
    try {
      at = (await post(at, file.slice(at, at + PIECE))).have;
      bad = 0;
      tell(Math.floor((at / file.size) * 100));
    } catch (e) {
      const have = e.status === 409 ? e.body?.have : undefined;
      if (Number.isInteger(have) && have !== at) at = have;
      else if ((!e.status || e.status === 429 || e.status >= 500) && ++bad <= 6) await wait(1500 * bad);
      else throw e;
    }
  }
}

export const taskStateOf = (t) => ({ uploading: ["none", "Upload not finished"], waiting: ["none", "Waiting for the studio computer"], working: ["run", "Working on it"], done: ["ok", "Ready"], failed: ["bad", "Didn't work"] }[t.state] ?? ["none", t.state]);
export const titleOf = (t) => t.ask.about || t.ask.link || t.ask.file?.name || HELP[t.kind]?.name;
