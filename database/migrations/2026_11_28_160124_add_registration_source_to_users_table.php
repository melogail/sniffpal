<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a registration came from: the five UTM tags of the last tagged link
     * the visitor opened, or the site an untagged link was on. All six null
     * means a direct visit, or an account older than this migration.
     *
     * No index: the only reader is the Nova "Registration sources" report,
     * which groups the whole table, and .ai/rules/migrations.md asks for a
     * measurement before adding one.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('utm_source')->nullable()->after('locale');
            $table->string('utm_medium')->nullable()->after('utm_source');
            $table->string('utm_campaign')->nullable()->after('utm_medium');
            $table->string('utm_content')->nullable()->after('utm_campaign');
            $table->string('utm_term')->nullable()->after('utm_content');
            $table->string('referrer_host')->nullable()->after('utm_term');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'referrer_host']);
        });
    }
};
