<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('province');
            $t->decimal('lat', 8, 5);
            $t->decimal('lng', 8, 5);
            $t->enum('zone', ['rawan', 'pembanding']);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cities');
    }
};