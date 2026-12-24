<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        User::firstOrCreate(
            ['email' => 'owner@rentalmanager.local'],
            [
                'name' => 'Property Owner',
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
    }
}
