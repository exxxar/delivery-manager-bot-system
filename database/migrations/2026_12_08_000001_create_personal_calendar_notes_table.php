<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_calendar_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->date('note_date');
            $table->string('title', 180);
            $table->text('body')->nullable();
            $table->string('priority', 16)->default('normal');
            $table->boolean('is_completed')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'note_date']);
            $table->index(['user_id', 'is_completed']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_calendar_notes');
    }
};
