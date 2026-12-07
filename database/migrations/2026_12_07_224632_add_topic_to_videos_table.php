<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Videos can now be maths questions as well as the original grid puzzle, so the grid columns become optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->string('topic', 48)->default('odd_one_out')->after('puzzle_hash');
            $table->text('question')->nullable()->after('topic');
            $table->string('answer', 64)->nullable()->after('question');

            $table->string('base_number', 16)->nullable()->change();
            $table->string('odd_number', 16)->nullable()->change();
            $table->unsignedTinyInteger('grid_rows')->nullable()->change();
            $table->unsignedTinyInteger('grid_cols')->nullable()->change();
            $table->unsignedTinyInteger('answer_row')->nullable()->change();
            $table->unsignedTinyInteger('answer_col')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Maths videos cannot exist without the grid columns.
        DB::table('videos')->where('topic', '!=', 'odd_one_out')->delete();

        Schema::table('videos', function (Blueprint $table) {
            $table->dropColumn(['topic', 'question', 'answer']);

            $table->string('base_number', 16)->nullable(false)->change();
            $table->string('odd_number', 16)->nullable(false)->change();
            $table->unsignedTinyInteger('grid_rows')->nullable(false)->change();
            $table->unsignedTinyInteger('grid_cols')->nullable(false)->change();
            $table->unsignedTinyInteger('answer_row')->nullable(false)->change();
            $table->unsignedTinyInteger('answer_col')->nullable(false)->change();
        });
    }
};
