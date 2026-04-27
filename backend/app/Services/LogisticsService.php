<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ParcelSyncMode;
use App\Models\Lead;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Fetches real-time parcel + revenue data from an external logistics provider.
 * Designed so callers get a clean success/failure boolean plus an error string
 * that can surface directly in the UI.
 */
final class LogisticsService
{
    public function __construct(
        private readonly string $baseUrl = '',
        private readonly string $apiKey  = '',
    ) {
    }

    public static function fromConfig(): self
    {
        return new self(
            baseUrl: (string) config('services.logistics.base_url'),
            apiKey:  (string) config('services.logistics.api_key'),
        );
    }

    /**
     * @return array{ok:bool, parcels?:int, revenue?:float, error?:string}
     */
    public function sync(Lead $lead): array
    {
        if ($lead->parcel_sync_mode !== ParcelSyncMode::Api) {
            return ['ok' => false, 'error' => 'Lead is in Manual mode — toggle to API first.'];
        }

        if (!$lead->logistics_external_id) {
            return ['ok' => false, 'error' => 'No logistics_external_id set on this lead.'];
        }

        if ($this->baseUrl === '' || $this->apiKey === '') {
            return ['ok' => false, 'error' => 'Logistics API not configured.'];
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->acceptJson()
                ->timeout(10)
                ->retry(2, 300, throw: false)
                ->get(rtrim($this->baseUrl, '/') . "/clients/{$lead->logistics_external_id}/summary")
                ->throw();

            $data     = $response->json();
            $parcels  = (int) ($data['total_parcels'] ?? 0);
            $revenue  = (float) ($data['revenue']       ?? 0);

            $lead->forceFill([
                'total_parcels'          => $parcels,
                'revenue_earned'         => $revenue,
                'parcel_last_synced_at'  => now(),
                'parcel_last_sync_error' => null,
            ])->save();

            return ['ok' => true, 'parcels' => $parcels, 'revenue' => $revenue];
        } catch (ConnectionException $e) {
            return $this->fail($lead, 'Logistics API is unreachable.', $e);
        } catch (RequestException $e) {
            $status = $e->response?->status();
            return $this->fail($lead, "Logistics API returned HTTP {$status}.", $e);
        } catch (\Throwable $e) {
            return $this->fail($lead, 'Unexpected logistics error.', $e);
        }
    }

    private function fail(Lead $lead, string $message, \Throwable $e): array
    {
        Log::warning('logistics.sync_failed', [
            'lead_id' => $lead->id,
            'message' => $message,
            'error'   => $e->getMessage(),
        ]);

        $lead->forceFill(['parcel_last_sync_error' => $message])->save();

        return ['ok' => false, 'error' => $message];
    }
}
