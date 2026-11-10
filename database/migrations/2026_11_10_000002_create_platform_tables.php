<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('active'); // active|overdue|canceled|courtesy
            $table->decimal('value', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->boolean('courtesy')->default(false);
            $table->string('billing_type')->default('UNDEFINED'); // PIX|BOLETO|CREDIT_CARD|UNDEFINED
            $table->date('next_due_date')->nullable();
            $table->string('asaas_subscription_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('value', 10, 2);
            $table->date('due_date');
            $table->string('status')->default('pending'); // pending|received|overdue|canceled|refunded
            $table->string('billing_type')->default('UNDEFINED');
            $table->string('description')->nullable();
            $table->string('invoice_url')->nullable();
            $table->string('asaas_payment_id')->nullable()->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('area')->default('app'); // app|superadmin
            $table->boolean('default_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('feature_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('feature_key')->index();
            $table->string('scope'); // plan|account|user
            $table->unsignedBigInteger('scope_id');
            $table->boolean('enabled');
            $table->timestamps();
            $table->unique(['feature_key', 'scope', 'scope_id']);
        });

        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('type')->unique(); // asaas|s3|mail|webhooks
            $table->text('credentials')->nullable(); // cifrado
            $table->boolean('active')->default(false);
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('impersonator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->string('target_id')->nullable();
            $table->string('description')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['target_type', 'target_id']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('url');
            $table->json('events');
            $table->text('secret');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_id')->constrained()->cascadeOnDelete();
            $table->string('event');
            $table->json('payload');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('response')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['webhook_deliveries', 'api_tokens', 'webhooks', 'settings', 'activity_log', 'integrations', 'feature_overrides', 'features', 'payments', 'subscriptions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
