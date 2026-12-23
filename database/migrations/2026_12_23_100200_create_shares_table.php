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
        Schema::create('shares', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('path');
            $table->string('comment')->nullable();
            $table->boolean('read_only')->default(false);
            $table->boolean('smb_enabled')->default(true);
            $table->boolean('smb_guest')->default(false);
            $table->string('smb_valid_users')->nullable();
            $table->boolean('nfs_enabled')->default(false);
            $table->string('nfs_clients')->nullable();
            $table->boolean('dlna_enabled')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shares');
    }
};
