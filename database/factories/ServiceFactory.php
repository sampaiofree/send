<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Service> */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'SVC-'.Str::upper(Str::random(16)),
            'name' => 'Serviço fictício',
            'service_category_id' => function () {
                $category = new ServiceCategory(['name' => 'Categoria fictícia', 'active' => true]);
                $category->code = 'CAT-'.Str::uuid();
                $category->save();

                return $category->id;
            },
        ];
    }
}
