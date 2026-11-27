<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The phone's Firebase (FCM) token lives on the sign-in row itself, so
     * every path that deletes a sign-in (logout, password change, account
     * deletion, expiry pruning) also stops its pushes. Indexed because
     * RegisterPushToken looks a token up across all rows on every sign-in.
     */
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('push_token', 512)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropIndex(['push_token']);
            $table->dropColumn('push_token');
        });
    }
};
