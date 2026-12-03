<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parties d'un cours (« I. Le concept et les bases ») : elles regroupent des chapitres consécutifs.
 * Facultatives : un chapitre sans partie (section_id NULL) reste affiché normalement, si bien que
 * les cours existants ne changent pas. L'ordre de lecture reste celui de chapters.position.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->longText('introduction')->nullable(); // texte d'ouverture de la partie (HTML assaini)
            $table->longText('conclusion')->nullable();   // texte de clôture de la partie (HTML assaini)
            $table->unsignedInteger('position')->default(1);
            $table->timestamps();

            $table->index(['course_id', 'position']);
        });

        Schema::table('chapters', function (Blueprint $table) {
            // Supprimer une partie ne supprime pas ses chapitres : ils redeviennent « sans partie ».
            $table->foreignId('section_id')->nullable()->after('course_id')
                ->constrained('course_sections')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chapters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('section_id');
        });

        Schema::dropIfExists('course_sections');
    }
};
