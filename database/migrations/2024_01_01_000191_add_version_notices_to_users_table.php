<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Bis zu welcher installierten Version hat der Administrator „Was ist neu“ gesehen,
            // und für welche verfügbare Version wurde er schon auf ein Update hingewiesen?
            $table->string('whatsnew_version', 64)->nullable();
            $table->string('update_notice_version', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['whatsnew_version', 'update_notice_version']);
        });
    }
};
