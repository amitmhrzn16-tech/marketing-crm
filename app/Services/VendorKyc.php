<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\User;
use App\Models\VendorDetail;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A vendor's KYC: the fields of the DMS's own "Create KYC" form, typed here,
 * checked by an admin here, and then handed on by NewVendors.
 */
class VendorKyc
{
    public const DOCUMENTS = ['citizenship', 'national_id', 'passport', 'driving_license', 'voter_id'];

    /** @return array<string, list<string>> */
    public static function rules(bool $hasFile): array
    {
        $text = fn (int $max) => ['required', 'string', "max:{$max}"];

        return ['full_name' => $text(160), 'father_name' => $text(160), 'grandfather_name' => $text(160), 'gender' => ['required', 'in:male,female,other'],
            'nationality' => $text(80), 'occupation' => $text(120), 'address' => $text(255), 'current_address' => ['nullable', 'string', 'max:255'],
            'document_type' => ['required', 'in:'.implode(',', self::DOCUMENTS)], 'document_number' => ['nullable', 'string', 'max:100'], 'pan' => ['nullable', 'string', 'max:40'],
            'document' => [$hasFile ? 'nullable' : 'required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']];
    }

    public function save(Client $client, array $typed, ?UploadedFile $file, User $by): void
    {
        $d = $client->details()->firstOrCreate([]);
        $new = [];
        if ($file) {
            $path = 'vendor-kyc/'.$client->id.'-'.bin2hex(random_bytes(8));
            Storage::disk('local')->put($path, Crypt::encryptString($file->getContent()));
            $this->drop($d->kyc_file);
            $new = ['kyc_file' => $path, 'kyc_file_type' => $file->getMimeType()];
        }
        $pan = $typed['pan'] ?? null;
        unset($typed['document'], $typed['pan']);
        $d->update($new + ['kyc' => $typed, 'kyc_state' => VendorDetail::TO_CHECK, 'kyc_note' => null, 'kyc_by' => $by->id, 'kyc_sent' => null]);
        if ($pan) {
            $client->update(['pan_number' => $pan]);
        }
    }

    /** @return array{string, string} what the picture holds, and its type */
    public function document(VendorDetail $d): array
    {
        abort_unless($d->kyc_file && Storage::disk('local')->exists($d->kyc_file), 404, 'The picture of the document is missing. Add it again.');
        try {
            return [Crypt::decryptString(Storage::disk('local')->get($d->kyc_file)), $d->kyc_file_type ?: 'application/octet-stream'];
        } catch (DecryptException) {
            throw new HttpException(422, 'The picture can\'t be opened any more. Add it again.');
        }
    }

    public function drop(?string $path): void
    {
        if ($path && str_starts_with($path, 'vendor-kyc/')) {
            Storage::disk('local')->delete($path);
        }
    }
}
