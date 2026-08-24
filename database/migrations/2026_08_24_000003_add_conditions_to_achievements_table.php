<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->string('unlock_type', 20)->default('url_param')->after('key');
            $table->string('condition_type', 30)->nullable()->after('unlock_type');
            $table->unsignedInteger('condition_threshold')->nullable()->after('condition_type');
        });
    }

    public function down(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->dropColumn(['unlock_type', 'condition_type', 'condition_threshold']);
        });
    }
};
