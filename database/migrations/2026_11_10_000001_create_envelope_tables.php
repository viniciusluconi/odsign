<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        // Envelopes e modelos compartilham a mesma estrutura (is_template).
        Schema::create('envelopes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users');
            $table->boolean('is_template')->default(false)->index();
            $table->string('template_name')->nullable();
            $table->text('template_description')->nullable();
            $table->uuid('template_id')->nullable()->index();
            $table->unsignedInteger('template_use_count')->default(0);
            $table->timestamp('template_last_used_at')->nullable();
            $table->string('subject', 100)->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('created')->index();
            $table->boolean('signing_order_enabled')->default(false);
            $table->unsignedInteger('current_routing_order')->default(1);
            $table->boolean('reminder_enabled')->default(false);
            $table->unsignedInteger('reminder_delay_days')->default(1);
            $table->unsignedInteger('reminder_frequency_days')->default(2);
            $table->unsignedInteger('reminder_max')->default(3);
            $table->unsignedInteger('reminders_sent')->default(0);
            $table->timestamp('last_reminder_at')->nullable();
            $table->boolean('expire_enabled')->default(true);
            $table->unsignedInteger('expire_after_days')->default(120);
            $table->unsignedInteger('expire_warn_days')->default(0);
            $table->boolean('expire_warned')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->boolean('allow_reassign')->default(false);
            $table->boolean('allow_comments')->default(false);
            $table->boolean('envelope_id_stamping')->default(true);
            $table->string('category')->nullable();
            $table->foreignId('folder_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->string('void_reason', 200)->nullable();
            $table->string('final_document_path')->nullable();
            $table->string('certificate_path')->nullable();
            $table->string('final_sha256', 64)->nullable()->index();
            $table->string('original_sha256', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['account_id', 'status', 'updated_at']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('envelope_id');
            $table->foreign('envelope_id')->references('id')->on('envelopes')->cascadeOnDelete();
            $table->unsignedInteger('order')->default(1);
            $table->string('name');
            $table->string('original_path');
            $table->string('pdf_path');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('pages')->default(1);
            $table->json('page_sizes')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('recipients', function (Blueprint $table) {
            $table->id();
            $table->uuid('envelope_id');
            $table->foreign('envelope_id')->references('id')->on('envelopes')->cascadeOnDelete();
            $table->string('type')->default('signer'); // signer|in_person_signer|cc|viewer
            $table->string('role_name')->nullable();   // modelos
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('routing_order')->default(1);
            $table->string('status')->default('created');
            $table->string('access_code')->nullable();
            $table->text('private_message')->nullable();
            $table->unsignedTinyInteger('color_index')->default(0);
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->string('decline_reason', 500)->nullable();
            $table->string('signed_ip', 45)->nullable();
            $table->text('signed_user_agent')->nullable();
            $table->string('signature_type')->nullable(); // style|draw|upload
            $table->string('signature_path')->nullable();
            $table->string('initials_path')->nullable();
            $table->string('signature_hash', 16)->nullable();
            $table->timestamps();
        });

        Schema::create('fields', function (Blueprint $table) {
            $table->id();
            $table->uuid('envelope_id');
            $table->foreign('envelope_id')->references('id')->on('envelopes')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->unsignedInteger('page')->default(1);
            $table->decimal('x', 8, 2);
            $table->decimal('y', 8, 2);
            $table->decimal('width', 8, 2);
            $table->decimal('height', 8, 2);
            $table->boolean('required')->default(true);
            $table->boolean('read_only')->default(false);
            $table->string('label')->nullable();
            $table->string('tooltip')->nullable();
            $table->text('default_value')->nullable();
            $table->text('value')->nullable();
            $table->json('options')->nullable();
            $table->string('validation')->default('none');
            $table->unsignedInteger('max_length')->default(4000);
            $table->string('font')->default('helvetica');
            $table->unsignedTinyInteger('font_size')->default(10);
            $table->string('font_color')->default('#000000');
            $table->timestamp('filled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('envelope_id');
            $table->foreign('envelope_id')->references('id')->on('envelopes')->cascadeOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('description');
            $table->string('actor_name')->nullable();
            $table->string('actor_email')->nullable();
            $table->string('source')->default('web');
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('document_sha256', 64)->nullable();
            $table->string('envelope_status')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at', 3)->useCurrent();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('company')->nullable();
            $table->boolean('shared')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('user_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('full_name');
            $table->string('initials', 10);
            $table->string('type'); // style|draw|upload
            $table->string('font')->nullable();
            $table->string('signature_path');
            $table->string('initials_path')->nullable();
            $table->boolean('is_default')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['user_signatures', 'contacts', 'audit_events', 'fields', 'recipients', 'documents', 'envelopes', 'folders'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
