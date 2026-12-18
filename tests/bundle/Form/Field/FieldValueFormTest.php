<?php

declare(strict_types=1);

namespace Netgen\Bundle\RemoteMediaIbexaBundle\Tests\Form\Field;

use Ibexa\Contracts\Core\Repository\FieldType;
use Netgen\Bundle\RemoteMediaIbexaBundle\Form\Field\FieldValueTransformer;
use Netgen\RemoteMedia\API\ProviderInterface;
use Netgen\RemoteMedia\API\Values\RemoteResource;
use Netgen\RemoteMedia\API\Values\RemoteResourceLocation;
use Netgen\RemoteMedia\Form\DataTransformer\RemoteMediaTransformer;
use Netgen\RemoteMedia\Form\Type\RemoteMediaType;
use Netgen\RemoteMedia\Service\RemoteResourceService;
use Netgen\RemoteMediaIbexa\FieldType\Value;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;

use function array_reverse;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;

/**
 * The field value form as FieldValueFormMapper builds it: RemoteMediaType with the field value as its model data.
 */
#[CoversClass(FieldValueTransformer::class)]
#[CoversClass(Value::class)]
final class FieldValueFormTest extends TestCase
{
    /**
     * @var array<int, RemoteResourceLocation>
     */
    private array $locations;

    protected function setUp(): void
    {
        $this->locations = [
            1 => new RemoteResourceLocation(self::createResource('first', 11), 'test', id: 1, position: 0),
            2 => new RemoteResourceLocation(self::createResource('second', 12), 'test', id: 2, position: 1),
        ];
    }

    public function testTheFormShowsTheLocationsOfTheValue(): void
    {
        $form = $this->createForm(new Value([$this->locations[1], $this->locations[2]]));

        self::assertSame([$this->locations[1], $this->locations[2]], $form->createView()->vars['remote_media_locations']);
    }

    public function testSubmittingTheReorderedPayloadKeepsTheStoredLocations(): void
    {
        $form = $this->createForm(new Value([$this->locations[1], $this->locations[2]]));
        $payload = json_decode($form->createView()->children['collectionPayload']->vars['value'], true, 512, JSON_THROW_ON_ERROR);

        $form->submit(['collectionPayload' => json_encode(array_reverse($payload), JSON_THROW_ON_ERROR)]);

        self::assertTrue($form->isSynchronized());

        $value = $form->getData();
        self::assertInstanceOf(Value::class, $value);
        self::assertSame([$this->locations[2], $this->locations[1]], $value->remoteResourceLocations);
        self::assertSame(0, $this->locations[2]->getPosition());
        self::assertSame(1, $this->locations[1]->getPosition());
    }

    public function testSubmittingWithoutPayloadKeepsTheValue(): void
    {
        $form = $this->createForm(new Value([$this->locations[1], $this->locations[2]]));

        $form->submit([]);

        $value = $form->getData();
        self::assertInstanceOf(Value::class, $value);
        self::assertSame([$this->locations[1], $this->locations[2]], $value->remoteResourceLocations);
    }

    private function createForm(Value $value): FormInterface
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getSupportedTypes')->willReturn([RemoteResource::TYPE_IMAGE]);
        $provider->method('getSupportedVisibilities')->willReturn([RemoteResource::VISIBILITY_PUBLIC]);
        $provider->method('listTags')->willReturn([]);
        $provider->method('loadLocation')->willReturnCallback(fn (int $id): RemoteResourceLocation => $this->locations[$id]);
        $provider->method('loadByRemoteId')->willReturnCallback(
            fn (string $remoteId): RemoteResource => $remoteId === 'first'
                ? $this->locations[1]->getRemoteResource()
                : $this->locations[2]->getRemoteResource(),
        );

        $service = new RemoteResourceService($provider);

        $fieldType = $this->createMock(FieldType::class);
        $fieldType->method('getEmptyValue')->willReturn(new Value());

        return Forms::createFormFactoryBuilder()
            ->addType(new RemoteMediaType(new RemoteMediaTransformer($provider, $service), $provider, $service))
            ->getFormFactory()
            ->createNamedBuilder('value', RemoteMediaType::class, null, ['upload_limit' => 3, 'location_source' => 'test'])
            ->addModelTransformer(new FieldValueTransformer($fieldType))
            ->getForm()
            ->setData($value);
    }

    private static function createResource(string $remoteId, int $id): RemoteResource
    {
        return new RemoteResource(
            remoteId: $remoteId,
            type: RemoteResource::TYPE_IMAGE,
            url: 'https://res.cloudinary.com/demo/image/upload/' . $remoteId,
            md5: '',
            id: $id,
        );
    }
}
