<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** O que fica dos pagamentos de uma conta excluída, por 5 anos: valor, data e CPF ou CNPJ do pagador (ErasedPayment). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erased_payments', function (Blueprint $table) {
            $table->id();
            $table->decimal('value', 10, 2);
            $table->date('paid_on')->index();
            $table->string('payer_document', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erased_payments');
    }
};
