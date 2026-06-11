<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->unsignedInteger('quantity_ordered');
            $table->decimal('price_each', 10, 2);
            $table->unsignedSmallInteger('order_line_number');
            $table->timestamps();

            $table->unique(['order_id', 'order_line_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_details');
    }
};
