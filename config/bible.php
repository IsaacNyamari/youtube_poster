<?php

/*
| The Bible module. Everything is built from stored Scripture, curated records, the templates below and
| deterministic PHP. No AI or other external service is ever called.
*/

return [

    /*
    | The 66 books in canonical order: [name, testament, chapters]. A book's number is its position (1-66).
    */

    'books' => [
        ['Genesis', 'old', 50], ['Exodus', 'old', 40], ['Leviticus', 'old', 27], ['Numbers', 'old', 36],
        ['Deuteronomy', 'old', 34], ['Joshua', 'old', 24], ['Judges', 'old', 21], ['Ruth', 'old', 4],
        ['1 Samuel', 'old', 31], ['2 Samuel', 'old', 24], ['1 Kings', 'old', 22], ['2 Kings', 'old', 25],
        ['1 Chronicles', 'old', 29], ['2 Chronicles', 'old', 36], ['Ezra', 'old', 10], ['Nehemiah', 'old', 13],
        ['Esther', 'old', 10], ['Job', 'old', 42], ['Psalms', 'old', 150], ['Proverbs', 'old', 31],
        ['Ecclesiastes', 'old', 12], ['Song of Solomon', 'old', 8], ['Isaiah', 'old', 66], ['Jeremiah', 'old', 52],
        ['Lamentations', 'old', 5], ['Ezekiel', 'old', 48], ['Daniel', 'old', 12], ['Hosea', 'old', 14],
        ['Joel', 'old', 3], ['Amos', 'old', 9], ['Obadiah', 'old', 1], ['Jonah', 'old', 4], ['Micah', 'old', 7],
        ['Nahum', 'old', 3], ['Habakkuk', 'old', 3], ['Zephaniah', 'old', 3], ['Haggai', 'old', 2],
        ['Zechariah', 'old', 14], ['Malachi', 'old', 4],
        ['Matthew', 'new', 28], ['Mark', 'new', 16], ['Luke', 'new', 24], ['John', 'new', 21], ['Acts', 'new', 28],
        ['Romans', 'new', 16], ['1 Corinthians', 'new', 16], ['2 Corinthians', 'new', 13], ['Galatians', 'new', 6],
        ['Ephesians', 'new', 6], ['Philippians', 'new', 4], ['Colossians', 'new', 4], ['1 Thessalonians', 'new', 5],
        ['2 Thessalonians', 'new', 3], ['1 Timothy', 'new', 6], ['2 Timothy', 'new', 4], ['Titus', 'new', 3],
        ['Philemon', 'new', 1], ['Hebrews', 'new', 13], ['James', 'new', 5], ['1 Peter', 'new', 5],
        ['2 Peter', 'new', 3], ['1 John', 'new', 5], ['2 John', 'new', 1], ['3 John', 'new', 1], ['Jude', 'new', 1],
        ['Revelation', 'new', 22],
    ],

    'categories' => [
        'books' => 'Bible book knowledge',
        'numbers' => 'Chapters and verses',
        'identification' => 'Scripture identification',
        'completion' => 'Complete the verse',
        'characters' => 'Bible characters',
        'quotes' => 'Who said it?',
        'facts' => 'True or false',
    ],

    'difficulties' => ['easy', 'medium', 'hard'],

    /*
    | Question templates. Curated records (facts, characters, quotes) may set their own difficulty.
    */

    'templates' => [
        'book_after' => ['category' => 'books', 'difficulty' => 'easy', 'prompt' => 'Which book comes immediately after :book?'],
        'book_before' => ['category' => 'books', 'difficulty' => 'easy', 'prompt' => 'Which book comes immediately before :book?'],
        'book_total' => ['category' => 'books', 'difficulty' => 'easy', 'prompt' => 'How many books are in :section?'],
        'book_testament' => ['category' => 'books', 'difficulty' => 'easy', 'prompt' => 'True or false: :book is in the :testament Testament.'],
        'book_position' => ['category' => 'books', 'difficulty' => 'hard', 'prompt' => 'Which book is number :position in the Bible?'],
        'chapter_count' => ['category' => 'numbers', 'difficulty' => 'medium', 'prompt' => 'How many chapters are in :book?'],
        'verse_count' => ['category' => 'numbers', 'difficulty' => 'hard', 'prompt' => 'How many verses are in :book :chapter?'],
        'identify_book' => ['category' => 'identification', 'difficulty' => 'medium', 'prompt' => 'In which book is this verse found?'],
        'identify_chapter' => ['category' => 'identification', 'difficulty' => 'hard', 'prompt' => 'Which chapter of :book contains this verse?'],
        'identify_reference' => ['category' => 'identification', 'difficulty' => 'hard', 'prompt' => 'Which reference is this verse?'],
        'complete_verse' => ['category' => 'completion', 'difficulty' => 'medium', 'prompt' => 'Complete the verse (:reference).'],
        'character_event' => ['category' => 'characters', 'difficulty' => 'easy', 'prompt' => 'Who is associated with this event? :event'],
        'character_identity' => ['category' => 'characters', 'difficulty' => 'medium', 'prompt' => 'Which Bible person is this? :identity'],
        'who_said' => ['category' => 'quotes', 'difficulty' => 'medium', 'prompt' => 'Who said these words?'],
        'fact' => ['category' => 'facts', 'difficulty' => 'easy', 'prompt' => 'True or false: :statement'],
    ],

    /*
    | A verse is only used for a question when its length (in characters) is within these limits.
    */

    'quiz_verse_length' => ['min' => 50, 'max' => 220],

    'daily_verse_length' => ['min' => 30, 'max' => 300],

    /*
    | How many days of daily verses are chosen ahead, so administrators can write reflections in time.
    */

    'verses_ahead_days' => 7,

    /*
    | Words never removed from a verse in "complete the verse".
    */

    'stop_words' => [
        'that', 'this', 'with', 'from', 'they', 'them', 'their', 'thee', 'thou', 'thine', 'have', 'hath', 'shall',
        'will', 'unto', 'upon', 'which', 'what', 'when', 'then', 'than', 'were', 'your', 'into', 'there', 'these',
        'those', 'also', 'been', 'being', 'even', 'shalt', 'wilt', 'doth', 'dost', 'because', 'whom', 'whose',
        'would', 'should', 'could', 'some', 'such', 'very', 'yours', 'ours', 'himself', 'themselves', 'about',
    ],

];
