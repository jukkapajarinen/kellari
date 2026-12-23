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
        Schema::create('disks', function (Blueprint $table) {
            $table->id();
            $table->string('identifier')->unique();
            $table->string('name');
            $table->string('path');
            $table->string('model')->nullable();
            $table->string('serial')->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('transport')->nullable();
            $table->boolean('rotational')->default(false);
            $table->boolean('present')->default(true);
            $table->boolean('smart_available')->default(false);
            $table->boolean('health_passed')->nullable();
            $table->float('temperature')->nullable();
            $table->unsignedInteger('power_on_hours')->nullable();
            $table->unsignedInteger('bad_sectors')->nullable();
            $table->json('partitions')->nullable();
            $table->json('smart')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('disks');
    }
};
