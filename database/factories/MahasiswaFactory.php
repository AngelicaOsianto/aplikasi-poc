<?php

namespace Database\Factories;

use App\Models\Mahasiswa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Populate the required student fields used by feature tests.
 *
 * @extends Factory<Mahasiswa>
 */
class MahasiswaFactory extends Factory
{
    protected $model = Mahasiswa::class;

    public function definition(): array
    {
        return [
            'nim'            => 'D121' . fake()->unique()->numerify('#######'),
            'nama'           => fake()->name(),
            'email'          => fake()->unique()->userName() . '@student.unhas.ac.id',
            'fakultas'       => 'Teknik',
            'angkatan'       => 2023,
            'status'         => 'Aktif',
            'google_user_id' => fake()->unique()->numerify('1###############'),
        ];
    }
}
