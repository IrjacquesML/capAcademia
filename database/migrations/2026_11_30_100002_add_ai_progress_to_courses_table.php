<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Avancement de la rédaction IA : étapes faites / étapes prévues et étape en cours.
        Schema::table('courses', function (Blueprint $table) {
            $table->unsignedSmallInteger('ai_progress_done')->default(0)->after('ai_error');
            $table->unsignedSmallInteger('ai_progress_total')->default(0)->after('ai_progress_done');
            $table->string('ai_progress_label')->nullable()->after('ai_progress_total');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['ai_progress_done', 'ai_progress_total', 'ai_progress_label']);
        });
    }
};
