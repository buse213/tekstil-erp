<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Şifresi belli deneme kullanıcıları gerçek sunucuda asla oluşmasın.
        if (! app()->environment('local', 'testing')) {
            return;
        }

        foreach (Role::cases() as $role) {
            $user = User::firstOrNew(['email' => "{$role->value}@mini-erp.test"]);

            $user->forceFill([
                'name' => "Deneme {$role->label()}",
                'password' => 'password',
                'role' => $role,
            ])->save();
        }
    }
}
