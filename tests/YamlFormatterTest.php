<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\YamlFormatterIcuI18nTranslator\Exceptions\YamlFormatException;
use EugeneErg\YamlFormatterIcuI18nTranslator\YamlFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class YamlFormatterTest extends TestCase
{
    private const FILE = <<<'YAML'
        cart:
            title: "Don't forget"
            items: '{count, plural, one {# item} other {# items}}'
            empty: {  }
        app.menu.open: Open
        days:
            - Mon
            - Tue
        multi: |-
            First line
            Second line
        'yes': 'no'

        YAML;

    /**
     * @return array<array-key, mixed>
     */
    private static function strings(FilePathContainer $tree): array
    {
        return array_map(
            static fn (FilePathContainer|Message $child): array|string => $child instanceof FilePathContainer ? self::strings($child) : (string) $child->types,
            $tree->children,
        );
    }

    #[Test]
    public function aSymfonyFileIsRead(): void
    {
        $this->assertSame([
            'cart' => [
                'title' => "Don't forget",
                'items' => '{count, plural, one {# item} other {# items}}',
                'empty' => [],
            ],
            'app.menu.open' => 'Open',
            'days' => ['Mon', 'Tue'],
            'multi' => "First line\nSecond line",
            'yes' => 'no',
        ], self::strings((new YamlFormatter())->parse(self::FILE, 'en')->first()));
    }

    #[Test]
    public function aFileIsWrittenBackAsItWas(): void
    {
        $formatter = new YamlFormatter();

        $this->assertSame(self::FILE, $formatter->format($formatter->parse(self::FILE, 'en')));
    }

    #[Test]
    public function translatedMessagesAreQuotedWhereYamlNeedsIt(): void
    {
        $parser = new Parser();
        $written = (new YamlFormatter(indent: 2))->format(TranslationFile::single('fr', new FilePathContainer([
            'files' => new Message($parser->parse('{n, plural, one {# fichier} other {# fichiers}}')),
            'colon' => new Message($parser->parse('Note: text')),
            'number' => new Message($parser->parse('42')),
            'group' => new FilePathContainer(['a' => new Message($parser->parse('#1'))]),
        ])));

        $this->assertSame("files: '{n, plural, one {# fichier} other {# fichiers}}'\ncolon: 'Note: text'\nnumber: '42'\ngroup:\n  a: '#1'\n", $written);
        $this->assertSame(['files', 'colon', 'number', 'group'], array_keys((new YamlFormatter())->parse($written, 'fr')->first()->children));
    }

    #[Test]
    public function emptyFiles(): void
    {
        $this->assertSame("{}\n", (new YamlFormatter())->format(TranslationFile::single('en', new FilePathContainer())));
        $this->assertEquals(new FilePathContainer(), (new YamlFormatter())->parse('', 'en')->first());
    }

    #[DataProvider('provideOtherYamlIsRefusedCases')]
    #[Test]
    public function otherYamlIsRefused(string $yaml, string $message): void
    {
        $this->expectException(YamlFormatException::class);
        $this->expectExceptionMessage($message);

        (new YamlFormatter())->parse($yaml, 'en');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideOtherYamlIsRefusedCases(): iterable
    {
        yield 'invalid' => ["a: [\n", 'Invalid YAML'];

        yield 'scalar' => ['just text', 'a YAML mapping'];

        yield 'number' => ["a:\n    b: 1.5", '"a.b": a value is a message (quote it if it looks like a number) or a group, not float.'];

        yield 'empty value' => ['a:', 'not null'];

        yield 'boolean' => ['a: true', 'not bool'];

        yield 'object tag' => ['a: !php/object O:8:"stdClass":0:{}', 'Invalid YAML'];

        yield 'custom tag' => ['a: !custom x', 'Invalid YAML'];

        yield 'invalid ICU' => ["a:\n    b: '{n, plural'", '"a.b": '];
    }

    #[Test]
    public function theWholePathKeepsPlaceholders(): void
    {
        $memory = new InMemoryTranslator(['yaml' => new YamlFormatter()], ['Hello, ' => 'Привет, ']);
        $memory->translator->addFile('yaml', 'm', "hi: 'Hello, {name}'", 'en');

        $this->assertSame("hi: 'Привет, {name}'\n", $memory->translator->getFile('yaml', 'm', 'ru'));
        $this->assertSame(FileLanguages::One, (new YamlFormatter())->languages());
    }
}
