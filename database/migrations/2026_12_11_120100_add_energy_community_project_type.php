<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('project_type')) {
            return;
        }

        $exists = DB::table('project_type')
            ->where('code_ref', 'energy_community')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('project_type')->updateOrInsert(
            ['id' => 9],
            [
                'id' => 9,
                'name' => 'Energiegemeenschap',
                'code_ref' => 'energy_community',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable('project_type')) {
            return;
        }

        DB::table('project_type')
            ->where('code_ref', 'energy_community')
            ->delete();
    }
};
