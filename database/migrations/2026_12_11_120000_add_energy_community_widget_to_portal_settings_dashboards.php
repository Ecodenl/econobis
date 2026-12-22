<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('portal_settings_dashboards') || !Schema::hasTable('portal_settings_dashboard_widgets')) {
            return;
        }

        $dashboards = DB::table('portal_settings_dashboards')->pluck('id');

        foreach ($dashboards as $dashboardId) {
            $exists = DB::table('portal_settings_dashboard_widgets')
                ->where('portal_settings_dashboard_id', $dashboardId)
                ->where('code_ref', 'energiegemeenschap-schrijf-je-in')
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('portal_settings_dashboard_widgets')->insert([
                'portal_settings_dashboard_id' => $dashboardId,
                'code_ref' => 'energiegemeenschap-schrijf-je-in',
                'order' => 4,
                'title' => 'Energiegemeenschappen',
                'text' => 'Doe mee met onze energiegemeenschappen en participeer',
                'button_text' => 'Energiegemeenschappen',
                'button_link' => 'inschrijven-energiegemeenschappen',
                'widget_image_file_name' => 'energiegemeenschap-schrijf-je-in.png',
                'show_group_id' => null,
                'background_color' => '',
                'text_color' => '',
                'active' => 1,
                'hide_group_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('portal_settings_dashboard_widgets')) {
            return;
        }

        DB::table('portal_settings_dashboard_widgets')
            ->where('code_ref', 'energiegemeenschap-schrijf-je-in')
            ->delete();
    }
};
