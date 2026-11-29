<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Roles
        $adminRole = Role::factory()->create([
            'name' => 'Admin',
            'slug' => 'admin',
            'description' => 'Quản trị toàn hệ thống',
        ]);
        $managerRole = Role::factory()->create([
            'name' => 'Manager',
            'slug' => 'manager',
            'description' => 'Quản lý cửa hàng',
        ]);
        $employeeRole = Role::factory()->create([
            'name' => 'Nhân viên',
            'slug' => 'employee',
            'description' => 'Nhân viên bán hàng / phục vụ',
        ]);

        // 2. Demo accounts
        User::factory()->create([
            'name' => 'Admin Hệ Thống',
            'email' => 'admin@achoen.com',
            'password' => Hash::make('password'),
            'role_id' => $adminRole->id,
        ]);
        User::factory()->create([
            'name' => 'Quản Lý Cửa Hàng',
            'email' => 'manager@achoen.com',
            'password' => Hash::make('password'),
            'role_id' => $managerRole->id,
        ]);
        User::factory()->create([
            'name' => 'Nhân Viên Phục Vụ',
            'email' => 'employee@achoen.com',
            'password' => Hash::make('password'),
            'role_id' => $employeeRole->id,
        ]);

        // 3. Stores - 5 cửa hàng A Choén
        $stores = Store::factory()->count(5)->create([
            'is_active' => true,
        ]);

        // 4. Positions
        $positions = [
            'quan_ly' => Position::factory()->create([
                'name' => 'Quản lý',
                'code' => 'QL01',
                'base_salary' => 7000000,
                'hourly_rate' => 40000,
                'description' => 'Quản lý cửa hàng',
                'is_active' => true,
            ]),
            'phuc_vu' => Position::factory()->create([
                'name' => 'Phục vụ',
                'code' => 'PV01',
                'base_salary' => 4000000,
                'hourly_rate' => 25000,
                'description' => 'Nhân viên phục vụ',
                'is_active' => true,
            ]),
            'thu_ngan' => Position::factory()->create([
                'name' => 'Thu ngân',
                'code' => 'TN01',
                'base_salary' => 4200000,
                'hourly_rate' => 27000,
                'description' => 'Nhân viên thu ngân',
                'is_active' => true,
            ]),
            'dau_bep' => Position::factory()->create([
                'name' => 'Đầu bếp',
                'code' => 'DB01',
                'base_salary' => 6000000,
                'hourly_rate' => 35000,
                'description' => 'Đầu bếp nướng',
                'is_active' => true,
            ]),
            'phu_bep' => Position::factory()->create([
                'name' => 'Phụ bếp',
                'code' => 'PB01',
                'base_salary' => 4500000,
                'hourly_rate' => 28000,
                'description' => 'Phụ bếp hỗ trợ',
                'is_active' => true,
            ]),
        ];

        // 5. Employees - 50 nhân viên
        Employee::factory()->count(50)->create(function () use ($stores, $positions) {
            $store = $stores->random();
            $position = $positions[array_rand($positions)];
            return [
                'store_id' => $store->id,
                'position_id' => $position->id,
            ];
        });

        // 6. Shifts - 3 ca làm cho mỗi cửa hàng
        $pvPosition = $positions['phuc_vu'];
        foreach ($stores as $store) {
            Shift::create([
                'store_id' => $store->id,
                'position_id' => $pvPosition->id,
                'name' => 'Ca sáng',
                'code' => 'SH' . str_pad($store->id, 2, '0', STR_PAD_LEFT) . '01',
                'start_time' => '06:00:00',
                'end_time' => '14:00:00',
                'break_minutes' => 30,
                'is_active' => true,
            ]);
            Shift::create([
                'store_id' => $store->id,
                'position_id' => $pvPosition->id,
                'name' => 'Ca chiều',
                'code' => 'SH' . str_pad($store->id, 2, '0', STR_PAD_LEFT) . '02',
                'start_time' => '14:00:00',
                'end_time' => '22:00:00',
                'break_minutes' => 30,
                'is_active' => true,
            ]);
            Shift::create([
                'store_id' => $store->id,
                'position_id' => $pvPosition->id,
                'name' => 'Ca tối',
                'code' => 'SH' . str_pad($store->id, 2, '0', STR_PAD_LEFT) . '03',
                'start_time' => '22:00:00',
                'end_time' => '06:00:00',
                'break_minutes' => 45,
                'is_active' => true,
            ]);
        }
    }
}
