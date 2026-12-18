<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateFileSharesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('file_shares')) {
            Schema::create('file_shares', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('owner_id');
                $table->unsignedBigInteger('shared_with_id');
                $table->unsignedBigInteger('file_id')->nullable();
                $table->unsignedBigInteger('folder_id')->nullable();
                $table->string('permission', 10)->default('viewer'); // viewer | editor
                $table->timestamps();

                $table->foreign('owner_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('shared_with_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('file_id')->references('id')->on('files')->onDelete('cascade');
                $table->foreign('folder_id')->references('id')->on('folders')->onDelete('cascade');

                $table->unique(['file_id', 'shared_with_id']);
                $table->unique(['folder_id', 'shared_with_id']);
                $table->index('shared_with_id');
            });
        }

        // Who uploaded a file. Differs from user_id when an editor uploads into someone's shared folder.
        if (!Schema::hasColumn('files', 'uploaded_by')) {
            Schema::table('files', function (Blueprint $table) {
                $table->unsignedBigInteger('uploaded_by')->nullable()->after('user_id');
                $table->foreign('uploaded_by')->references('id')->on('users')->onDelete('set null');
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
        if (Schema::hasColumn('files', 'uploaded_by')) {
            Schema::table('files', function (Blueprint $table) {
                $table->dropForeign(['uploaded_by']);
                $table->dropColumn('uploaded_by');
            });
        }

        Schema::dropIfExists('file_shares');
    }
}
