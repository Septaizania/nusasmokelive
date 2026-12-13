<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotspots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id')->constrained()->cascadeOnDelete();
            $t->decimal('latitude', 8, 5);
            $t->decimal('longitude', 8, 5);
            $t->dateTime('acquired_at');            // sudah dikonversi ke WIB
            $t->date('acq_date');                   // tanggal WIB
            $t->string('confidence', 10)->nullable();
            $t->float('frp')->nullable();
            $t->float('distance_km')->nullable();   // jarak ke kota terdekat
            $t->unique(['latitude', 'longitude', 'acquired_at']);
            $t->index(['city_id', 'acq_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspots');
    }
};