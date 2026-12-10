<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('address_dongles', function (Blueprint $table) {
            $table->date('date_delivery')->nullable()->after('date_end');
            $table->date('date_return')->nullable()->after('date_delivery');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('address_dongles', function (Blueprint $table) {
            $table->dropColumn('date_return');
            $table->dropColumn('date_delivery');
        });
    }
};
