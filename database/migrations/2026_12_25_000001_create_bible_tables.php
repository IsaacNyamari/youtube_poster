<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bible_translations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('bible_verses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('translation_id')->constrained('bible_translations')->cascadeOnDelete();
            $table->unsignedTinyInteger('book');
            $table->unsignedSmallInteger('chapter');
            $table->unsignedSmallInteger('verse');
            $table->text('text');
            // Fingerprints used to leave repeated and parallel passages out of "where is this from?" questions.
            $table->char('text_hash', 40);
            $table->char('opening_hash', 40);
            $table->char('closing_hash', 40);

            $table->unique(['translation_id', 'book', 'chapter', 'verse'], 'bible_verses_reference_unique');
            $table->index(['translation_id', 'text_hash']);
            $table->index(['translation_id', 'opening_hash']);
            $table->index(['translation_id', 'closing_hash']);
        });

        Schema::create('bible_characters', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('identity');
            $table->json('references');
            $table->json('facts');
            $table->json('events');
            $table->string('difficulty', 10)->default('easy');
            $table->string('status', 10)->default('pending')->index();
            $table->timestamps();
        });

        Schema::create('bible_quotes', function (Blueprint $table) {
            $table->id();
            $table->string('speaker');
            $table->string('reference', 64);
            // Must be copied exactly from the verse in the active translation.
            $table->text('excerpt');
            $table->string('difficulty', 10)->default('medium');
            $table->string('status', 10)->default('pending')->index();
            $table->timestamps();
        });

        Schema::create('bible_facts', function (Blueprint $table) {
            $table->id();
            $table->string('statement');
            $table->boolean('is_true');
            $table->string('reference', 64);
            $table->string('difficulty', 10)->default('easy');
            $table->string('status', 10)->default('pending')->index();
            $table->timestamps();
        });

        Schema::create('bible_collections', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('topic', 60)->nullable();
            $table->json('references');
            $table->string('status', 10)->default('pending')->index();
            $table->timestamps();
        });

        Schema::create('bible_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('translation_id')->nullable()->constrained('bible_translations')->cascadeOnDelete();
            $table->string('template', 32);
            $table->string('category', 24)->index();
            $table->string('difficulty', 10);
            $table->string('prompt', 500);
            $table->text('passage')->nullable();
            $table->json('options');
            $table->string('answer');
            $table->string('reference', 64)->nullable();
            // What the question was built from, e.g. "43.3.16", "book:5" or a curated record's id.
            $table->string('subject', 64);
            $table->char('hash', 40)->unique();
            $table->string('status', 10)->default('approved')->index();
            $table->timestamps();
        });

        Schema::create('bible_daily_verses', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('reference', 64)->index();
            $table->text('reflection')->nullable();
            $table->timestamps();
        });

        Schema::create('bible_quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // A copy of each question as it was asked, so history survives later edits.
            $table->json('questions');
            $table->json('answers')->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedSmallInteger('total');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bible_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('video_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 32)->index();
            $table->text('message');
            $table->timestamps();
        });

        Schema::table('videos', function (Blueprint $table) {
            $table->foreignId('bible_question_id')->nullable()->constrained('bible_questions')->nullOnDelete();
            $table->foreignId('bible_daily_verse_id')->nullable()->constrained('bible_daily_verses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('videos')->whereIn('topic', ['bible_quiz', 'bible_verse'])->delete();

        Schema::table('videos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bible_question_id');
            $table->dropConstrainedForeignId('bible_daily_verse_id');
        });

        foreach (['logs', 'quiz_attempts', 'daily_verses', 'questions', 'collections', 'facts', 'quotes', 'characters', 'verses', 'translations'] as $name) {
            Schema::dropIfExists('bible_'.$name);
        }
    }
};
