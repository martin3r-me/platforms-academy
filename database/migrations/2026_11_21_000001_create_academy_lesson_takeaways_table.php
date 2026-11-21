<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Merksätze je Lektion — was die Lektion fürs HANDELN heißt, strukturiert (Vorgehen/Grenze + Anlass).
 * Ein Lehrer entwirft sie (draft), der Autor gibt sie frei (approved) oder lehnt ab (rejected).
 * lesson_hash = Stand des Lektionsinhalts beim Entwurf; ändert sich die Lektion, wird neu entworfen,
 * die neue Freigabe löst die alte ab (retired).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('academy_lesson_takeaways')) {
            return;
        }

        Schema::create('academy_lesson_takeaways', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('academy_lesson_id')->constrained('academy_lessons')->cascadeOnDelete();
            $table->string('kind', 16)->default('rule');      // rule = Vorgehen · avoid = Grenze
            $table->string('trigger', 500)->nullable();        // Anlass; leer = gilt immer
            $table->text('text');
            $table->text('why')->nullable();
            $table->string('status', 16)->default('draft');   // draft | approved | rejected | retired
            $table->string('lesson_hash', 64)->nullable();
            $table->foreignId('drafted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['academy_lesson_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_lesson_takeaways');
    }
};
