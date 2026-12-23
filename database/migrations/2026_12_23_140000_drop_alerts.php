<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Only for databases from when there were alerts and motion detection.
     */
    public function up(): void
    {
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('alert_settings');

        if (Schema::hasColumn('cameras', 'motion_frame')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->dropColumn(['motion_frame', 'failed_attempts']);
            });
        }
    }
};
