<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Plan du cours établi par l'IA, conservé pendant la rédaction : si elle est interrompue
        // (IA saturée), elle reprend au chapitre où elle s'était arrêtée, avec le même plan.
        Schema::table('courses', function (Blueprint $table) {
            $table->json('ai_plan')->nullable()->after('ai_progress_label');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('ai_plan');
        });
    }
};
