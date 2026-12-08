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
        Schema::create('expert_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->restrictOnDelete();
            $table->foreignId('expert_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained()->restrictOnDelete();
            $table->text('findings')->nullable();
            $table->text('damage_description')->nullable();
            $table->decimal('repair_estimate', 12, 2)->nullable();
            $table->unsignedInteger('repair_duration_days')->nullable();
            $table->text('recommendations')->nullable();
            $table->string('status', 30);
            $table->text('rejection_reason')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('validated_at')->nullable();
            $table->timestamps();
            // Un seul rapport validé par dossier : MySQL n'a pas d'index unique partiel,
            // on passe par une colonne générée (NULL sauf si validé) dotée d'un index unique.
            // Les NULL ne sont pas comparés entre eux : seuls les rapports validés sont contraints.
            $table->unsignedBigInteger('validated_claim_id')
                ->nullable()
                ->virtualAs("CASE WHEN status = 'validated' THEN claim_id ELSE NULL END");
            $table->unique('validated_claim_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expert_reports');
    }
};
