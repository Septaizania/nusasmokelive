<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('air_readings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id')->constrained()->cascadeOnDelete();
            $t->dateTime('observed_at');            // WIB
            $t->float('pm25')->nullable();
            $t->float('pm10')->nullable();
            $t->float('co')->nullable();
            $t->float('no2')->nullable();
            $t->float('so2')->nullable();
            $t->float('o3')->nullable();
            $t->unique(['city_id', 'observed_at']); // cegah duplikat
            $t->index('observed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('air_readings');
    }
};