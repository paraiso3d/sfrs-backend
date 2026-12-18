<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddArchivedAtToFilesAndFolders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        foreach (['files', 'folders'] as $tableName) {
            if (!Schema::hasColumn($tableName, 'archived_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->timestamp('archived_at')->nullable()->index();
                });
            }

            // Items archived before this column existed start their 30 days from their last update.
            DB::table($tableName)
                ->where('is_archived', true)
                ->whereNull('archived_at')
                ->update(['archived_at' => DB::raw('COALESCE(updated_at, CURRENT_TIMESTAMP)')]);
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        foreach (['files', 'folders'] as $tableName) {
            if (Schema::hasColumn($tableName, 'archived_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropIndex(['archived_at']);
                    $table->dropColumn('archived_at');
                });
            }
        }
    }
}
