<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('trip_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('brand')->nullable();
            $table->decimal('quantity', 10, 3)->default(1);   // jumlah kemasan
            $table->decimal('size', 10, 3);                   // isi per kemasan
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('total_price');        // rupiah, total yang dibayar
            $table->decimal('base_quantity', 14, 3);          // otomatis: total dalam g/ml/pcs
            $table->decimal('unit_price', 14, 2);             // otomatis: Rp per kg/liter/pcs
            $table->boolean('is_promo')->default(false);
            $table->unsignedBigInteger('normal_price')->nullable(); // total harga normal kalau promo
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'trip_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trip_items');
    }
};
