<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantDocument;
use App\Services\AdvanceService;
use App\Services\AuditService;
use App\Services\DocumentService;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TenantController extends Controller
{
    /**
     * @var AdvanceService
     */
    protected $advanceService;

    /**
     * @var DocumentService
     */
    protected $documentService;

    /**
     * @var ReportService
     */
    protected $reportService;

    /**
     * @var AuditService
     */
    protected $auditService;

    public function __construct(
        AdvanceService $advanceService,
        DocumentService $documentService,
        ReportService $reportService,
        AuditService $auditService
    ) {
        $this->advanceService = $advanceService;
        $this->documentService = $documentService;
        $this->reportService = $reportService;
        $this->auditService = $auditService;
    }

    public function index(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $query = Tenant::where('owner_id', $ownerId)
            ->with(['activeTenancy.room:id,room_number,floor_number,property_id', 'activeTenancy.room.property:id,name']);

        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->input('search')) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('full_name', 'like', $term)
                    ->orWhere('mobile', 'like', $term)
                    ->orWhere('alternate_mobile', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $tenants = $query->orderBy('full_name')->get()->map(function ($tenant) {
            return $this->formatTenant($tenant);
        });

        return $this->successResponse($tenants, 'Tenants retrieved.');
    }

    public function store(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $validated = $request->validate([
            'full_name' => 'required|string|max:150',
            'mobile' => 'required|string|max:20',
            'alternate_mobile' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
            'permanent_address' => 'nullable|string|max:1000',
            'aadhaar_number' => 'nullable|string|regex:/^\d{12}$/',
            'emergency_contact_name' => 'nullable|string|max:150',
            'emergency_contact_mobile' => 'nullable|string|max:20',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $tenant = new Tenant([
            'owner_id' => $ownerId,
            'full_name' => $validated['full_name'],
            'mobile' => $validated['mobile'],
            'alternate_mobile' => $validated['alternate_mobile'] ?? null,
            'email' => $validated['email'] ?? null,
            'permanent_address' => $validated['permanent_address'] ?? null,
            'emergency_contact_name' => $validated['emergency_contact_name'] ?? null,
            'emergency_contact_mobile' => $validated['emergency_contact_mobile'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
            'is_active' => true,
        ]);

        if (!empty($validated['aadhaar_number'])) {
            $tenant->setAadhaarNumber($validated['aadhaar_number']);
        }

        $tenant->save();

        $this->auditService->log('tenant.created', Tenant::class, $tenant->id, null, $this->formatTenant($tenant), null, $ownerId);

        return $this->successResponse($this->formatTenant($tenant), 'Tenant registered successfully.', 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::where('owner_id', $request->user()->id)
            ->with([
                'activeTenancy.room.property',
                'tenancies.room',
                'documents',
            ])
            ->findOrFail($id);

        $data = $this->formatTenant($tenant);
        $data['tenancies'] = $tenant->tenancies()->with('room.property:id,name')->orderByDesc('move_in_date')->get();
        $data['documents'] = $tenant->documents->map(function ($doc) {
            return $this->formatDocument($doc);
        });
        $data['payments'] = $tenant->payments()->with('room:id,room_number')->orderByDesc('payment_date')->orderByDesc('id')->limit(25)->get();
        $data['bills'] = $tenant->monthlyBills()->with('room:id,room_number')->orderByDesc('billing_year')->orderByDesc('billing_month')->limit(25)->get();

        return $this->successResponse($data, 'Tenant profile retrieved.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::where('owner_id', $request->user()->id)->findOrFail($id);

        $validated = $request->validate([
            'full_name' => 'sometimes|required|string|max:150',
            'mobile' => 'sometimes|required|string|max:20',
            'alternate_mobile' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
            'permanent_address' => 'nullable|string|max:1000',
            'aadhaar_number' => 'nullable|string|regex:/^\d{12}$/',
            'emergency_contact_name' => 'nullable|string|max:150',
            'emergency_contact_mobile' => 'nullable|string|max:20',
            'remarks' => 'nullable|string|max:1000',
            'is_active' => 'sometimes|boolean',
        ]);

        $old = $this->formatTenant($tenant);
        $tenant->fill(collect($validated)->except(['aadhaar_number'])->toArray());

        if (array_key_exists('aadhaar_number', $validated)) {
            $tenant->setAadhaarNumber($validated['aadhaar_number']);
        }

        $tenant->save();

        $this->auditService->log('tenant.updated', Tenant::class, $tenant->id, $old, $this->formatTenant($tenant->fresh()), null, $request->user()->id);

        return $this->successResponse($this->formatTenant($tenant->fresh('activeTenancy.room')), 'Tenant updated successfully.');
    }

    public function ledger(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::where('owner_id', $request->user()->id)->findOrFail($id);
        return $this->successResponse($this->reportService->tenantLedger($tenant), 'Tenant ledger retrieved.');
    }

    public function documents(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::where('owner_id', $request->user()->id)->findOrFail($id);
        $docs = $tenant->documents()->orderByDesc('created_at')->get()->map(function ($doc) {
            return $this->formatDocument($doc);
        });

        return $this->successResponse($docs, 'Tenant documents retrieved.');
    }

    public function uploadDocument(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::where('owner_id', $request->user()->id)->findOrFail($id);

        $validated = $request->validate([
            'document_type' => 'required|in:aadhaar_front,aadhaar_back,other,profile_photo',
            'title' => 'nullable|string|max:150',
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ]);

        $doc = $this->documentService->uploadTenantDocument(
            $tenant,
            $request->file('file'),
            $validated['document_type'],
            $request->user()->id,
            $validated['title'] ?? null
        );

        $this->auditService->log('tenant_document.uploaded', TenantDocument::class, $doc->id, null, $this->formatDocument($doc), null, $request->user()->id);

        return $this->successResponse($this->formatDocument($doc), 'Document uploaded securely.', 201);
    }

    public function downloadDocument(Request $request, int $documentId)
    {
        $ownerId = $request->user()->id;

        $document = TenantDocument::whereHas('tenant', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->findOrFail($documentId);

        $disk = config('rental.private_disk', 'private');
        if (!Storage::disk($disk)->exists($document->file_path)) {
            return $this->errorResponse('Document file not found in storage.', 404);
        }

        return Storage::disk($disk)->download($document->file_path, $document->original_filename);
    }

    public function deleteDocument(Request $request, int $documentId): JsonResponse
    {
        $ownerId = $request->user()->id;

        $document = TenantDocument::whereHas('tenant', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->findOrFail($documentId);

        $this->documentService->deleteTenantDocument($document);

        return $this->successResponse(null, 'Document deleted successfully.');
    }

    protected function formatTenant(Tenant $tenant): array
    {
        $pendingDues = (float) $tenant->monthlyBills()
            ->whereIn('status', ['finalized', 'partially_paid'])
            ->sum('remaining_balance');
        $advanceBalance = $this->advanceService->getBalance($tenant->id);

        return [
            'id' => $tenant->id,
            'full_name' => $tenant->full_name,
            'mobile' => $tenant->mobile,
            'alternate_mobile' => $tenant->alternate_mobile,
            'email' => $tenant->email,
            'permanent_address' => $tenant->permanent_address,
            'masked_aadhaar' => $tenant->masked_aadhaar,
            'has_aadhaar' => !empty($tenant->aadhaar_last4),
            'emergency_contact_name' => $tenant->emergency_contact_name,
            'emergency_contact_mobile' => $tenant->emergency_contact_mobile,
            'remarks' => $tenant->remarks,
            'is_active' => (bool) $tenant->is_active,
            'current_room' => $tenant->activeTenancy && $tenant->activeTenancy->room ? [
                'tenancy_id' => $tenant->activeTenancy->id,
                'room_id' => $tenant->activeTenancy->room->id,
                'room_number' => $tenant->activeTenancy->room->room_number,
                'floor_number' => $tenant->activeTenancy->room->floor_number,
                'monthly_rent' => (float) $tenant->activeTenancy->monthly_rent,
                'move_in_date' => $tenant->activeTenancy->move_in_date ? $tenant->activeTenancy->move_in_date->toDateString() : null,
            ] : null,
            'pending_dues' => round($pendingDues, 2),
            'advance_balance' => round($advanceBalance, 2),
            'created_at' => $tenant->created_at ? $tenant->created_at->toIso8601String() : null,
        ];
    }

    protected function formatDocument(TenantDocument $doc): array
    {
        return [
            'id' => $doc->id,
            'tenant_id' => $doc->tenant_id,
            'document_type' => $doc->document_type,
            'title' => $doc->title,
            'original_filename' => $doc->original_filename,
            'mime_type' => $doc->mime_type,
            'file_size' => $doc->file_size,
            'download_url' => url('/api/documents/' . $doc->id . '/download'),
            'created_at' => $doc->created_at ? $doc->created_at->toIso8601String() : null,
        ];
    }
}
