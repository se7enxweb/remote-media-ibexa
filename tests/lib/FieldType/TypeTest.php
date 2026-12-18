<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\Tests\FieldType;

use Ibexa\Core\FieldType\ValidationError;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Netgen\RemoteMedia\API\ProviderInterface;
use Netgen\RemoteMedia\API\Values\RemoteResource;
use Netgen\RemoteMedia\API\Values\RemoteResourceLocation;
use Netgen\RemoteMediaIbexa\Converter\Hash;
use Netgen\RemoteMediaIbexa\FieldType\Type;
use Netgen\RemoteMediaIbexa\FieldType\Value;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_map;

#[CoversClass(Type::class)]
#[CoversClass(Value::class)]
final class TypeTest extends TestCase
{
    private Type $type;

    protected function setUp(): void
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider
            ->method('loadByRemoteId')
            ->willReturnCallback(static fn (string $remoteId): RemoteResource => self::createResource($remoteId));

        $this->type = new Type(new Hash($provider), $provider, 'ngremotemedia');
    }

    public function testFromHashWithAList(): void
    {
        $value = $this->type->fromHash([['remote_id' => 'first'], ['remote_id' => 'second']]);

        self::assertSame(['first', 'second'], self::remoteIds($value));
    }

    public function testFromHashWithASingleLocationHash(): void
    {
        $value = $this->type->fromHash(['remote_id' => 'first', 'source' => 'test']);

        self::assertSame(['first'], self::remoteIds($value));
        self::assertSame('test', $value->remoteResourceLocations[0]->getSource());
    }

    public function testToHashReturnsAListWhichFromHashTakes(): void
    {
        $value = new Value([new RemoteResourceLocation(self::createResource('first')), new RemoteResourceLocation(self::createResource('second'))]);

        $hash = $this->type->toHash($value);

        self::assertCount(2, $hash);
        self::assertSame(['first', 'second'], self::remoteIds($this->type->fromHash($hash)));
        self::assertSame([], $this->type->toHash(new Value()));
    }

    /**
     * @param array<string, mixed> $fieldSettings
     */
    #[DataProvider('uploadLimitProvider')]
    public function testValidateChecksTheUploadLimit(array $fieldSettings, int $count, bool $valid): void
    {
        $locations = [];
        for ($i = 0; $i < $count; ++$i) {
            $locations[] = new RemoteResourceLocation(self::createResource('resource_' . $i));
        }

        $errors = $this->type->validate(new FieldDefinition(['fieldSettings' => $fieldSettings]), new Value($locations));

        self::assertCount($valid ? 0 : 1, $errors);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, bool}>
     */
    public static function uploadLimitProvider(): iterable
    {
        yield 'within the limit' => [['uploadLimit' => 2], 2, true];

        yield 'over the limit' => [['uploadLimit' => 2], 3, false];

        yield 'no limit' => [['uploadLimit' => null], 30, true];
    }

    public function testValidateChecksEveryResource(): void
    {
        $value = new Value(
            [
                new RemoteResourceLocation(self::createResource('image')),
                new RemoteResourceLocation(self::createResource('video', RemoteResource::TYPE_VIDEO)),
            ],
        );

        $errors = $this->type->validate(new FieldDefinition(['fieldSettings' => ['allowedTypes' => [RemoteResource::TYPE_IMAGE]]]), $value);

        self::assertCount(1, $errors);
        self::assertInstanceOf(ValidationError::class, $errors[0]);
        self::assertSame('allowedTypes', $errors[0]->getTarget());
    }

    #[DataProvider('uploadLimitSettingProvider')]
    public function testValidateFieldSettingsChecksTheUploadLimit(mixed $uploadLimit, bool $valid): void
    {
        self::assertCount($valid ? 0 : 1, $this->type->validateFieldSettings(['uploadLimit' => $uploadLimit]));
    }

    /**
     * @return iterable<array{mixed, bool}>
     */
    public static function uploadLimitSettingProvider(): iterable
    {
        yield [null, true];

        yield [1, true];

        yield [5, true];

        yield [0, false];

        yield ['3', false];
    }

    /**
     * @return string[]
     */
    private static function remoteIds(Value $value): array
    {
        return array_map(
            static fn (RemoteResourceLocation $location): string => $location->getRemoteResource()->getRemoteId(),
            $value->remoteResourceLocations,
        );
    }

    private static function createResource(string $remoteId, string $type = RemoteResource::TYPE_IMAGE): RemoteResource
    {
        return new RemoteResource(
            remoteId: $remoteId,
            type: $type,
            url: 'https://res.cloudinary.com/demo/image/upload/' . $remoteId,
            md5: '',
        );
    }
}
