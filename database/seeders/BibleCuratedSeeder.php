<?php

namespace Database\Seeders;

use App\Models\BibleCharacter;
use App\Models\BibleCollection;
use App\Models\BibleFact;
use App\Models\BibleQuote;
use Illuminate\Database\Seeder;

/**
 * Starter records. Verse collections hold references only and are ready to use. Characters, quotations and
 * statements arrive as "pending" so that an administrator checks each one before it appears in a question.
 */
class BibleCuratedSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->collections() as [$name, $topic, $references]) {
            BibleCollection::query()->firstOrCreate(['name' => $name], ['topic' => $topic, 'references' => $references, 'status' => 'approved']);
        }

        foreach ($this->characters() as [$name, $identity, $event, $reference]) {
            BibleCharacter::query()->firstOrCreate(['name' => $name], [
                'identity' => $identity,
                'references' => [$reference],
                'facts' => [],
                'events' => [['description' => $event, 'reference' => $reference]],
            ]);
        }

        // Excerpts are worded as in the King James Version.
        foreach ($this->quotes() as [$speaker, $reference, $excerpt]) {
            BibleQuote::query()->firstOrCreate(['speaker' => $speaker, 'reference' => $reference], ['excerpt' => $excerpt]);
        }

        foreach ($this->facts() as [$statement, $isTrue, $reference]) {
            BibleFact::query()->firstOrCreate(['statement' => $statement], ['is_true' => $isTrue, 'reference' => $reference]);
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: list<string>}>
     */
    private function collections(): array
    {
        return [
            ['Faith and trust', 'faith', ['Proverbs 3:5', 'Hebrews 11:1', 'Romans 10:17', '2 Corinthians 5:7', 'Psalms 37:5', 'Isaiah 26:3', 'Mark 11:24', 'Hebrews 11:6', 'Romans 1:17', 'Psalms 56:3', 'Joshua 1:9', 'Matthew 17:20', 'Ephesians 2:8']],
            ['Hope and comfort', 'hope', ['Jeremiah 29:11', 'Isaiah 40:31', 'Psalms 23:1', 'Psalms 23:4', 'Matthew 11:28', 'Romans 8:28', 'Psalms 46:1', 'Isaiah 41:10', 'John 14:27', 'Psalms 34:18', 'Revelation 21:4', 'Romans 15:13', '1 Peter 5:7', 'Lamentations 3:23', 'Psalms 121:1', 'Nahum 1:7']],
            ['Love', 'love', ['John 3:16', '1 Corinthians 13:4', '1 Corinthians 13:13', 'Romans 5:8', '1 John 4:8', '1 John 4:19', 'John 15:13', 'John 13:34', 'Romans 8:38', 'Galatians 5:22', '1 Peter 4:8', 'Matthew 22:37']],
            ['Wisdom and living', 'wisdom', ['Psalms 119:105', 'Proverbs 1:7', 'Proverbs 15:1', 'Proverbs 16:3', 'Proverbs 18:10', 'Proverbs 22:6', 'James 1:5', 'Micah 6:8', 'Matthew 6:33', 'Matthew 5:16', 'Philippians 4:13', 'Philippians 4:6', 'Colossians 3:23', 'Romans 12:2', 'Genesis 1:1', 'Ecclesiastes 3:1']],
        ];
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private function characters(): array
    {
        return [
            ['Noah', 'The man who built an ark at God\'s command', 'Built an ark before the great flood', 'Genesis 6:14'],
            ['Abraham', 'The patriarch called to leave his country for a land God would show him', 'Was ready to offer his son Isaac on an altar', 'Genesis 22:9'],
            ['Joseph', 'The son of Jacob who became a ruler in Egypt', 'Was sold by his brothers and taken into Egypt', 'Genesis 37:28'],
            ['Moses', 'The man who led Israel out of Egypt', 'Stretched out his hand over the sea and the waters were divided', 'Exodus 14:21'],
            ['Joshua', 'The successor of Moses who led Israel into Canaan', 'Led Israel when the walls of Jericho fell', 'Joshua 6:20'],
            ['Ruth', 'The Moabite woman who stayed with Naomi', 'Gleaned in the fields of Boaz', 'Ruth 2:3'],
            ['Samuel', 'The prophet whom Hannah had asked the LORD for', 'Anointed David in Bethlehem', '1 Samuel 16:13'],
            ['David', 'The shepherd son of Jesse who became king of Israel', 'Struck down Goliath with a sling and a stone', '1 Samuel 17:50'],
            ['Solomon', 'The son of David renowned for wisdom', 'Built the house of the LORD in Jerusalem', '1 Kings 6:14'],
            ['Elijah', 'The prophet who was taken up by a whirlwind into heaven', 'Faced the prophets of Baal on Mount Carmel', '1 Kings 18:19'],
            ['Esther', 'The Jewish woman who became queen of Persia', 'Pleaded for her people before king Ahasuerus', 'Esther 7:3'],
            ['Daniel', 'The exile in Babylon who interpreted the king\'s dreams', 'Was cast into the den of lions', 'Daniel 6:16'],
            ['Jonah', 'The prophet sent to Nineveh', 'Was swallowed by a great fish', 'Jonah 1:17'],
            ['Mary', 'The mother of Jesus', 'Was told by the angel Gabriel that she would bear a son named Jesus', 'Luke 1:31'],
            ['John the Baptist', 'The son of Zacharias and Elisabeth', 'Baptized Jesus in the Jordan', 'Mark 1:9'],
            ['Peter', 'The fisherman also called Simon, one of the twelve', 'Walked on the water to go to Jesus', 'Matthew 14:29'],
            ['Paul', 'The persecutor of the church who became an apostle to the Gentiles', 'Saw a light from heaven on the way to Damascus', 'Acts 9:3'],
        ];
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function quotes(): array
    {
        return [
            ['Cain', 'Genesis 4:9', 'Am I my brother\'s keeper?'],
            ['Abraham', 'Genesis 22:8', 'My son, God will provide himself a lamb for a burnt offering'],
            ['Pharaoh', 'Exodus 5:2', 'Who is the LORD, that I should obey his voice to let Israel go?'],
            ['Joshua', 'Joshua 24:15', 'as for me and my house, we will serve the LORD'],
            ['Ruth', 'Ruth 1:16', 'thy people shall be my people, and thy God my God'],
            ['David', '1 Samuel 17:45', 'Thou comest to me with a sword, and with a spear, and with a shield'],
            ['Job', 'Job 1:21', 'the LORD gave, and the LORD hath taken away; blessed be the name of the LORD.'],
            ['Isaiah', 'Isaiah 6:8', 'Here am I; send me.'],
            ['Daniel', 'Daniel 6:22', 'My God hath sent his angel, and hath shut the lions\' mouths'],
            ['Mary', 'Luke 1:38', 'Behold the handmaid of the Lord; be it unto me according to thy word.'],
            ['John the Baptist', 'John 1:29', 'Behold the Lamb of God, which taketh away the sin of the world.'],
            ['Jesus', 'John 14:6', 'I am the way, the truth, and the life'],
            ['Pilate', 'John 18:38', 'What is truth?'],
            ['Thomas', 'John 20:28', 'My Lord and my God.'],
            ['Peter', 'Matthew 16:16', 'Thou art the Christ, the Son of the living God.'],
            ['Agrippa', 'Acts 26:28', 'Almost thou persuadest me to be a Christian.'],
        ];
    }

    /**
     * @return list<array{0: string, 1: bool, 2: string}>
     */
    private function facts(): array
    {
        return [
            ['Noah\'s ark came to rest upon the mountains of Ararat.', true, 'Genesis 8:4'],
            ['Pharaoh\'s daughter found the baby Moses among the flags.', true, 'Exodus 2:5'],
            ['David was the youngest of Jesse\'s sons.', true, '1 Samuel 16:11'],
            ['Jonah went to Nineveh the first time God told him to.', false, 'Jonah 1:3'],
            ['Jesus was born in Nazareth.', false, 'Matthew 2:1'],
            ['About five thousand men ate from five loaves and two fishes.', true, 'Matthew 14:21'],
            ['Lazarus had lain in the grave four days when Jesus came.', true, 'John 11:17'],
            ['Peter denied Jesus only twice.', false, 'Matthew 26:75'],
            ['The wall of Jericho fell down flat when the people shouted.', true, 'Joshua 6:20'],
            ['Solomon asked God for riches instead of an understanding heart.', false, '1 Kings 3:9'],
            ['Saul of Tarsus saw a light from heaven as he came near Damascus.', true, 'Acts 9:3'],
            ['Saul was made king at Gilgal before David reigned.', true, '1 Samuel 11:15'],
        ];
    }
}
