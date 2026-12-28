<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->unsignedInteger('administration_id')->nullable()->default(null)->after('owned_by_id');
            $table->foreign('administration_id')
                ->references('id')->on('administrations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropForeign(['administration_id']);
            $table->dropColumn('administration_id');
        });
    }
};
