<?php

declare(strict_types=1);

namespace App\Services\LeadAgent;

use App\Enums\LeadStatus;
use App\Models\Agent;
use App\Models\AgentCase;
use App\Models\AgentMessage;
use App\Models\ContactStop;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Support\PhoneNormalizer;
use App\Support\VendorMatch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A pickup request from the website becomes a lead with one case. Typing the number into
 * that form is how the shop agreed to hear from us, so the day and the way are kept.
 * No automation starts and nobody is sent anything.
 */
final class WebsiteLeads
{
    /** @return array{lead_id:int, result:string} result: new, known (the number was a lead already) or repeat (this request came before) */
    public function take(array $b): array
    {
        $outside = "website:{$b['id']}";
        $mobile = PhoneNormalizer::canonical($b['phone']);
        $number = AgentCase::numberOf($b['phone']);

        // One after the other, or the same shop twice at once becomes two leads.
        return DB::transaction(function () use ($b, $outside, $mobile, $number) {
            $agent = Agent::query()->lockForUpdate()->find(Agent::lead()->id);
            $before = AgentMessage::query()->where('outside_id', $outside)->first();
            if ($before) {
                return ['lead_id' => (int) AgentCase::query()->whereKey($before->agent_case_id)->value('lead_id'), 'result' => 'repeat'];
            }
            $lead = $number === null ? null : Lead::query()->whereIn('phone', array_unique([$number, "977{$number}", "+977{$number}", "0{$number}", $b['phone']]))->orderBy('id')->first();
            $isNew = $lead === null;
            if ($isNew) {
                $lead = Lead::withoutEvents(fn () => Lead::create([
                    'name' => $b['name'], 'phone' => $number ?? $b['phone'], 'source' => 'website_pickup', 'source_handle' => $outside,
                    'location_label' => mb_substr((string) $b['address'], 0, 190), 'status' => LeadStatus::New, 'notes' => $b['notes'] ?? null,
                    // Without the visitor's address and browser, which nobody here needs.
                    'raw_scraped_payload' => array_diff_key($b, array_flip(['ip_address', 'user_agent'])),
                ]));
            }
            $at = rescue(fn () => Carbon::parse($b['submitted_at'] ?? 'now')->setTimezone(config('app.timezone')), now(), false);
            $at = $at->isFuture() ? now() : $at;
            LeadActivity::create(['lead_id' => $lead->id, 'type' => 'pickup_asked', 'field' => 'website', 'to_value' => mb_substr('Asked for a pickup on the website: '.$b['address'], 0, 250), 'created_at' => $at]);

            $case = AgentCase::query()->where('lead_id', $lead->id)->first();
            if ($case === null) {
                $case = AgentCase::create(['agent_id' => $agent->id, 'lead_id' => $lead->id, 'stage' => 'asking', 'state' => LeadAgent::START]);
            }
            // The last time they agreed, also when older requests are sent again later.
            if ($case->agreed_at === null || $at->gt($case->agreed_at)) {
                $case->update(['agreed_at' => $at, 'agreed_how' => 'Typed this number in the pickup form on the website']);
            }
            $case->say('in', $this->words($b), $outside);
            $this->draft($agent, $case, $lead, $b, $mobile, $number);

            return ['lead_id' => $lead->id, 'result' => $isNew ? 'new' : 'known'];
        });
    }

    private function draft(Agent $agent, AgentCase $case, Lead $lead, array $b, ?string $mobile, ?string $number): void
    {
        if ($case->stage !== 'asking' || $case->messages()->where('way', 'out')->exists()) {
            return;
        }
        $vendor = (new VendorMatch)->of(null, [$b['phone']]);
        $why = match (true) {
            ContactStop::query()->where('phone', $number)->exists() => 'Said STOP before, and now asked for a pickup',
            $mobile === null => 'The number is no Nepali mobile',
            $vendor !== null => "The number of {$vendor['vendor']}, a vendor already",
            filled($b['notes'] ?? null) => 'Wrote a note, so a person reads it first',
            default => null,
        };
        if ($why !== null) {
            $case->update(['stage' => 'person', 'why' => $why, 'state' => ['stage' => 'person', 'why' => $why] + $case->state]);

            return;
        }
        if ($agent->mode !== 'practice') {
            return;
        }
        $a = (new LeadAgent($agent->sop, new RateBook([], $agent->sop['valley'])))->first(['shop' => $b['name'], 'pickup' => $b['address'], 'per_day' => $b['avg_volume'] ?? null, 'goods' => $b['business_type'] ?? null]);
        if ($a['reply'] !== null) {
            $case->say('out', $a['reply']);
        }
        $case->update(['state' => $a['state'], 'stage' => $a['state']['stage'], 'why' => $a['why']]);
    }

    private function words(array $b): string
    {
        return implode("\n", array_filter([
            'Pickup request on the website',
            "Name: {$b['name']}", "Pickup place: {$b['address']}",
            filled($b['business_type'] ?? null) ? "Sells: {$b['business_type']}" : null,
            filled($b['avg_volume'] ?? null) ? "Parcels: {$b['avg_volume']}" : null,
            filled($b['notes'] ?? null) ? "Note: {$b['notes']}" : null,
        ]));
    }
}
