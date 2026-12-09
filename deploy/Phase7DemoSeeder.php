<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;

class Phase7DemoSeeder extends DemoSeeder
{
    public function run(): void
    {
        $connection = DB::connection();

        if (! app()->environment('production') || $connection->getDriverName() !== 'mysql'
            || $connection->getConfig('host') !== 'mysql' || $connection->getDatabaseName() !== 'qlda_phase7_demo'
            || $connection->getConfig('username') !== 'qlda_phase7') {
            throw new LogicException('Use the isolated Phase 7 demo service.');
        }

        if (! $connection->selectOne("SELECT GET_LOCK('qlda_phase7_demo_seed', 0) AS acquired")->acquired) {
            throw new LogicException('Demo initialization is already running.');
        }

        try {
            parent::run();
        } finally {
            $connection->selectOne("SELECT RELEASE_LOCK('qlda_phase7_demo_seed')");
        }
    }

    protected function validateDatabase(): void
    {
        $password = getenv('DEPLOY_DEMO_PASSWORD');
        if (! is_string($password) || strlen($password) < 20 || strlen($password) > 72
            || User::query()->exists()) {
            throw new LogicException('Use a freshly migrated demo database and a separate 20–72 byte demo password.');
        }
    }

    protected function seedDemo(CarbonImmutable $now): void
    {
        parent::seedDemo($now);

        // Replace the Phase 6 fixture password on every account before committing.
        User::query()->update(['password' => Hash::make(getenv('DEPLOY_DEMO_PASSWORD'))]);
    }
}
