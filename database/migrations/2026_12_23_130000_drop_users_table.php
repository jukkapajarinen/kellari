<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Only for databases from before people logged in with their Linux user.
     */
    public function up(): void
    {
        Schema::dropIfExists('users');
    }
};
