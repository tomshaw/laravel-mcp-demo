<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->string('check_number');
            $table->date('payment_date');
            $table->decimal('amount', 10, 2);
            $table->timestamps();

            $table->unique(['customer_id', 'check_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
