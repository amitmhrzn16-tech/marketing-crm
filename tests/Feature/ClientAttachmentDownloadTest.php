<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\ClientAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The client attachment download route streams the file through /api (so the
 * SPA catch-all in routes/web.php never intercepts it) and reads from the
 * public disk directly (so it does not depend on the public/storage symlink).
 */
class ClientAttachmentDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function makeAttachment(Client $client, User $user): ClientAttachment
    {
        $path = UploadedFile::fake()->create('contract.pdf', 12, 'application/pdf')
            ->store("client-attachments/{$client->id}", 'public');

        return ClientAttachment::create([
            'client_id' => $client->id,
            'user_id' => $user->id,
            'original_name' => 'contract.pdf',
            'path' => $path,
            'mime' => 'application/pdf',
            'size_bytes' => 12,
        ]);
    }

    private function client(): Client
    {
        return Client::create(['name' => 'Acme', 'mobile' => '9800000001', 'email' => 'a@acme.test']);
    }

    public function test_authenticated_user_can_view_an_attachment_inline(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['role' => UserRole::Admin]);
        Sanctum::actingAs($user);

        $client = $this->client();
        $att = $this->makeAttachment($client, $user);

        $res = $this->get("/api/clients/{$client->id}/attachments/{$att->id}");

        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('inline', (string) $res->headers->get('content-disposition'));
    }

    public function test_download_requires_authentication(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['role' => UserRole::Admin]);
        $client = $this->client();
        $att = $this->makeAttachment($client, $user);

        $this->getJson("/api/clients/{$client->id}/attachments/{$att->id}")->assertUnauthorized();
    }

    public function test_attachment_of_another_client_is_not_accessible(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['role' => UserRole::Admin]);
        Sanctum::actingAs($user);

        $owner = $this->client();
        $att = $this->makeAttachment($owner, $user);
        $other = Client::create(['name' => 'Other', 'mobile' => '9800000002', 'email' => 'b@x.test']);

        // Same attachment id, but scoped under a different client → 404.
        $this->get("/api/clients/{$other->id}/attachments/{$att->id}")->assertNotFound();
    }
}
