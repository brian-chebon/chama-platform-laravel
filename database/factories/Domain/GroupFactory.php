<?php

namespace Database\Factories\Domain;

use App\Domain\Groups\Enums\GroupType;
use App\Domain\Groups\Models\Group;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Group>
 */
class GroupFactory extends Factory
{
    protected $model = Group::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->randomElement([
            'Umoja', 'Tumaini', 'Baraka', 'Neema', 'Upendo', 'Amani', 'Faraja', 'Jamii', 'Imani', 'Mwangaza',
        ]).' '.fake()->randomElement(['Women Group', 'Self Help Group', 'Investment Club', 'Welfare Society']);

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'type' => GroupType::Chama,
            'locale' => 'en',
            'timezone' => 'Africa/Nairobi',
        ];
    }
}
