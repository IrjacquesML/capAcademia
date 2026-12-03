<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Suivi des imports de cours traités en file d'attente (CSV, Excel, JSON, texte délimité).
     * Une ligne = un fichier envoyé ; le front interroge son statut jusqu'à « completed » ou « failed ».
     */
    public function up(): void
    {
        Schema::create('course_imports', function (Blueprint $table) {
            $table->id();
            // Identifiant public (URL de suivi) : évite d'exposer des identifiants séquentiels.
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('faculty_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            // Rempli une fois le cours créé ; null si l'import échoue.
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();

            $table->string('format', 10);              // csv | xlsx | json | txt
            $table->string('original_name');
            $table->string('stored_path')->nullable(); // disque « local », hors du dossier public
            $table->string('title')->nullable();       // titre imposé par l'administrateur
            $table->boolean('publish')->default(true);

            $table->string('status', 20)->default('pending')->index(); // pending | processing | completed | failed
            $table->unsignedInteger('chapters_count')->default(0);
            $table->unsignedInteger('questions_count')->default(0);
            $table->unsignedInteger('rows_rejected')->default(0);
            $table->json('report')->nullable();        // erreurs ligne par ligne et remarques
            $table->string('error')->nullable();       // cause d'un échec global

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_imports');
    }
};
