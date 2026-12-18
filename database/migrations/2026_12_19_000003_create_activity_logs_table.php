<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateActivityLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();   // who did it (null = system or a download link)
                $table->unsignedBigInteger('owner_id')->nullable();  // whose file/folder it was
                $table->string('action', 40);
                $table->unsignedBigInteger('file_id')->nullable();
                $table->unsignedBigInteger('folder_id')->nullable();
                $table->string('item_name')->nullable();             // kept so history reads well after deletes/renames
                $table->string('description', 500);
                $table->text('details')->nullable();                 // JSON: old/new names, email, permission...
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->nullable();

                // Logs outlive what they describe: deleting a user, file or folder keeps the entry
                $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
                $table->foreign('owner_id')->references('id')->on('users')->onDelete('set null');
                $table->foreign('file_id')->references('id')->on('files')->onDelete('set null');
                $table->foreign('folder_id')->references('id')->on('folders')->onDelete('set null');

                $table->index(['owner_id', 'created_at']);
                $table->index(['user_id', 'created_at']);
                $table->index('action');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('activity_logs');
    }
}
