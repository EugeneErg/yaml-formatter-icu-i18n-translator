<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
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

    #[Test]
    public function aSymfonyFileIsRead(): void
    {
        $this->assertEquals(new FilePathContainer([
            'cart' => new FilePathContainer([
                'title' => "Don't forget",
                'items' => '{count, plural, one {# item} other {# items}}',
                'empty' => new FilePathContainer(),
            ]),
            'app.menu.open' => 'Open',
            'days' => new FilePathContainer(['Mon', 'Tue']),
            'multi' => "First line\nSecond line",
            'yes' => 'no',
        ], ), (new YamlFormatter())->parse(self::FILE));
    }

    #[Test]
    public function aFileIsWrittenBackAsItWas(): void
    {
        $formatter = new YamlFormatter();

        $this->assertSame(self::FILE, $formatter->format($formatter->parse(self::FILE)));
    }

    #[Test]
    public function translatedMessagesAreQuotedWhereYamlNeedsIt(): void
    {
        $written = (new YamlFormatter(indent: 2))->format(new FilePathContainer([
            'files' => (new Parser())->parse('{n, plural, one {# fichier} other {# fichiers}}'),
            'colon' => 'Note: text',
            'number' => '42',
            'group' => new FilePathContainer(['a' => '#1']),
        ]));

        $this->assertSame("files: '{n, plural, one {# fichier} other {# fichiers}}'\ncolon: 'Note: text'\nnumber: '42'\ngroup:\n  a: '#1'\n", $written);
        $this->assertSame(['files', 'colon', 'number', 'group'], array_keys((new YamlFormatter())->parse($written)->children));
    }

    #[Test]
    public function emptyFiles(): void
    {
        $this->assertSame("{}\n", (new YamlFormatter())->format(new FilePathContainer()));
        $this->assertEquals(new FilePathContainer(), (new YamlFormatter())->parse(''));
    }

    #[DataProvider('provideOtherYamlIsRefusedCases')]
    #[Test]
    public function otherYamlIsRefused(string $yaml, string $message): void
    {
        $this->expectException(YamlFormatException::class);
        $this->expectExceptionMessage($message);

        (new YamlFormatter())->parse($yaml);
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
    }
}
