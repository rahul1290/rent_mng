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

        // Cannot directly edit finalized bill
        $this->putJson('/api/bills/' . $billId, ['rent_amount' => 2500])->assertStatus(422);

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
}
