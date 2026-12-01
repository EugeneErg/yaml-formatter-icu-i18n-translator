<?php

declare(strict_types=1);

namespace EugeneErg\YamlFormatterIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\YamlFormatterIcuI18nTranslator\Exceptions\YamlFormatException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function is_array;
use function is_string;

use const PHP_INT_MAX;

/**
 * YAML translation files with ICU messages, as Symfony keeps them in
 * translations/messages+intl-icu.en.yaml:
 *
 *     cart:
 *         title: Cart
 *         items: '{count, plural, one {# item} other {# items}}'
 *     app.menu.open: Open
 *
 * Only plain data is read: objects and custom tags are refused, not built.
 * Keys keep their order and are not split at dots.
 */
final readonly class YamlFormatter implements FormatterInterface
{
    /**
     * @param int<1, max> $indent spaces per level
     */
    public function __construct(private int $indent = 4)
    {
    }

    /**
     * @param array<mixed> $data
     */
    private static function container(array $data, string $path): FilePathContainer
    {
        $children = [];

        foreach ($data as $key => $value) {
            $key = (string) $key;
            $children[$key] = match (true) {
                is_string($value) => $value,
                is_array($value) => self::container($value, $path . $key . '.'),
                default => throw new YamlFormatException(
                    "\"{$path}{$key}\": a value is a message (quote it if it looks like a number) or a group, not " . get_debug_type($value) . '.',
                ),
            };
        }

        return new FilePathContainer($children);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function data(FilePathContainer $container): array
    {
        return array_map(
            static fn (FilePathContainer|string|Types $child): array|string => $child instanceof FilePathContainer ? self::data($child) : (string) $child,
            $container->children,
        );
    }

    public function parse(string $content): FilePathContainer
    {
        try {
            $data = Yaml::parse($content, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $exception) {
            throw new YamlFormatException('Invalid YAML: ' . $exception->getMessage(), previous: $exception);
        }

        if ($data === null) {
            return new FilePathContainer(); // an empty file
        }

        if (!is_array($data)) {
            throw new YamlFormatException('A translation file is a YAML mapping.');
        }

        return self::container($data, '');
    }

    public function format(FilePathContainer $file): string
    {
        if ($file->children === []) {
            return "{}\n";
        }

        return Yaml::dump(self::data($file), PHP_INT_MAX, $this->indent, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
    }
}
