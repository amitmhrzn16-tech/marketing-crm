/**
 * Words for an ad, made from fixed lines, and a look over any ad's words. Nothing is asked of a paid AI.
 *
 * Only what was checked stands in the lines: Rs 100 up to 3 kg inside the valley, most valley parcels the same
 * day, a parcel followed by mobile number on the website, and the money collected at the door in the valley.
 * They promise no day for the COD and no hour for the pickup, as app/Support/ShopMessage.php doesn't.
 *
 * The ways to build an ad are the usual ones, as claude-ads by Daniel Agrici lists them (MIT, docs/claude-ads-LICENSE.txt).
 */

/** What shops struggle with. Each line is [Nepali, English]. */
export const ABOUT = {
  late: {
    label: "Parcels come late",
    head: ["Valley ma dherai jaso usai din", "Mostly the same day in the valley"],
    ask: ["Customer le 'parcel kahile aaucha?' bhanera kati choti sodhyo?", "How often did a customer ask 'when does my parcel come?'"],
    cost: ["Dhilo parcel le ramro saman lai pani naramro review dincha.", "A late parcel gets a bad review for a good product."],
    was: ["Order aayo, parcel bholi, parsi, tyo bhanda parsi.", "The order came, the parcel went tomorrow, or the day after, or the day after that."],
    now: ["Order aayo, rider aayo, parcel gayo.", "The order came, the rider came, the parcel went."],
    fact: ["Packrs ma valley bhitra dherai jaso parcel usai din pugcha, 3 kg samma Rs 100.", "With Packrs most parcels inside the valley arrive the same day, at Rs 100 up to 3 kg."],
  },
  where: {
    label: "\"Where is my parcel?\"",
    head: ["Parcel kaha pugyo, customer aafai herne", "Customers see where the parcel is"],
    ask: ["'Mero parcel kata pugyo?' ko jawaf dida dida thaknu bhayo?", "Tired of answering 'where is my parcel?'"],
    cost: ["Tyo jawaf dine time ma arko order lina sakincha.", "In that time you could take another order."],
    was: ["Din bhari 'ek chin hai, rider lai sodhchu'.", "All day long 'one moment, I'll ask the rider'."],
    now: ["Customer le mobile number halcha, parcel dekhcha.", "The customer enters a mobile number and sees the parcel."],
    fact: ["Packrs ko website ma customer le mobile number halera parcel kaha pugyo herna milcha.", "On the Packrs website customers enter their mobile number and see where the parcel is."],
  },
  price: {
    label: "Nobody knows the delivery charge",
    head: ["Valley bhari eutai rate, Rs 100", "One rate in the valley, Rs 100"],
    ask: ["Delivery charge kati bhanera har choti calculator jhiknu huncha?", "Do you take out the calculator each time someone asks for the delivery charge?"],
    cost: ["Charge thaha nahuda customer cart mai adkincha.", "When the charge isn't clear, the customer stops at the cart."],
    was: ["Thau anusar charge, ani customer sanga lamo kura.", "A charge for each place, and a long talk with the customer."],
    now: ["Post mai lekhne: delivery Rs 100.", "Write it in the post: delivery Rs 100."],
    fact: ["Packrs ma valley bhari 3 kg samma eutai rate, Rs 100.", "Packrs has one rate across the valley, Rs 100 up to 3 kg."],
  },
  self: {
    label: "The shop delivers by itself",
    head: ["Tapai bechnus, hami puryauchau", "You sell, we deliver"],
    ask: ["Saman bechne tapai, scooter chalaune pani tapai?", "You sell the things, and you ride the scooter too?"],
    cost: ["Jam ma basda reply garna pardaina, order chutcha.", "You can't reply while you sit in traffic, and an order is lost."],
    was: ["Bihana packing, diuso delivery, beluka matra reply.", "Packing in the morning, delivery by day, replies only at night."],
    now: ["Tapai packing garnus, rider le puryaucha.", "You pack, the rider delivers."],
    fact: ["Packrs ko rider le valley ma parcel puryaucha ra paisa dhoka mai uthaucha.", "In the valley the Packrs rider delivers the parcel and collects the money at the door."],
  },
};

/** How to build it. `of` gives the lines in their order. */
export const WAYS = {
  problem: { label: "The problem first", when: "Good for shops that don't know Packrs.", of: (a) => [a.ask, a.cost, a.fact] },
  before: { label: "Before and after", when: "Good for a video or two pictures.", of: (a) => [["Pahila: ", "Before: "].map((w, i) => w + a.was[i]), ["Aba: ", "Now: "].map((w, i) => w + a.now[i]), a.fact] },
  plain: { label: "The offer first", when: "Good for shops that already look for a courier.", of: (a) => [a.fact, a.now] },
  proof: { label: "Proof first", when: "Good for people who saw you before. Needs a true number of yours.", of: (a) => [["[kati] online shop le Packrs bata parcel pathauchan.", "[how many] online shops send their parcels with Packrs."], a.fact, a.now] },
};

/** What the ad asks for, as its last line, and the message that stands ready in the chat. */
export const STEPS = {
  chats: { label: "Write on WhatsApp or Messenger", line: ["Message garnus, 'RATE' matra lekhe pugcha.", "Send us a message. Just 'RATE' is enough."], ready: ["Namaste! Malai Packrs ko rate pathaunus na.", "Hello! Please send me the Packrs rates."] },
  calls: { label: "Call", line: ["Ek choti call garnus, 2 minute ma rate bhanchau.", "Give us a call and we'll tell you the rate."], ready: null },
  leads: { label: "Fill in a form", line: ["Form ma number chodnus, baki hami herchau.", "Leave your number in the form and we do the rest."], ready: null },
};

export function adOf(about, way, step) {
  const a = ABOUT[about];
  const lines = [...WAYS[way].of(a), STEPS[step].line];
  const [ne, en] = [0, 1].map((i) => lines.map((l) => l[i]).join("\n\n"));
  return { ne, en, head: a.head, ready: STEPS[step].ready };
}

/** About what a phone shows of an ad before "See more". */
const SHOWN = 125;

const PROVE = /\b(guarantee[ds]?|guaranteed|100 ?%|fastest|cheapest|best|no\.? ?1|number one|number 1|sab ?bhanda|sabai bhanda|nepal kai|ekdam sasto|free|nishulka)\b|सबै भन्दा|सबैभन्दा|ग्यारेन्टी|निःशुल्क/giu;
const TIME = /\b(same[ -]?day|usai din|aajai|within \d+|\d+ ?(hours?|hrs?|ghanta|minutes?|minute|days?|din))\b/iu;
const STEP = { message: /\b(message|msg|whats ?app|messenger|inbox|dm|write to us)\b|मेसेज|म्यासेज/iu, call: /\b(call|phone)\b|फोन|कल /iu, form: /\bform\b|फारम/iu, site: /\b(website|link|www\.|\.com)\b/iu };
/** Meta refuses ads that say what somebody is or suffers from. */
const PERSON = /\b(are you|do you have|timi|tapai) (\w+ ){0,2}(broke|poor|in debt|fat|overweight|sick|ill|diabetic|depressed|divorced|jobless|unemployed|hindu|muslim|christian|garib|moto|birami)\b/iu;

/** [[tone, words]]: what to look at before an ad is paid for. "warn" is to fix, "run" is to check. */
export function lookOver(text) {
  const t = text.trim();
  if (!t) return [];
  const says = [];
  const first = t.split("\n")[0];
  if (/\[[^\]]*\]/.test(t)) says.push(["warn", "Something in [brackets] still has to be filled in."]);
  if (first.length > SHOWN) says.push(["warn", `The first line has ${first.length} letters. A phone shows about ${SHOWN} before "See more".`]);
  const asked = (of) => Object.values(STEP).filter((re) => re.test(of)).length;
  if (asked(t) === 0) says.push(["warn", "It doesn't say what to do next. End with one step, like \"send us a message\"."]);
  if (asked(t.split("\n").at(-1)) > 1) says.push(["warn", "It asks for several things at once. Keep the one you want most."]);
  const prove = [...new Set([...t.matchAll(PROVE)].map((m) => m[0].toLowerCase()))];
  if (prove.length) says.push(["warn", `Can you prove ${prove.map((w) => `"${w}"`).join(", ")}? If not, take it out. A true number works better.`]);
  if (PERSON.test(t)) says.push(["warn", "It says something personal about the reader. Meta can refuse that. Write about the shop or the parcel."]);
  if (/[A-Z]{4,}(\s+[A-Z]{3,}){2,}/.test(t) || /!{2,}/.test(t) || (t.match(/\p{Extended_Pictographic}/gu) ?? []).length > 4) says.push(["warn", "Capital letters, many exclamation marks or emojis look like spam."]);
  if (!/\d|[०-९]/.test(t)) says.push(["run", "No price or number in it. \"Rs 100\" says more than \"cheap\"."]);
  if (TIME.test(t)) says.push(["run", "It promises a time. Was that kept last week?"]);
  return says;
}
