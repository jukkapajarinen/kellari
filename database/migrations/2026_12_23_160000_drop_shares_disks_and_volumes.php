<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Only for databases from before these were read from the system itself.
     */
    public function up(): void
    {
        Schema::dropIfExists('shares');
        Schema::dropIfExists('disks');
        Schema::dropIfExists('volumes');
    }
};
