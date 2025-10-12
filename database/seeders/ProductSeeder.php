<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Product::create([
            'name' => 'Flash Sale iPhone 15 Pro',
            'description' => 'Limited edition iPhone 15 Pro with exclusive flash sale pricing. Only 100 units available!',
            'price' => 999.99,
            'stock' => 100,
        ]);

        Product::create([
            'name' => 'Samsung Galaxy S24 Ultra',
            'description' => 'Latest Samsung flagship with AI features. Flash sale - 50 units only!',
            'price' => 1199.99,
            'stock' => 50,
        ]);

        Product::create([
            'name' => 'MacBook Pro M3',
            'description' => 'High-performance MacBook Pro with M3 chip. Limited flash sale stock.',
            'price' => 1999.99,
            'stock' => 30,
        ]);
    }
}
