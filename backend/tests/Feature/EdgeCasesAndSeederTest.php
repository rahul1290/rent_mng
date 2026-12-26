<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SampleDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EdgeCasesAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_realistic_data_and_dashboard(): void
    {
        $this->seed(SampleDataSeeder::class);

        $owner = User::where('email', 'owner@rentalmanager.local')->firstOrFail();
        Sanctum::actingAs($owner);

        $dash = $this->getJson('/api/dashboard?month=1&year=2026')->assertStatus(200);
        $this->assertEquals(5, $dash->json('data.property_overview.total_rooms'));
        $this->assertEquals(3, $dash->json('data.property_overview.occupied_rooms'));

        $reports = $this->getJson('/api/reports/tenants')->assertStatus(200);
        $this->assertGreaterThan(0, count($reports->json('data.tenants')));
    }

    public function test_proration_bill_adjustment_payment_reversal_and_meter_replacement(): void
    {
        $owner = User::create([
            'name' => 'Owner Two',
            'email' => 'owner2@rental.local',
            'mobile' => '9800001111',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        Sanctum::actingAs($owner);

        $prop = $this->postJson('/api/properties', [
            'name' => 'Sunrise Residency',
            'default_electricity_rate' => 8,
        ])->assertStatus(201);

        $room = $this->postJson('/api/rooms', [
            'property_id' => $prop->json('data.id'),
            'room_number' => 'A1',
            'monthly_rent' => 6000,
            'meter_number' => 'OLD-MTR',
            'initial_reading' => 100,
        ])->assertStatus(201);
        $roomId = $room->json('data.id');
        $meterId = $room->json('data.active_meter.id');

        $tenant = $this->postJson('/api/tenants', [
            'full_name' => 'Karan',
            'mobile' => '9911223344',
        ])->assertStatus(201);
        $tenantId = $tenant->json('data.id');

        // Move in mid-month (April 16, 2026 -> 15 of 30 days = 50% rent = 3000)
        $this->postJson('/api/tenancies', [
            'room_id' => $roomId,
            'tenant_id' => $tenantId,
            'move_in_date' => '2026-04-16',
            'monthly_rent' => 6000,
            'opening_meter_reading' => 100,
            'proration_enabled' => true,
        ])->assertStatus(201);

        // Replace meter mid-month: old closes at 150 (50 units), new starts at 0
        $eventRes = $this->postJson('/api/meters/' . $meterId . '/events', [
            'event_type' => 'replaced',
            'event_date' => '2026-04-20',
            'final_old_reading' => 150,
            'new_meter_number' => 'NEW-MTR',
            'initial_new_reading' => 0,
            'reason' => 'Old meter display faulty',
        ])->assertStatus(201);
        $newMeterId = $eventRes->json('data.new_meter.id');

        $this->postJson('/api/meters/' . $newMeterId . '/readings', [
            'reading_date' => '2026-04-30',
            'billing_month' => 4,
            'billing_year' => 2026,
            'current_reading' => 25,
        ])->assertStatus(201);

        // Generate April bill: rent 3000 + electricity (50 + 25 = 75 units * 8 = 600) = 3600
        $billRes = $this->postJson('/api/bills/generate', [
            'month' => 4,
            'year' => 2026,
            'room_ids' => [$roomId],
            'finalize' => true,
        ])->assertStatus(201);
        $billId = $billRes->json('data.0.id');
        $this->assertEquals(3000.0, (float) $billRes->json('data.0.rent_amount'));
        $this->assertEquals(600.0, (float) $billRes->json('data.0.electricity_amount'));
        $this->assertEquals(3600.0, (float) $billRes->json('data.0.total_payable'));

        // Can directly edit finalized bill BEFORE payment is collected
        $this->putJson('/api/bills/' . $billId, ['rent_amount' => 3100])
            ->assertStatus(200)
            ->assertJsonPath('data.total_payable', 3700);
        // Restore rent back to 3000 before adjustment assertion
        $this->putJson('/api/bills/' . $billId, ['rent_amount' => 3000])->assertStatus(200);

        // Add credit adjustment of ₹200 -> remaining drops to ₹3,400
        $adjRes = $this->postJson('/api/bills/' . $billId . '/adjustments', [
            'adjustment_type' => 'credit',
            'component' => 'rent',
            'amount' => 200,
            'reason' => 'Water pipe maintenance inconvenience credit',
        ])->assertStatus(201);
        $this->assertEquals(3400.0, (float) $adjRes->json('data.bill.remaining_balance'));

        // Record payment & then reverse it -> remaining restores to ₹3,400
        $payRes = $this->postJson('/api/payments', [
            'tenant_id' => $tenantId,
            'monthly_bill_id' => $billId,
            'payment_date' => '2026-05-01',
            'amount' => 3400,
            'category' => 'both',
            'payment_mode' => 'upi',
        ])->assertStatus(201);
        $paymentId = $payRes->json('data.payment.id');
        $this->assertEquals(0.0, (float) $payRes->json('data.payment.monthly_bill.remaining_balance'));

        $this->postJson('/api/payments/' . $paymentId . '/reverse', [
            'reason' => 'UPI transaction bounced',
        ])->assertStatus(200);

        $this->getJson('/api/bills/' . $billId)
            ->assertStatus(200)
            ->assertJsonPath('data.remaining_balance', 3400);
    }

    public function test_property_month_wise_rate_slab_override_and_maintenance_amount(): void
    {
        $owner = User::create([
            'name' => 'Owner Three',
            'email' => 'owner3@rental.local',
            'mobile' => '9800002222',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        Sanctum::actingAs($owner);

        $prop = $this->postJson('/api/properties', [
            'name' => 'Kohka Residency',
            'default_electricity_rate' => 8,
        ])->assertStatus(201);
        $propertyId = $prop->json('data.id');

        // Set property-level rate for Jan 2026 to ₹8.50/unit
        $this->postJson('/api/properties/' . $propertyId . '/monthly-rate', [
            'billing_month' => 1,
            'billing_year' => 2026,
            'rate_per_unit' => 8.5,
            'notes' => 'Jan slab rate',
        ])->assertStatus(201);

        // Create two rooms without explicit room rate override
        $room1 = $this->postJson('/api/rooms', [
            'property_id' => $propertyId,
            'room_number' => '1',
            'monthly_rent' => 5000,
            'initial_reading' => 100,
        ])->assertStatus(201);
        $room2 = $this->postJson('/api/rooms', [
            'property_id' => $propertyId,
            'room_number' => '2',
            'monthly_rent' => 5000,
            'initial_reading' => 200,
        ])->assertStatus(201);

        $meter1Id = $room1->json('data.active_meter.id');
        $meter2Id = $room2->json('data.active_meter.id');

        $tenant1 = $this->postJson('/api/tenants', ['full_name' => 'T1', 'mobile' => '9000000001'])->assertStatus(201);
        $tenant2 = $this->postJson('/api/tenants', ['full_name' => 'T2', 'mobile' => '9000000002'])->assertStatus(201);

        $this->postJson('/api/tenancies', [
            'room_id' => $room1->json('data.id'),
            'tenant_id' => $tenant1->json('data.id'),
            'move_in_date' => '2026-01-01',
            'opening_meter_reading' => 100,
        ])->assertStatus(201);
        $this->postJson('/api/tenancies', [
            'room_id' => $room2->json('data.id'),
            'tenant_id' => $tenant2->json('data.id'),
            'move_in_date' => '2026-01-01',
            'opening_meter_reading' => 200,
        ])->assertStatus(201);

        // Room 1 meter endpoint automatically resolves Jan 2026 property rate = 8.50 even when read on Feb 1
        $this->getJson('/api/meters/' . $meter1Id . '/readings?month=1&year=2026&reading_date=2026-02-01')
            ->assertStatus(200)
            ->assertJsonPath('data.applicable_rate', 8.5);

        // Room 1 saves with property rate 8.50 + maintenance 300
        $r1 = $this->postJson('/api/meters/' . $meter1Id . '/readings', [
            'reading_date' => '2026-02-01',
            'billing_month' => 1,
            'billing_year' => 2026,
            'current_reading' => 200,
            'maintenance_amount' => 300,
        ])->assertStatus(201);
        $this->assertEquals(8.5, (float) $r1->json('data.rate_per_unit'));
        $this->assertEquals(850.0, (float) $r1->json('data.total_amount'));
        $this->assertEquals(300.0, (float) $r1->json('data.maintenance_amount'));

        // Room 2 overrides slab rate to 8.00 directly at reading entry + maintenance 150
        $r2 = $this->postJson('/api/meters/' . $meter2Id . '/readings', [
            'reading_date' => '2026-02-01',
            'billing_month' => 1,
            'billing_year' => 2026,
            'current_reading' => 300,
            'rate_per_unit' => 8.0,
            'maintenance_amount' => 150,
        ])->assertStatus(201);
        $this->assertEquals(8.0, (float) $r2->json('data.rate_per_unit'));
        $this->assertEquals(800.0, (float) $r2->json('data.total_amount'));
        $this->assertEquals(150.0, (float) $r2->json('data.maintenance_amount'));

        // Generate Jan 2026 bills -> maintenance automatically included in other_charges & total_payable
        $bills = $this->postJson('/api/bills/generate', [
            'month' => 1,
            'year' => 2026,
            'property_id' => $propertyId,
            'finalize' => true,
        ])->assertStatus(201);

        $this->assertEquals(300.0, (float) $bills->json('data.0.other_charges'));
        $this->assertEquals(6150.0, (float) $bills->json('data.0.total_payable'));
        $this->assertEquals(150.0, (float) $bills->json('data.1.other_charges'));
        $this->assertEquals(5950.0, (float) $bills->json('data.1.total_payable'));

        // Edit previous month's meter reading BEFORE collecting payment -> resyncs unpaid bill automatically!
        $reading1Id = $r1->json('data.id');
        $bill1Id = $bills->json('data.0.id');
        $editReadingRes = $this->putJson('/api/meters/readings/' . $reading1Id, [
            'current_reading' => 220,
            'rate_per_unit' => 9.0,
            'maintenance_amount' => 400,
        ])->assertStatus(200);
        $this->assertEquals(120.0, (float) $editReadingRes->json('data.reading.units_consumed'));
        $this->assertEquals(1080.0, (float) $editReadingRes->json('data.reading.total_amount'));
        // Synced bill: 5000 rent + 1080 electricity + 400 maintenance = 6480
        $this->assertEquals(6480.0, (float) $editReadingRes->json('data.synced_bill.total_payable'));
        $this->assertEquals(400.0, (float) $editReadingRes->json('data.synced_bill.other_charges'));

        // Edit tenancy monthly_rent directly
        $tenancy1Id = $bills->json('data.0.tenancy_id');
        $this->putJson('/api/tenancies/' . $tenancy1Id, [
            'monthly_rent' => 5200,
            'remarks' => 'Updated rent',
        ])->assertStatus(200)
            ->assertJsonPath('data.monthly_rent', 5200);

        // Collect partial payment -> then meter reading edit & direct bill edit must be blocked (422), while payment edit works
        $payRes = $this->postJson('/api/payments', [
            'tenant_id' => $tenant1->json('data.id'),
            'monthly_bill_id' => $bill1Id,
            'payment_date' => '2026-02-05',
            'amount' => 3000,
            'category' => 'both',
            'payment_mode' => 'cash',
        ])->assertStatus(201);
        $payId = $payRes->json('data.payment.id');

        $this->putJson('/api/meters/readings/' . $reading1Id, ['current_reading' => 225])->assertStatus(422);
        $this->putJson('/api/bills/' . $bill1Id, ['rent_amount' => 4800])->assertStatus(422);

        // Edit payment amount from 3000 -> 3480 -> bill balance updates from 3480 -> 3000
        $editPayRes = $this->putJson('/api/payments/' . $payId, [
            'amount' => 3480,
            'payment_mode' => 'upi',
            'transaction_reference' => 'UPI-EDIT-1',
        ])->assertStatus(200);
        $this->assertEquals(3000.0, (float) $editPayRes->json('data.payment.monthly_bill.remaining_balance'));

        // Batch generate for Feb 2026: first generate Room 1 only, then call Generate All without room_ids -> must skip Room 1 and generate Room 2
        $this->postJson('/api/bills/generate', [
            'month' => 2,
            'year' => 2026,
            'property_id' => $propertyId,
            'room_ids' => [$room1->json('data.id')],
        ])->assertStatus(201);

        $batchRest = $this->postJson('/api/bills/generate', [
            'month' => 2,
            'year' => 2026,
            'property_id' => $propertyId,
        ])->assertStatus(201);
        $this->assertCount(1, $batchRest->json('data'));
        $this->assertEquals($room2->json('data.id'), $batchRest->json('data.0.room_id'));
    }
}
