<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Demandes de changement de classe (faculté + option + niveau), validées par un administrateur.
        Schema::create('class_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Classe au moment de la demande (historique) …
            $table->foreignId('from_faculty_id')->nullable()->constrained('faculties')->nullOnDelete();
            $table->foreignId('from_option_id')->nullable()->constrained('options')->nullOnDelete();
            $table->foreignId('from_promotion_id')->nullable()->constrained('promotions')->nullOnDelete();

            // … et classe demandée.
            $table->foreignId('faculty_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();

            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_change_requests');
    }
};
