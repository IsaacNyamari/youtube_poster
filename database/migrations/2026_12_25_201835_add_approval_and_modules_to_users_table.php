<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * New accounts wait for an administrator's approval and only open the modules they were given.
 * Accounts that already exist stay approved and keep both modules; the administrator can narrow them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable()->after('is_admin');
            $table->json('modules')->nullable()->after('approved_at');
        });

        DB::table('users')->update([
            'approved_at' => now(),
            'modules' => json_encode(['maths', 'bible']),
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['approved_at', 'modules']);
        });
    }
};
