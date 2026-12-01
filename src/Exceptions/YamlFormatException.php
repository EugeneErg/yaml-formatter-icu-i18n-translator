<?php

declare(strict_types=1);

namespace EugeneErg\YamlFormatterIcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use RuntimeException;

/**
 * Not a translation file: invalid YAML, or a value that is neither a message nor a group.
 */
final class YamlFormatException extends RuntimeException implements TranslatorExceptionInterface
{
}
