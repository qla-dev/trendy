<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CompanyAccessSeeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection('mysql');
        $db->transaction(function () use ($db) {
            $db->table('companies')->insertOrIgnore([
                ['slug' => Company::TRENDY, 'name' => 'Trendy'],
                ['slug' => Company::ALKUS, 'name' => 'Alkus'],
                ['slug' => Company::QLA, 'name' => 'qla.dev'],
            ]);
            $ids = $db->table('companies')->pluck('id', 'slug');

            $db->table('users')->select('id', 'username')->whereNull('company_id')
                ->chunkById(200, function ($users) use ($db, $ids) {
                    $groups = $users->groupBy(fn ($user) => $user->username === 'qla.dev' ? Company::QLA : Company::TRENDY);
                    foreach ($groups as $slug => $members) {
                        $db->table('users')->whereNull('company_id')->whereIn('id', $members->pluck('id'))
                            ->update(['company_id' => $ids[$slug]]);
                    }
                });
        });
    }
};
