<?php

declare(strict_types=1);

namespace Netgen\Bundle\RemoteMediaIbexaBundle\Form\Field;

use Doctrine\Common\Collections\ArrayCollection;
use Ibexa\Contracts\Core\Repository\FieldType;
use Netgen\RemoteMedia\API\Values\RemoteResourceLocation;
use Netgen\RemoteMediaIbexa\FieldType\Value;
use Symfony\Component\Form\DataTransformerInterface;

use function is_iterable;

/**
 * Transforms the field value to the collection of locations RemoteMediaType works with, and back.
 */
class FieldValueTransformer implements DataTransformerInterface
{
    public function __construct(
        private readonly FieldType $fieldType,
    ) {}

    public function transform(mixed $value): ArrayCollection
    {
        if (!$value instanceof Value) {
            return new ArrayCollection();
        }

        return new ArrayCollection($value->remoteResourceLocations);
    }

    public function reverseTransform(mixed $value): Value
    {
        if (!is_iterable($value)) {
            return $this->fieldType->getEmptyValue();
        }

        $remoteResourceLocations = [];
        foreach ($value as $remoteResourceLocation) {
            if ($remoteResourceLocation instanceof RemoteResourceLocation) {
                $remoteResourceLocations[] = $remoteResourceLocation;
            }
        }

        return new Value($remoteResourceLocations);
    }
}
