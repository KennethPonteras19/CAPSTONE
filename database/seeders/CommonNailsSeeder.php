<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class CommonNailsSeeder extends Seeder
{
    public function run(): void
    {
        $sizes = [
            '1"' => '1-in',
            '1 1/2"' => '1-5-in',
            '2"' => '2-in',
            '2 1/2"' => '2-5-in',
            '3"' => '3-in',
            '4"' => '4-in',
        ];

        foreach ($sizes as $size => $image) {
            Product::firstOrCreate(['name' => 'Common Nails '.$size], [
                'category' => 'Hardware',
                'stock' => 0,
                'stock_unit' => 'kg',
                'units_per_box' => 25,
                'price' => 120,
                'status' => 'Out of Stock',
                'image_path' => 'images/products/common-nails-'.$image.'.jpg',
            ]);
        }
    }
}
