<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->foreignId('product_line_id')->constrained();
            $table->string('product_scale', 10);
            $table->string('product_vendor');
            $table->text('product_description');
            $table->unsignedSmallInteger('quantity_in_stock');
            $table->decimal('buy_price', 10, 2);
            $table->decimal('msrp', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
