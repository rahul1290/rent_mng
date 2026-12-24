<?php

namespace Database\Seeders;

use App\Models\ElectricityMeter;
use App\Models\ElectricityRate;
use App\Models\Property;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use App\Services\ElectricityService;
use App\Services\PaymentService;
use App\Services\TenancyService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SampleDataSeeder extends Seeder
{
    public function run()
    {
        $owner = User::firstOrCreate(
            ['email' => 'owner@rentalmanager.local'],
            [
                'name' => 'Rajesh Sharma',
                'mobile' => '9876543210',
                'password' => Hash::make('password123'),
                'is_active' => true,
                'settings' => [
                    'currency' => 'INR',
                    'currency_symbol' => '₹',
                    'auto_apply_advance' => true,
                ],
            ]
        );

        $property = Property::firstOrCreate(
            ['owner_id' => $owner->id, 'name' => 'Shanti Niwas Apartments'],
            [
                'address' => 'Plot 42, Sector 14, Main Market Road',
                'city' => 'Jaipur',
                'state' => 'Rajasthan',
                'postal_code' => '302017',
                'default_electricity_rate' => 8.00,
                'default_billing_day' => 1,
                'is_active' => true,
            ]
        );

        ElectricityRate::firstOrCreate([
            'owner_id' => $owner->id,
            'property_id' => $property->id,
            'room_id' => null,
            'rate_per_unit' => 8.00,
            'effective_from' => '2026-01-01',
        ], ['notes' => 'Standard 2026 tariff']);

        $roomsData = [
            ['room_number' => '101', 'floor_number' => '1', 'monthly_rent' => 5000, 'meter' => 'MTR-101', 'initial' => 1250],
            ['room_number' => '102', 'floor_number' => '1', 'monthly_rent' => 5500, 'meter' => 'MTR-102', 'initial' => 840],
            ['room_number' => '103', 'floor_number' => '1', 'monthly_rent' => 6000, 'meter' => 'MTR-103', 'initial' => 410],
            ['room_number' => '201', 'floor_number' => '2', 'monthly_rent' => 6500, 'meter' => 'MTR-201', 'initial' => 200],
            ['room_number' => '202', 'floor_number' => '2', 'monthly_rent' => 6500, 'meter' => 'MTR-202', 'initial' => 0],
        ];

        $rooms = [];
        $meters = [];
        foreach ($roomsData as $rd) {
            $room = Room::create([
                'property_id' => $property->id,
                'room_number' => $rd['room_number'],
                'floor_number' => $rd['floor_number'],
                'description' => 'Well-ventilated room with attached bathroom',
                'monthly_rent' => $rd['monthly_rent'],
                'default_electricity_rate' => 8.00,
                'status' => 'vacant',
            ]);
            $meter = ElectricityMeter::create([
                'property_id' => $property->id,
                'room_id' => $room->id,
                'meter_number' => $rd['meter'],
                'meter_type' => 'sub_meter',
                'installation_date' => '2025-12-15',
                'initial_reading' => $rd['initial'],
                'status' => 'active',
                'default_rate' => 8.00,
            ]);
            $rooms[$rd['room_number']] = $room;
            $meters[$rd['room_number']] = $meter;
        }

        $pankaj = new Tenant([
            'owner_id' => $owner->id,
            'full_name' => 'Pankaj Kumar',
            'mobile' => '9811112222',
            'email' => 'pankaj@example.com',
            'permanent_address' => 'Alwar, Rajasthan',
            'emergency_contact_name' => 'Ramesh Kumar',
            'emergency_contact_mobile' => '9811110000',
        ]);
        $pankaj->setAadhaarNumber('456789012345');
        $pankaj->save();

        $rohit = new Tenant([
            'owner_id' => $owner->id,
            'full_name' => 'Rohit Verma',
            'mobile' => '9822223333',
            'permanent_address' => 'Sikar, Rajasthan',
        ]);
        $rohit->setAadhaarNumber('567890123456');
        $rohit->save();

        $sneha = new Tenant([
            'owner_id' => $owner->id,
            'full_name' => 'Sneha Patel',
            'mobile' => '9833334444',
            'permanent_address' => 'Kota, Rajasthan',
        ]);
        $sneha->setAadhaarNumber('678901234567');
        $sneha->save();

        $amit = new Tenant([
            'owner_id' => $owner->id,
            'full_name' => 'Amit Singh',
            'mobile' => '9844445555',
            'permanent_address' => 'Ajmer, Rajasthan',
        ]);
        $amit->setAadhaarNumber('789012345678');
        $amit->save();

        $tenancyService = app(TenancyService::class);
        $elecService = app(ElectricityService::class);
        $billingService = app(BillingService::class);
        $paymentService = app(PaymentService::class);

        $tPankaj = $tenancyService->moveIn($rooms['101'], $pankaj, [
            'move_in_date' => '2026-01-01',
            'monthly_rent' => 5000,
            'opening_meter_reading' => 1250,
        ], $owner->id);

        $tRohit = $tenancyService->moveIn($rooms['102'], $rohit, [
            'move_in_date' => '2026-01-01',
            'monthly_rent' => 5500,
            'opening_meter_reading' => 840,
        ], $owner->id);

        $tenancyService->moveIn($rooms['103'], $sneha, [
            'move_in_date' => '2026-01-01',
            'monthly_rent' => 6000,
            'opening_meter_reading' => 410,
        ], $owner->id);

        $elecService->recordReading($meters['101'], [
            'tenancy_id' => $tPankaj->id,
            'reading_date' => '2026-01-31',
            'billing_month' => 1,
            'billing_year' => 2026,
            'current_reading' => 1380,
        ], $owner->id);

        $elecService->recordReading($meters['102'], [
            'tenancy_id' => $tRohit->id,
            'reading_date' => '2026-01-31',
            'billing_month' => 1,
            'billing_year' => 2026,
            'current_reading' => 940,
        ], $owner->id);

        $janBills = $billingService->generateBills($owner->id, 1, 2026, $property->id, [], true, true);

        $paymentService->recordPayment([
            'tenant_id' => $pankaj->id,
            'monthly_bill_id' => $janBills[0]->id,
            'payment_date' => '2026-02-02',
            'amount' => 7000,
            'category' => 'both',
            'payment_mode' => 'upi',
            'transaction_reference' => 'UPI-JAN-101',
        ], $owner->id);

        $paymentService->recordPayment([
            'tenant_id' => $rohit->id,
            'monthly_bill_id' => $janBills[1]->id,
            'payment_date' => '2026-02-03',
            'amount' => 5500,
            'category' => 'rent',
            'payment_mode' => 'cash',
        ], $owner->id);

        $tenancyService->moveOut($tPankaj, [
            'move_out_date' => '2026-08-31',
            'closing_meter_reading' => 2100,
            'remarks' => 'Completed stay cleanly',
        ], $owner->id);

        $tAmit = $tenancyService->moveIn($rooms['101'], $amit, [
            'move_in_date' => '2026-09-01',
            'monthly_rent' => 5200,
            'opening_meter_reading' => 2100,
        ], $owner->id);

        $elecService->recordReading($meters['101'], [
            'tenancy_id' => $tAmit->id,
            'reading_date' => '2026-12-20',
            'billing_month' => 12,
            'billing_year' => 2026,
            'current_reading' => 2215,
        ], $owner->id);

        $billingService->generateBills($owner->id, 12, 2026, $property->id, [$rooms['101']->id], true, true);
    }
}
