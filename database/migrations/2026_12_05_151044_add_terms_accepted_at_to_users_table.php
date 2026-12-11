<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the member ticked "I agree to the Terms of use and Privacy policy"
     * at sign-up (Actions\Fortify\CreateNewUser). Null on every account
     * created before 2026-12-05: those members were never asked.
     *
     * shortcut: a timestamp, not a version. Which text was accepted is read
     * off the "Last updated" date in lang/{en,ar}/pages.php; add a version
     * column the first time the terms change in a way members must re-accept.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('terms_accepted_at')->nullable()->after('email_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('terms_accepted_at');
        });
    }
};
