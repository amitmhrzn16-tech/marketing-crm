/** What the Lead agent's page works out by itself. */

export const MODES = [
  { key: "off", name: "Off", about: "Writes nothing for leads. You can still try it here." },
  { key: "practice", name: "Practice", about: "Writes a first answer for each website lead. Nobody is sent anything." },
  { key: "test", name: "Test phone", about: "Not built yet." },
  { key: "live", name: "Live", about: "Not built yet." },
];

export const STAGES = {
  asking: ["run", "Talking"],
  ready: ["ok", "Ready for a pickup"],
  person: ["warn", "For a person"],
  later: ["", "Not now"],
  stopped: ["bad", "STOP"],
};

const KNOWN = [["phone", "Mobile"], ["shop", "Shop"], ["problem", "Problem"], ["pickup", "Pickup place"], ["per_day", "Parcels a day"], ["goods", "Sells"], ["how", "Who delivers now"], ["goes", "Sends"], ["prices", "Prices given"], ["said", "Also wrote"]];

/** What the agent has noted so far, the most useful first. */
export const knownOf = (known) => KNOWN.filter(([k]) => known?.[k]).map(([k, name]) => [name, known[k]]);

/** The result of the made-up chats in one sentence. */
export function resultWords(r) {
  const prices = r.wrong_prices === 0 ? `all ${r.prices} prices match the price list` : `${r.wrong_prices} ${r.wrong_prices === 1 ? "chat has" : "chats have"} a price that isn't the list's`;
  return `${r.right} of ${r.chats} chats went as they should, and ${prices}.`;
}

/** Everything typed is the same as what is saved. */
export const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
