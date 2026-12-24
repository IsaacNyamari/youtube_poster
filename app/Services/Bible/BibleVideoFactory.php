<?php

namespace App\Services\Bible;

use App\Models\BibleDailyVerse;
use App\Models\BibleQuestion;
use App\Models\Video;
use App\Services\Shorts\PuzzleGenerator;
use App\Services\Shorts\PuzzleTopics;
use App\Services\Shorts\ShortsSettings;
use Carbon\CarbonImmutable;

/**
 * Turns questions and daily verses into pending videos, which then use the normal render and publishing queue.
 */
class BibleVideoFactory
{
    private const LINE_LENGTH = 32;

    private const TAGS = ['Shorts', 'Bible', 'BibleQuiz', 'Scripture', 'BibleStudy', 'Christian'];

    public function __construct(private PuzzleGenerator $puzzles, private Scripture $scripture) {}

    public function fromQuestion(BibleQuestion $question): Video
    {
        $blocks = [$this->wrap($question->prompt)];

        if ($question->passage) {
            $blocks[] = $this->wrap($question->passage);
        }

        $blocks[] = count($question->options) === 2
            ? 'TRUE  or  FALSE?'
            : implode("\n", array_map(fn (string $option, int $i): string => 'ABCD'[$i].'.  '.$option, $question->options, array_keys($question->options)));

        $category = config("bible.categories.{$question->category}");
        $tags = $this->tags(self::TAGS);

        return $this->create([
            'topic' => PuzzleTopics::BIBLE_QUIZ,
            'title' => "Bible Quiz: {$category} - Can You Answer?",
            'description' => "Test your Bible knowledge: {$category}. Comment your answer below!\n\n".$this->hashtags($tags),
            'tags' => $tags,
            'question' => implode("\n\n", $blocks),
            'answer' => mb_substr($question->answer, 0, 64),
            'puzzle_hash' => $question->hash,
            'bible_question_id' => $question->id,
        ], 'Comment your answer below!');
    }

    public function fromDailyVerse(BibleDailyVerse $daily): ?Video
    {
        $verse = $this->scripture->find($daily->reference);

        if ($verse === null) {
            return null;
        }

        $tags = $this->tags(['Shorts', 'Bible', 'VerseOfTheDay', 'DailyVerse', 'Scripture', 'Christian']);

        return $this->create([
            'topic' => PuzzleTopics::BIBLE_VERSE,
            'title' => 'Verse of the Day: '.$daily->reference.' ('.CarbonImmutable::parse($daily->date)->format('M j, Y').')',
            'description' => $this->verseDescription($daily, $tags),
            'tags' => $tags,
            'question' => $this->wrap($verse->text)."\n\n".$daily->reference.' ('.$this->scripture->translation()->code.')',
            'answer' => null,
            'puzzle_hash' => self::verseHash($daily),
            'bible_daily_verse_id' => $daily->id,
        ], 'Follow for a daily Bible verse!');
    }

    public static function verseHash(BibleDailyVerse $daily): string
    {
        return sha1('bible_verse|'.$daily->date->toDateString());
    }

    /**
     * The verse, its reference and the administrator's reflection when one has been written.
     *
     * @param  list<string>  $tags
     */
    public function verseDescription(BibleDailyVerse $daily, array $tags): string
    {
        $verse = $this->scripture->find($daily->reference);

        return implode("\n\n", array_filter([
            $verse ? "\"{$verse->text}\"\n{$daily->reference} ({$this->scripture->translation()->code})" : $daily->reference,
            trim((string) $daily->reflection),
            $this->hashtags($tags),
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(array $attributes, string $footer): Video
    {
        return Video::create($attributes + [
            'pattern' => 'bible',
            'style' => ['footer' => $footer] + $this->puzzles->makeStyle(),
            'render_status' => Video::RENDER_PENDING,
        ]);
    }

    private function wrap(string $text): string
    {
        return wordwrap($text, self::LINE_LENGTH, "\n", true);
    }

    /**
     * @param  list<string>  $defaults
     * @return list<string>
     */
    private function tags(array $defaults): array
    {
        return array_values(array_unique(array_merge($defaults, ShortsSettings::get('extra_tags', []) ?? [])));
    }

    /**
     * @param  list<string>  $tags
     */
    private function hashtags(array $tags): string
    {
        return collect($tags)->take(5)->map(fn (string $tag): string => '#'.str_replace(' ', '', $tag))->implode(' ');
    }
}
