<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paramètres de la plateforme, modifiables par le super administrateur (clé → valeur).
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        // Frais de maintenance payés par Mobile Money (déclarés par l'étudiant, validés par le super admin).
        Schema::create('maintenance_payments', function (Blueprint $table) {
            $table->id();
            // Le paiement reste dans la comptabilité même si le compte est supprimé.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payer_name');
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('amount');
            $table->string('currency', 10);
            $table->string('operator', 60);
            $table->string('receiving_number', 40)->nullable();
            $table->string('payer_phone', 40);
            $table->string('reference', 100);
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'period_start']);
            $table->index('reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_payments');
        Schema::dropIfExists('settings');
    }
};
