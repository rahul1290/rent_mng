<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Tenant;
use App\Models\TenantDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DocumentService
{
    /**
     * Store a private tenant KYC document or photo.
     */
    public function uploadTenantDocument(
        Tenant $tenant,
        UploadedFile $file,
        string $documentType,
        int $uploadedBy,
        ?string $title = null
    ): TenantDocument {
        $disk = config('rental.private_disk', 'private');
        $extension = $file->getClientOriginalExtension() ?: 'bin';
        $filename = Str::uuid()->toString() . '.' . strtolower($extension);
        $directory = 'tenant-documents/' . $tenant->id;
        $storedPath = $file->storeAs($directory, $filename, $disk);

        if ($storedPath === false) {
            throw new DomainException('Failed to store tenant document securely.', 500);
        }

        $document = TenantDocument::create([
            'tenant_id' => $tenant->id,
            'document_type' => $documentType,
            'title' => $title ?: $file->getClientOriginalName(),
            'file_path' => $storedPath,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'file_size' => (int) $file->getSize(),
            'uploaded_by' => $uploadedBy,
        ]);

        if ($documentType === 'profile_photo') {
            $tenant->update(['profile_photo_path' => $storedPath]);
        }

        return $document;
    }

    /**
     * Store a private meter reading photograph.
     */
    public function uploadMeterPhoto(UploadedFile $file, int $meterId): string
    {
        $disk = config('rental.private_disk', 'private');
        $extension = $file->getClientOriginalExtension() ?: 'jpg';
        $filename = Str::uuid()->toString() . '.' . strtolower($extension);
        $storedPath = $file->storeAs('meter-photos/' . $meterId, $filename, $disk);

        if ($storedPath === false) {
            throw new DomainException('Failed to store meter reading photograph.', 500);
        }

        return $storedPath;
    }

    /**
     * Delete a tenant document from private storage and database.
     */
    public function deleteTenantDocument(TenantDocument $document): void
    {
        $disk = config('rental.private_disk', 'private');
        if ($document->file_path && Storage::disk($disk)->exists($document->file_path)) {
            Storage::disk($disk)->delete($document->file_path);
        }

        $tenant = $document->tenant;
        if ($tenant && $tenant->profile_photo_path === $document->file_path) {
            $tenant->update(['profile_photo_path' => null]);
        }

        $document->delete();
    }
}
