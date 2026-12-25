<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('business', 'tenant_uuid')) {
            Schema::table('business', function (Blueprint $table) {
                $table->string('tenant_uuid', 36)->nullable()->unique();
            });
        }

        // Backfill every existing business with a unique UUID
        $businesses = DB::table('business')->whereNull('tenant_uuid')->get(['id']);
        foreach ($businesses as $biz) {
            DB::table('business')
                ->where('id', $biz->id)
                ->update(['tenant_uuid' => (string) Str::uuid()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('business', 'tenant_uuid')) {
            Schema::table('business', function (Blueprint $table) {
                $table->dropUnique(['tenant_uuid']);
                $table->dropColumn('tenant_uuid');
            });
        }
    }
};
