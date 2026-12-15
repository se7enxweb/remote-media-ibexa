<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\Tests\Persistence\Legacy;

use Ibexa\Contracts\Core\Persistence\Content\FieldTypeConstraints;
use Ibexa\Contracts\Core\Persistence\Content\Type\FieldDefinition;
use Ibexa\Core\Persistence\Legacy\Content\StorageFieldDefinition;
use Netgen\RemoteMediaIbexa\Persistence\Legacy\FieldValueConverter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldValueConverter::class)]
final class FieldValueConverterTest extends TestCase
{
    #[DataProvider('uploadLimitProvider')]
    public function testToFieldDefinitionReadsTheUploadLimit(?string $dataText5, ?int $expected): void
    {
        $fieldDefinition = new FieldDefinition(['fieldTypeConstraints' => new FieldTypeConstraints()]);

        (new FieldValueConverter())->toFieldDefinition(new StorageFieldDefinition(['dataText5' => $dataText5]), $fieldDefinition);

        self::assertSame($expected, $fieldDefinition->fieldTypeConstraints->fieldSettings['uploadLimit']);
    }

    /**
     * @return iterable<string, array{string|null, int|null}>
     */
    public static function uploadLimitProvider(): iterable
    {
        yield 'no settings' => [null, 1];

        yield 'settings stored before 2.0' => ['{"allowedTypes": []}', 1];

        yield 'no limit' => ['{"uploadLimit": null}', null];

        yield 'limit' => ['{"uploadLimit": 5}', 5];
    }
}
