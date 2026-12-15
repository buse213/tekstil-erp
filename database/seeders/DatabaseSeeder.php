<?php

namespace Database\Seeders;

use App\Models\Material;
use App\Models\Partner;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(UserSeeder::class);

        $this->material('TSH-001', 'Basic Tişört', 299.90, ['S', 'M', 'L'], ['SYH' => 'Siyah', 'BYZ' => 'Beyaz']);
        $this->material('JEAN-001', 'Slim Fit Jean', 899.90, ['30', '32'], ['MAV' => 'Mavi']);

        $partners = [
            ['code' => 'BP-001', 'name' => 'Örnek Tekstil A.Ş.', 'tax_number' => '1111111111', 'is_vendor' => true, 'city' => 'Bursa'],
            ['code' => 'BP-002', 'name' => 'Örnek Mağazacılık Ltd.', 'tax_number' => '2222222222', 'is_customer' => true, 'city' => 'İzmir'],
            ['code' => 'BP-003', 'name' => 'Örnek Toptan A.Ş.', 'tax_number' => '3333333333', 'is_customer' => true, 'is_vendor' => true, 'city' => 'Manisa'],
        ];

        foreach ($partners as $partner) {
            Partner::updateOrCreate(['code' => $partner['code']], $partner);
        }
    }

    private function material(string $code, string $name, float $price, array $sizes, array $colors): void
    {
        $material = Material::updateOrCreate(
            ['code' => $code],
            ['name' => $name, 'sale_price' => $price],
        );

        foreach ($sizes as $size) {
            foreach ($colors as $short => $color) {
                $material->variants()->updateOrCreate(
                    ['sku' => "$code-$size-$short"],
                    ['size' => $size, 'color' => $color],
                );
            }
        }
    }
}
