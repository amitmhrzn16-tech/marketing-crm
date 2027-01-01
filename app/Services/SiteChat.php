<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadStatus;
use App\Models\Agent;
use App\Models\AgentCase;
use App\Models\ContactStop;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Services\LeadAgent\LeadAgent;
use App\Services\LeadAgent\Report;
use App\Services\LeadAgent\WebsiteRates;
use Illuminate\Support\Facades\DB;

/**
 * The Lead agent in the chat on the website. Only somebody who writes there gets an answer,
 * and only there. When a talk goes quiet the team gets a report in Slack, and who left a
 * number to be called becomes a lead. No automation starts.
 */
final class SiteChat
{
    /** Quiet this long and the talk is over. A complaint doesn't wait that long. */
    private const QUIET = 10;

    private const QUIET_SERIOUS = 2;

    /** More messages than this in one talk get no more answers. */
    private const MOST = 80;

    public function __construct(private readonly SlackNotifier $slack) {}

    /** @return array{reply:?string, taps:list<string>, stage:string}|null null: the chat is switched off */
    public function hear(string $visitor, string $text, ?string $page): ?array
    {
        $agent = Agent::lead();
        if (! $agent->site_chat) {
            return null;
        }
        $rates = WebsiteRates::book($agent->sop);

        return DB::transaction(function () use ($agent, $rates, $visitor, $text, $page) {
            $case = AgentCase::query()->firstOrCreate(['visitor' => $visitor], ['agent_id' => $agent->id, 'page' => $page, 'state' => ['place' => 'site'] + LeadAgent::START]);
            $case = AgentCase::query()->lockForUpdate()->find($case->id);
            $before = $case->state;
            if ($case->messages()->count() >= self::MOST) {
                return ['reply' => null, 'taps' => [], 'stage' => 'person'];
            }
            $a = (new LeadAgent($agent->sop, $rates))->answer($before, $text);
            $case->say('in', $text);
            if ($a['reply'] !== null) {
                $case->say('out', $a['reply']);
            }
            // A "thank you" after the report isn't worth a second one.
            $news = fn (array $s) => [$s['known'] ?? [], $s['flags'] ?? [], $s['stage'] ?? '', $s['wants'] ?? false];
            $case->update(['state' => $a['state'], 'stage' => $a['state']['stage'], 'why' => $a['why'] ?? $case->why] + ($news($before) === $news($a['state']) ? [] : ['reported_at' => null]));
            $case->touch();

            return ['reply' => $a['reply'], 'taps' => $a['taps'], 'stage' => $a['state']['stage']];
        });
    }

    /** Tells the team about each talk that went quiet, once. @return int how many */
    public function reportQuiet(): int
    {
        $told = 0;
        $due = AgentCase::query()->whereNotNull('visitor')->whereNull('reported_at')->where('updated_at', '<=', now()->subMinutes(self::QUIET_SERIOUS))->orderBy('id')->limit(50)->get();
        foreach ($due as $case) {
            $report = Report::of($case->state, $case->messages()->get(['way', 'text'])->toArray());
            if ($report['serious'] === [] && $case->updated_at->gt(now()->subMinutes(self::QUIET))) {
                continue;
            }
            // Marked first: two at once must not tell it twice. Not touched, or it would look like a new message.
            if (AgentCase::query()->whereKey($case->id)->whereNull('reported_at')->where('updated_at', $case->updated_at)->toBase()->update(['reported_at' => now()]) === 0) {
                continue;
            }
            if (! $report['lead']) {
                continue;
            }
            $this->keep($case, $report);
            $this->slack->notifyChat($report, $case);
            $told++;
        }

        return $told;
    }

    /** Who left a number for a call is a lead, or joins the lead that has it already. */
    private function keep(AgentCase $case, array $report): void
    {
        $k = $case->state['known'] ?? [];
        $number = AgentCase::numberOf($k['phone'] ?? null);
        if ($number === null || $case->lead_id !== null || isset($k['customer']) && ! ($case->state['wants'] ?? false)) {
            return;
        }
        if ($case->stage === 'stopped') {
            ContactStop::query()->firstOrCreate(['phone' => $number], ['how' => 'Wrote STOP in the chat on the website', 'created_at' => now()]);

            return;
        }
        DB::transaction(function () use ($case, $report, $k, $number) {
            $lead = Lead::query()->whereIn('phone', [$number, "977{$number}", "+977{$number}", "0{$number}"])->orderBy('id')->first()
                ?? Lead::withoutEvents(fn () => Lead::create(['name' => $k['shop'] ?? "Website chat {$number}", 'phone' => $number, 'source' => 'website_chat', 'source_handle' => "chat:{$case->id}",
                    'location_label' => $k['pickup'] ?? null, 'status' => LeadStatus::New, 'notes' => $report['summary']]));
            LeadActivity::create(['lead_id' => $lead->id, 'type' => 'website_chat', 'field' => 'website', 'to_value' => mb_substr("{$report['heat']}: {$report['summary']}", 0, 250), 'created_at' => now()]);
            // A lead has one case. Where it has one, the talk stays by itself and the lead's history tells of it.
            if (AgentCase::query()->where('lead_id', $lead->id)->doesntExist()) {
                $case->timestamps = false;
                $case->update(['lead_id' => $lead->id, 'agreed_at' => $case->messages()->where('way', 'in')->max('created_at'), 'agreed_how' => 'Left this number for a call in the chat on the website']);
            }
        });
    }
}
