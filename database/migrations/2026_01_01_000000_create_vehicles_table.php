<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('registration', 8);
            $table->string('make')->nullable();
            $table->string('model')->nullable();
            $table->string('fuel_type')->nullable();
            $table->unsignedInteger('engine_capacity')->nullable()->comment('cc');
            $table->date('first_registered_on')->nullable()->comment('DVLA gives month precision; stored as the 1st');
            $table->timestamps();
            $table->unique(['user_id', 'registration']);
        });

        Schema::create('mileage_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->date('recorded_on');
            $table->unsignedInteger('mileage');
            $table->timestamps();
            $table->index(['vehicle_id', 'recorded_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mileage_records');
        Schema::dropIfExists('vehicles');
    }
};
