<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AgentCase;
use App\Models\ContactStop;
use App\Models\SlackConfig;
use App\Services\LeadAgent\Examples;
use App\Services\LeadAgent\LeadAgent;
use App\Services\LeadAgent\Opener;
use App\Services\LeadAgent\RateBook;
use App\Services\LeadAgent\Report;
use App\Services\LeadAgent\Sop;
use App\Services\LeadAgent\WebsiteRates;
use App\Support\WebsiteKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Agents > Lead agent: its SOP page, its switches, the practice chat, first messages and the cases. It sends nothing. */
class LeadAgentController extends Controller
{
    /** GET /admin/agents/lead */
    public function index(Request $request): JsonResponse
    {
        $agent = Agent::lead();
        $rates = WebsiteRates::rows();
        $cases = AgentCase::query()->whereNotNull('lead_id')->whereHas('messages', fn ($q) => $q->where('outside_id', 'like', 'website:%'))->with(['lead:id,name,phone', 'messages'])->latest('updated_at')->limit(30)->get();
        $stops = ContactStop::query()->whereIn('phone', $cases->map(fn ($c) => AgentCase::numberOf($c->lead->phone))->filter())->pluck('phone')->all();

        return response()->json([
            'mode' => $agent->mode, 'site_chat' => $agent->site_chat, 'chat_count' => count(Examples::all()), 'version' => $agent->version, 'sop' => $agent->sop, 'first' => Sop::first(),
            'rates' => ['places' => RateBook::read($rates['rows'], $agent->sop['valley'])->count(), 'at' => $rates['at'], 'problem' => $rates['problem']],
            'website_on' => WebsiteKey::get() !== '', 'slack_on' => $this->slackOn(),
            'changes' => $agent->changes()->with('user:id,name')->limit(20)->get()->map(fn ($c) => ['id' => $c->id, 'what' => $c->what, 'version' => $c->version, 'by' => $c->user?->name ?? 'Somebody', 'at' => $c->created_at, 'sop' => $c->sop]),
            'cases' => $cases->map(fn (AgentCase $c) => $this->chat($c) + ['lead' => $c->lead->only(['id', 'name']), 'agreed_at' => $c->agreed_at, 'agreed_how' => $c->agreed_how, 'stopped' => in_array(AgentCase::numberOf($c->lead->phone), $stops, true)]),
            'talks' => AgentCase::query()->whereNotNull('visitor')->with('messages')->latest('updated_at')->limit(30)->get()
                ->map(fn (AgentCase $c) => $this->chat($c) + $c->only(['page', 'reported_at', 'lead_id', 'updated_at']) + ['report' => Report::of($c->state, $c->messages->toArray())]),
            // Made up, until marketing has read real shops' pages.
            'shops' => array_map(fn ($x) => $x + ['opener' => Opener::for($agent->sop, RateBook::read($rates['rows'], $agent->sop['valley']), $x['name'], $x['problems'], $x['asks'], $x['site'])], json_decode((string) file_get_contents(resource_path('agents/sample-shops.json')), true, 512, JSON_THROW_ON_ERROR)),
            'practice' => AgentCase::query()->whereNull('lead_id')->whereNull('visitor')->where('user_id', $request->user()->id)->with('messages')->latest('id')->limit(5)->get()->map(fn ($c) => $this->chat($c)),
        ]);
    }

    private function chat(AgentCase $c): array
    {
        return $c->only(['id', 'stage', 'why']) + ['known' => $c->state['known'] ?? [], 'taps' => $c->state['taps'] ?? [], 'place' => $c->state['place'] ?? 'whatsapp', 'messages' => $c->messages->map->only(['id', 'way', 'text', 'created_at'])];
    }

    /** PUT /admin/agents/lead: the whole page. Who saves over somebody else's newer one is told. */
    public function save(Request $request): JsonResponse
    {
        $pair = fn (string $at, int $max = 300) => ["{$at}.en" => ['required', 'string', "max:{$max}"], "{$at}.ne" => ['required', 'string', "max:{$max}"]];
        $d = $request->validate([
            'version' => ['required', 'integer'],
            'sop.problems' => ['required', 'array', 'size:'.count(Sop::first()['problems'])],
            'sop.problems.*.key' => ['required', 'distinct', Rule::in(array_column(Sop::first()['problems'], 'key'))],
            'sop.problems.*.name' => ['required', 'string', 'max:60'],
            'sop.problems.*.words' => ['nullable', 'string', 'max:300'],
            'sop.talk' => ['required', 'array', 'size:'.count(Sop::first()['talk'])],
            'sop.talk.*.key' => ['required', 'distinct', Rule::in(array_column(Sop::first()['talk'], 'key'))],
            'sop.talk.*.name' => ['required', 'string', 'max:60'],
            'sop.talk.*.words' => ['nullable', 'string', 'max:300'],
            'sop.problems.*.hook.en' => ['nullable', 'string', 'max:300'],
            'sop.problems.*.hook.ne' => ['nullable', 'string', 'max:300'],
            'sop.steps' => ['required', 'array', 'size:4'],
            'sop.steps.*.key' => ['required', 'distinct', Rule::in(['shop', 'pickup', 'per_day', 'goods'])],
            'sop.steps.*.on' => ['required', 'boolean'],
            'sop.facts' => ['present', 'array', 'max:30'],
            'sop.facts.*.name' => ['required', 'string', 'max:60'],
            'sop.facts.*.words' => ['required', 'string', 'max:300'],
            'sop.hand_over' => ['present', 'array', 'max:30'],
            'sop.hand_over.*.why' => ['required', 'string', 'max:80'],
            'sop.hand_over.*.words' => ['required', 'string', 'max:300'],
            'sop.valley.base' => ['required', 'integer', 'min:1', 'max:5000'],
            'sop.valley.up_to_kg' => ['required', 'integer', 'min:1', 'max:30'],
            'sop.valley.extra_kg' => ['required', 'integer', 'min:0', 'max:5000'],
            'sop.person' => ['required', 'array'],
            'sop.person.name' => ['nullable', 'string', 'max:60'],
            'sop.person.phone' => ['nullable', 'string', 'regex:/^[0-9+][0-9 \-]{6,18}$/'],
            'sop.hours.always' => ['required', 'boolean'],
            'sop.hours.from' => ['required', 'date_format:H:i'],
            'sop.hours.to' => ['required', 'date_format:H:i', 'different:sop.hours.from'],
            'sop.most_replies' => ['required', 'integer', 'min:3', 'max:60'],
        ] + $pair('sop.greeting') + $pair('sop.steps.*') + $pair('sop.facts.*') + $pair('sop.problems.*.answer') + $pair('sop.talk.*'), ['sop.person.phone.regex' => "The person's phone is digits only, like 98XXXXXXXX."]);
        $sop = $d['sop'];
        $sop['person'] = ['name' => (string) ($sop['person']['name'] ?? ''), 'phone' => (string) ($sop['person']['phone'] ?? '')];
        $texts = [$sop['greeting'], ...$sop['steps'], ...$sop['facts']];
        foreach ($sop['problems'] as &$p) {
            $p['words'] = (string) ($p['words'] ?? '');
            $p['hook'] = ['en' => (string) ($p['hook']['en'] ?? ''), 'ne' => (string) ($p['hook']['ne'] ?? '')];
            array_push($texts, $p['hook'], $p['answer']);
        }
        foreach ($sop['talk'] as &$t) {
            $t['words'] = (string) ($t['words'] ?? '');
            $texts[] = $t;
        }
        unset($p, $t);
        foreach ($texts as $x) {
            foreach (['en', 'ne'] as $lang) {
                if (($wrong = Sop::wrong($x[$lang])) !== null) {
                    throw ValidationException::withMessages(['sop' => "\"{$x[$lang]}\" can't be saved. {$wrong}"]);
                }
            }
        }

        $taken = DB::transaction(function () use ($d, $sop, $request) {
            $agent = Agent::query()->lockForUpdate()->find(Agent::lead()->id);
            if ($agent->version !== $d['version']) {
                return true;
            }
            if ($agent->changes()->doesntExist()) {
                $agent->note('The page as it started', null);
            }
            $agent->update(['sop' => $sop, 'version' => $agent->version + 1]);
            $agent->note('Changed the page', $request->user()->id);

            return false;
        });
        abort_if($taken, 409, 'Somebody saved this page meanwhile. Load it again, then make your change.');

        return $this->index($request);
    }

    /** PATCH /admin/agents/lead: off or practice. The other two aren't built, so they can't be chosen. */
    public function mode(Request $request): JsonResponse
    {
        $mode = $request->validate(['mode' => ['required', Rule::in(Agent::MODES)]], ['mode.in' => 'Only Off and Practice are built. Sending needs its own go-ahead.'])['mode'];
        $agent = Agent::lead();
        if ($agent->mode !== $mode) {
            $agent->update(['mode' => $mode]);
            $agent->note($mode === 'off' ? 'Switched off' : 'Switched to Practice', $request->user()->id);
        }

        return $this->index($request);
    }

    /** PATCH /admin/agents/lead/site-chat: whether it answers in the chat on the website. */
    public function siteChat(Request $request): JsonResponse
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        $agent = Agent::lead();
        if ($agent->site_chat !== $on) {
            $agent->update(['site_chat' => $on]);
            $agent->note($on ? 'Switched on the website chat' : 'Switched off the website chat', $request->user()->id);
        }

        return $this->index($request);
    }

    /** POST /admin/agents/lead/website-link: a new link for the website's admin. It is shown this once. */
    public function websiteLink(Request $request): JsonResponse
    {
        $link = WebsiteKey::make();
        Agent::lead()->note('Made a link for the website', $request->user()->id);

        return response()->json(['link' => $link]);
    }

    private function slackOn(): bool
    {
        $c = SlackConfig::find('marketing');

        return $c !== null && $c->enabled && filled($c->webhook_url) && in_array('chat.finished', $c->events ?? [], true);
    }

    /** POST /admin/agents/lead/opener: a practice chat as it stands after the first message to one of the made-up shops. */
    public function opener(Request $request): JsonResponse
    {
        $d = $request->validate(['shop' => ['required', 'string', 'max:60'], 'site' => ['nullable', 'string', 'max:20'], 'lang' => ['required', Rule::in(['en', 'ne'])],
            'problems' => ['present', 'array', 'max:20'], 'problems.*' => ['integer', 'min:0'], 'asks' => ['present', 'array', 'max:20'], 'asks.*' => ['integer', 'min:0']]);
        $agent = Agent::lead();
        $o = Opener::for($agent->sop, WebsiteRates::book($agent->sop), $d['shop'], $d['problems'], $d['asks'], $d['site'] ?? null);
        $case = AgentCase::create(['agent_id' => $agent->id, 'user_id' => $request->user()->id, 'state' => Opener::state($o['about'], $d['shop'], $d['lang'])]);
        $case->say('out', $o[$d['lang']]);

        return response()->json($this->chat($case->load('messages')));
    }

    /** POST /admin/agents/lead/practice: the next message of a made-up lead. */
    public function practise(Request $request): JsonResponse
    {
        $d = $request->validate(['chat_id' => ['nullable', 'integer'], 'place' => ['nullable', Rule::in(['whatsapp', 'site'])], 'text' => ['required', 'string', 'max:1000']]);
        $agent = Agent::lead();
        $case = filled($d['chat_id'] ?? null) ? $this->mine($request, (int) $d['chat_id'])
            : AgentCase::create(['agent_id' => $agent->id, 'user_id' => $request->user()->id, 'state' => ['place' => $d['place'] ?? 'whatsapp'] + LeadAgent::START]);
        $a = (new LeadAgent($agent->sop, WebsiteRates::book($agent->sop)))->answer($case->state, $d['text']);
        $case->say('in', $d['text']);
        $case->say($a['reply'] === null ? 'note' : 'out', $a['reply'] ?? "Writes nothing. {$a['why']}.");
        if ($a['reply'] !== null && ! $this->open($agent->sop)) {
            $case->say('note', "It's outside its hours now, so this would wait until {$agent->sop['hours']['from']}.");
        }
        $case->update(['state' => $a['state'], 'stage' => $a['state']['stage'], 'why' => $a['why']]);

        return response()->json($this->chat($case->load('messages')) + ['report' => Report::of($case->state, $case->messages->toArray())]);
    }

    private function open(array $sop): bool
    {
        ['always' => $always, 'from' => $from, 'to' => $to] = $sop['hours'];
        $now = now('Asia/Kathmandu')->format('H:i');

        return $always || ($from < $to ? $now >= $from && $now < $to : $now >= $from || $now < $to);
    }

    /** DELETE /admin/agents/lead/practice/{case} */
    public function clear(Request $request, int $case): JsonResponse
    {
        $this->mine($request, $case)->delete();

        return $this->index($request);
    }

    private function mine(Request $request, int $id): AgentCase
    {
        return AgentCase::query()->whereNull('lead_id')->whereNull('visitor')->where('user_id', $request->user()->id)->findOrFail($id);
    }

    /** POST /admin/agents/lead/examples: all the made-up chats with the page as it is saved now. */
    public function examples(): JsonResponse
    {
        $sop = Agent::lead()->sop;
        $rates = WebsiteRates::book($sop);
        abort_if($rates->count() === 0, 503, "The website's price list can't be read now. Try again in a few minutes.");

        return response()->json(Examples::run($sop, $rates));
    }

    /** PUT /admin/agents/cases/{case}/stop: marks a lead's number, or takes the mark off. */
    public function stop(Request $request, AgentCase $case): JsonResponse
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        $number = AgentCase::numberOf($case->lead?->phone);
        abort_if($number === null, 422, 'This case has no number.');
        if ($on) {
            ContactStop::query()->firstOrCreate(['phone' => $number], ['how' => 'Marked by a person here', 'user_id' => $request->user()->id, 'created_at' => now()]);
        } else {
            ContactStop::query()->where('phone', $number)->delete();
        }
        $case->say('note', ($on ? 'STOP marked by ' : 'STOP taken off by ').$request->user()->name);
        // Taken off, a person goes on with it: the agent doesn't start again by itself.
        $stage = $on ? 'stopped' : 'person';
        $case->update(['stage' => $stage, 'why' => $on ? 'Said STOP' : 'STOP was taken off', 'state' => ['stage' => $stage] + $case->state]);

        return $this->index($request);
    }
}
