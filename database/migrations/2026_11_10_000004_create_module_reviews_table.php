<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('feature_key')->index();
            $table->string('status', 20)->default('running');
            $table->text('summary')->nullable();
            $table->json('findings')->nullable();
            $table->json('changed_files')->nullable();
            $table->json('checks')->nullable();
            $table->longText('log')->nullable();
            $table->json('usage')->nullable();
            $table->string('model')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('cancel_requested')->default(false);
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_reviews');
    }
};
