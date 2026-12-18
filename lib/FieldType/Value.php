<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\FieldType;

use ArrayIterator;
use Countable;
use Ibexa\Core\FieldType\Value as BaseValue;
use IteratorAggregate;
use Netgen\RemoteMedia\API\Values\RemoteResourceLocation;
use Traversable;

use function array_map;
use function count;
use function implode;

/**
 * Iterating the value gives its locations, so it is taken for the collection of locations which is the data of
 * the Netgen Remote Media form type (RemoteMediaType reads its current locations from its model data).
 *
 * @implements IteratorAggregate<int, RemoteResourceLocation>
 */
final class Value extends BaseValue implements IteratorAggregate, Countable
{
    /**
     * @var list<RemoteResourceLocation>
     */
    public array $remoteResourceLocations;

    /**
     * @param iterable<RemoteResourceLocation> $remoteResourceLocations the locations in the order of the field
     * @param array<string, mixed> $properties
     */
    public function __construct(
        iterable $remoteResourceLocations = [],
        array $properties = [],
    ) {
        $this->remoteResourceLocations = [];
        foreach ($remoteResourceLocations as $remoteResourceLocation) {
            $this->remoteResourceLocations[] = $remoteResourceLocation;
        }

        parent::__construct($properties);
    }

    public function __toString(): string
    {
        return implode(
            ', ',
            array_map(
                static fn (RemoteResourceLocation $location): string => $location->getRemoteResource()->getRemoteId(),
                $this->remoteResourceLocations,
            ),
        );
    }

    /**
     * @return Traversable<int, RemoteResourceLocation>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->remoteResourceLocations);
    }

    public function count(): int
    {
        return count($this->remoteResourceLocations);
    }

    public function getName(): string
    {
        return implode(
            ', ',
            array_map(
                static fn (RemoteResourceLocation $location): string => $location->getRemoteResource()->getName()
                    ?? $location->getRemoteResource()->getRemoteId(),
                $this->remoteResourceLocations,
            ),
        );
    }
}
