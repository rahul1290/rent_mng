<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RentalFinancialWorkflowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var User
     */
    protected $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'House Owner',
            'email' => 'owner@rental.local',
            'mobile' => '9876543210',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->owner);
    }

    public function test_complete_21_business_scenarios_including_billing_payments_advances_and_tenant_change(): void
    {
        Storage::fake('private');

        // Create Property
        $propRes = $this->postJson('/api/properties', [
            'name' => 'Green View House',
            'default_electricity_rate' => 8,
        ])->assertStatus(201);
        $propertyId = $propRes->json('data.id');

        // 1. Add a room with meter
        $roomRes = $this->postJson('/api/rooms', [
            'property_id' => $propertyId,
            'room_number' => '1',
            'floor_number' => 'Ground',
            'monthly_rent' => 5000,
            'default_electricity_rate' => 8,
            'meter_number' => 'MTR-001',
            'initial_reading' => 1250,
        ])->assertStatus(201);
        $roomId = $roomRes->json('data.id');
        $meterId = $roomRes->json('data.active_meter.id');

        // 2. Register tenant Pankaj & verify Aadhaar masking + private document upload/download
        $pankajRes = $this->postJson('/api/tenants', [
            'full_name' => 'Pankaj',
            'mobile' => '9811112222',
            'aadhaar_number' => '123456789012',
        ])->assertStatus(201);
        $pankajId = $pankajRes->json('data.id');
        $this->assertEquals('XXXX-XXXX-9012', $pankajRes->json('data.masked_aadhaar'));
        $this->assertArrayNotHasKey('aadhaar_encrypted', $pankajRes->json('data'));

        $docRes = $this->post('/api/tenants/' . $pankajId . '/documents', [
            'document_type' => 'aadhaar_front',
            'file' => UploadedFile::fake()->image('aadhaar_front.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(201);
        $docId = $docRes->json('data.id');
        $this->get('/api/documents/' . $docId . '/download')->assertStatus(200);

        // 3. Assign Pankaj to Room 1 on 2026-01-01
        $tenancy1Res = $this->postJson('/api/tenancies', [
            'room_id' => $roomId,
            'tenant_id' => $pankajId,
            'move_in_date' => '2026-01-01',
            'monthly_rent' => 5000,
            'opening_meter_reading' => 1250,
        ])->assertStatus(201);
        $tenancy1Id = $tenancy1Res->json('data.id');

        // 5, 6, 7. Enter electricity reading (1380 - 1250 = 130 units * ₹8 = ₹1040)
        $readingRes = $this->postJson('/api/meters/' . $meterId . '/readings', [
            'reading_date' => '2026-01-31',
            'billing_month' => 1,
            'billing_year' => 2026,
            'current_reading' => 1380,
        ])->assertStatus(201);
        $this->assertEquals(130.0, (float) $readingRes->json('data.units_consumed'));
        $this->assertEquals(1040.0, (float) $readingRes->json('data.total_amount'));

        // 20. Prevent duplicate meter readings for same meter & period
        $this->postJson('/api/meters/' . $meterId . '/readings', [
            'reading_date' => '2026-01-31',
            'billing_month' => 1,
            'billing_year' => 2026,
            'current_reading' => 1390,
        ])->assertStatus(422);

        // 4. Generate January 2026 bill (Rent 5000 + Elec 1040 = 6040)
        $janBillsRes = $this->postJson('/api/bills/generate', [
            'month' => 1,
            'year' => 2026,
            'room_ids' => [$roomId],
            'finalize' => true,
        ])->assertStatus(201);
        $janBillId = $janBillsRes->json('data.0.id');
        $this->assertEquals(6040.0, (float) $janBillsRes->json('data.0.total_payable'));

        // 19. Prevent duplicate monthly bills
        $this->postJson('/api/bills/generate', [
            'month' => 1,
            'year' => 2026,
            'room_ids' => [$roomId],
        ])->assertStatus(422);

        // 9 & 10. Record partial separate rent payment (₹3,000), then remaining rent (₹2,000), then electricity (₹1,040)
        $pay1 = $this->postJson('/api/payments', [
            'tenant_id' => $pankajId,
            'monthly_bill_id' => $janBillId,
            'payment_date' => '2026-02-02',
            'amount' => 3000,
            'category' => 'rent',
            'payment_mode' => 'cash',
        ])->assertStatus(201);
        $this->assertEquals(3040.0, (float) $pay1->json('data.payment.monthly_bill.remaining_balance'));

        // Verify WhatsApp confirmation payload generated
        $this->assertStringContainsString('https://wa.me/919811112222?text=', $pay1->json('data.whatsapp.whatsapp_url'));

        // 10 & 11. Separate electricity payment (₹500 partial) -> outstanding 2540
        $pay2 = $this->postJson('/api/payments', [
            'tenant_id' => $pankajId,
            'monthly_bill_id' => $janBillId,
            'payment_date' => '2026-02-03',
            'amount' => 500,
            'category' => 'electricity',
            'payment_mode' => 'upi',
        ])->assertStatus(201);
        $this->assertEquals(2540.0, (float) $pay2->json('data.payment.monthly_bill.remaining_balance'));
        $this->assertEquals(3000.0, (float) $pay2->json('data.payment.monthly_bill.rent_paid'));
        $this->assertEquals(500.0, (float) $pay2->json('data.payment.monthly_bill.electricity_paid'));

        // 8 & 12. Pay ₹3,540 combined against remaining ₹2,540 -> Bill becomes Paid (0 remaining) AND ₹1,000 goes to Advance!
        $pay3 = $this->postJson('/api/payments', [
            'tenant_id' => $pankajId,
            'monthly_bill_id' => $janBillId,
            'payment_date' => '2026-02-05',
            'amount' => 3540,
            'category' => 'both',
            'payment_mode' => 'upi',
        ])->assertStatus(201);
        $this->assertEquals('paid', $pay3->json('data.payment.monthly_bill.status'));
        $this->assertEquals(0.0, (float) $pay3->json('data.payment.monthly_bill.remaining_balance'));
        $this->assertEquals(1000.0, (float) $pay3->json('data.excess_to_advance'));
        $this->assertEquals(1000.0, (float) $pay3->json('data.advance_balance'));

        // Historical tariff rate change for February: ₹9/unit
        $this->postJson('/api/electricity-rates', [
            'room_id' => $roomId,
            'rate_per_unit' => 9.0,
            'effective_from' => '2026-02-01',
        ])->assertStatus(201);

        // Feb reading: 1480 - 1380 = 100 units @ ₹9 = ₹900 (Jan bill remains ₹8/unit!)
        $this->postJson('/api/meters/' . $meterId . '/readings', [
            'reading_date' => '2026-02-28',
            'billing_month' => 2,
            'billing_year' => 2026,
            'current_reading' => 1480,
        ])->assertStatus(201);

        // 13. Generate Feb bill -> auto adjusts ₹1,000 advance against ₹5,900 -> remaining ₹4,900!
        $febBillsRes = $this->postJson('/api/bills/generate', [
            'month' => 2,
            'year' => 2026,
            'room_ids' => [$roomId],
            'finalize' => true,
            'auto_apply_advance' => true,
        ])->assertStatus(201);
        $febBillId = $febBillsRes->json('data.0.id');
        $this->assertEquals(5900.0, (float) $febBillsRes->json('data.0.rent_amount') + (float) $febBillsRes->json('data.0.electricity_amount'));
        $this->assertEquals(1000.0, (float) $febBillsRes->json('data.0.advance_adjusted'));
        $this->assertEquals(4900.0, (float) $febBillsRes->json('data.0.remaining_balance'));

        // Pay Feb ₹6,000 -> clears ₹4,900 and puts ₹1,100 in Advance
        $this->postJson('/api/payments', [
            'tenant_id' => $pankajId,
            'monthly_bill_id' => $febBillId,
            'payment_date' => '2026-03-01',
            'amount' => 6000,
            'category' => 'both',
            'payment_mode' => 'bank_transfer',
        ])->assertStatus(201);

        // 14. Refund ₹500 of Pankaj's advance -> leaves ₹600 advance
        $refundRes = $this->postJson('/api/advance/refund', [
            'tenant_id' => $pankajId,
            'tenancy_id' => $tenancy1Id,
            'amount' => 500,
            'payment_mode' => 'cash',
            'remarks' => 'Partial advance refund',
        ])->assertStatus(201);
        $this->assertEquals(600.0, (float) $refundRes->json('data.advance_balance'));

        // 15. Move Pankaj out on 2026-08-31 with closing meter reading 1800
        $this->postJson('/api/tenancies/' . $tenancy1Id . '/move-out', [
            'move_out_date' => '2026-08-31',
            'closing_meter_reading' => 1800,
            'remarks' => 'Moving out',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'moved_out');

        // Verify Pankaj's advance balance of ₹600 is preserved and NOT transferred
        $this->getJson('/api/tenants/' . $pankajId . '/advance')
            ->assertStatus(200)
            ->assertJsonPath('data.advance_balance', 600);

        // 16 & 17. Register Amit and assign to Room 1 on 2026-09-01 with opening reading 1800
        $amitRes = $this->postJson('/api/tenants', [
            'full_name' => 'Amit',
            'mobile' => '9844445555',
        ])->assertStatus(201);
        $amitId = $amitRes->json('data.id');

        $tenancy2Res = $this->postJson('/api/tenancies', [
            'room_id' => $roomId,
            'tenant_id' => $amitId,
            'move_in_date' => '2026-09-01',
            'monthly_rent' => 5500,
            'opening_meter_reading' => 1800,
        ])->assertStatus(201);
        $tenancy2Id = $tenancy2Res->json('data.id');

        // Amit must have ₹0 advance (Pankaj's advance is never transferred)
        $this->getJson('/api/tenants/' . $amitId . '/advance')
            ->assertStatus(200)
            ->assertJsonPath('data.advance_balance', 0);

        // 18. Amit's Sep reading = 1850 -> only 50 units charged to Amit!
        $amitReading = $this->postJson('/api/meters/' . $meterId . '/readings', [
            'tenancy_id' => $tenancy2Id,
            'reading_date' => '2026-09-30',
            'billing_month' => 9,
            'billing_year' => 2026,
            'current_reading' => 1850,
        ])->assertStatus(201);
        $this->assertEquals(1800.0, (float) $amitReading->json('data.previous_reading'));
        $this->assertEquals(50.0, (float) $amitReading->json('data.units_consumed'));
        $this->assertEquals(450.0, (float) $amitReading->json('data.total_amount'));

        // Verify Room History preserves both Pankaj & Amit and all bills/payments
        $historyRes = $this->getJson('/api/rooms/' . $roomId . '/history')->assertStatus(200);
        $this->assertCount(2, $historyRes->json('data.tenancies'));
        $this->assertCount(2, $historyRes->json('data.bills'));
        $this->assertCount(4, $historyRes->json('data.payments'));

        // 21. Verify Dashboard totals for Jan 2026 & Feb 2026 against financial transactions
        $janDash = $this->getJson('/api/dashboard?month=1&year=2026')->assertStatus(200);
        $this->assertEquals(1, $janDash->json('data.property_overview.occupied_rooms'));
        $this->assertEquals(5000.0, (float) $janDash->json('data.rent_overview.total_expected_rent'));
        $this->assertEquals(5000.0, (float) $janDash->json('data.rent_overview.total_rent_collected'));
        $this->assertEquals(130.0, (float) $janDash->json('data.electricity_overview.total_units_consumed'));
        $this->assertEquals(1040.0, (float) $janDash->json('data.electricity_overview.total_electricity_charges'));
        $this->assertEquals(1040.0, (float) $janDash->json('data.electricity_overview.electricity_amount_collected'));

        $febDash = $this->getJson('/api/dashboard?month=2&year=2026')->assertStatus(200);
        $this->assertEquals(7040.0, (float) $febDash->json('data.financial_overview.total_monthly_collection'));
        $this->assertEquals(600.0, (float) $febDash->json('data.financial_overview.total_tenant_advance_balance'));

        // Verify PDF & Excel/CSV exports return HTTP 200
        $this->get('/api/bills/' . $janBillId . '/pdf')->assertStatus(200);
        $this->get('/api/payments/' . $pay1->json('data.payment.id') . '/receipt-pdf')->assertStatus(200);
        $this->get('/api/reports/export/excel?type=monthly&month=1&year=2026')->assertStatus(200);
        $this->get('/api/reports/export/csv?type=pending')->assertStatus(200);
        $this->get('/api/reports/export/pdf?type=rooms')->assertStatus(200);
    }
}
