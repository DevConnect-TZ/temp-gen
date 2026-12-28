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
        if (! Schema::hasColumn('pages', 'video_titles')) {
            Schema::table('pages', function (Blueprint $table) {
                $table->json('video_titles')->nullable()->after('thumbnails');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('pages', 'video_titles')) {
            Schema::table('pages', function (Blueprint $table) {
                $table->dropColumn('video_titles');
            });
        }
    }
};
