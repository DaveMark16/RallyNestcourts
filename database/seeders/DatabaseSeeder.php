<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        if (! User::where('email', 'test@example.com')->exists()) {
            User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
                'role' => 'owner',
            ]);
        }

        // One settings row holds the rates and the opening hours.
        if (DB::table('settings')->count() === 0) {
            DB::table('settings')->insert([
                'court_rate' => 300,
                'reschedule_fee' => 100,
                'open_play_fee' => 150,
                'open_hour' => 5,
                'close_hour' => 24,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // RallyNest has two courts today.
        foreach (['Court 1', 'Court 2'] as $index => $name) {
            DB::table('courts')->updateOrInsert(
                ['name' => $name],
                ['is_active' => true, 'sort_order' => $index, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        // The items the onsite manager sells and rents.
        $items = [
            ['name' => 'Bottled water', 'category' => 'Drinks', 'price' => 25, 'stock' => 6, 'reorder_level' => 12, 'is_rental' => false],
            ['name' => 'Sports drink', 'category' => 'Drinks', 'price' => 60, 'stock' => 30, 'reorder_level' => 12, 'is_rental' => false],
            ['name' => 'Pickleball balls (3)', 'category' => 'Equipment', 'price' => 450, 'stock' => 14, 'reorder_level' => 5, 'is_rental' => false],
            ['name' => 'Paddle rental', 'category' => 'Rental', 'price' => 100, 'stock' => 8, 'reorder_level' => 2, 'is_rental' => true],
            ['name' => 'Grip tape', 'category' => 'Equipment', 'price' => 80, 'stock' => 2, 'reorder_level' => 5, 'is_rental' => false],
            ['name' => 'Towel rental', 'category' => 'Rental', 'price' => 50, 'stock' => 10, 'reorder_level' => 4, 'is_rental' => true],
            ['name' => 'Cleaning supplies', 'category' => 'Facility', 'price' => 0, 'stock' => 4, 'reorder_level' => 2, 'is_rental' => false],
        ];

        foreach ($items as $item) {
            DB::table('items')->updateOrInsert(
                ['name' => $item['name']],
                $item + [
                    'is_sellable' => $item['price'] > 0,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}
