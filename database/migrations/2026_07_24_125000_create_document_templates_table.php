<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which shipped design a branch prints for each kind of document.
 *
 * Deliberately NOT merged with id_card_templates: that table is a layout *designer* — the user
 * picks which fields appear, the colour and whether to show a QR code, and may create many per
 * branch. This is a *picker* over a fixed set of layouts we ship, with exactly one default per
 * document type. Forcing both into one table would mean nullable field/colour/QR columns on
 * rows that never use them, and a design_key on rows that have no variants.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();

            $table->enum('type', ['transcript', 'admit_card', 'exam_routine', 'seat_plan']);
            $table->string('design_key');           // e.g. "design-1"
            $table->boolean('is_default')->default(false);
            $table->json('config')->nullable();     // per-branch tweaks on top of the design

            $table->timestamps();

            // One row per branch per type per design; the default is flagged among them.
            $table->unique(['branch_id', 'type', 'design_key'], 'document_template_unique');
            $table->index(['branch_id', 'type', 'is_default'], 'document_template_default_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_templates');
    }
};
