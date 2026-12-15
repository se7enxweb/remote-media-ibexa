<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\FieldType;

use Ibexa\Contracts\Core\FieldType\Value as SPIValue;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\FieldType\FieldType;
use Ibexa\Core\FieldType\ValidationError;
use Netgen\RemoteMedia\API\ProviderInterface;
use Netgen\RemoteMedia\API\Values\RemoteResourceLocation;
use Netgen\RemoteMediaIbexa\Converter\Hash as HashConverter;

use function array_diff;
use function array_intersect;
use function array_is_list;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_int;
use function is_iterable;

final class Type extends FieldType
{
    protected $settingsSchema = [
        'allowedTypes' => [
            'type' => 'choice',
            'default' => [],
        ],
        'allowedVisibilities' => [
            'type' => 'choice',
            'default' => [],
        ],
        'allowedTags' => [
            'type' => 'choice',
            'default' => [],
        ],
        'allowedVariations' => [
            'type' => 'choice',
            'default' => [],
        ],
        'locationSource' => [
            'type' => 'string',
            'default' => null,
        ],
        'disableUpload' => [
            'type' => 'bool',
            'default' => false,
        ],
        'parentFolder' => [
            'type' => 'string',
            'default' => null,
        ],
        'folder' => [
            'type' => 'string',
            'default' => null,
        ],
        // Highest number of remote resources in the field, null for no limit
        'uploadLimit' => [
            'type' => 'int',
            'default' => 1,
        ],
    ];

    public function __construct(
        private readonly HashConverter $hashConverter,
        private readonly ProviderInterface $remoteMediaProvider,
        private readonly string $fieldTypeIdentifier,
    ) {}

    public function getFieldTypeIdentifier(): string
    {
        return $this->fieldTypeIdentifier;
    }

    public function getName(SPIValue $value, FieldDefinition $fieldDefinition, string $languageCode): string
    {
        return $value instanceof Value ? $value->getName() : '';
    }

    public function isEmptyValue(SPIValue $value): bool
    {
        if (!$value instanceof Value) {
            return true;
        }

        return count($value->remoteResourceLocations) === 0;
    }

    public function getEmptyValue(): Value
    {
        return new Value();
    }

    /**
     * The hash is a list of location hashes. A single location hash, the format of 1.x,
     * is accepted as a list with one item.
     */
    public function fromHash(mixed $hash): Value
    {
        if (!is_array($hash) || count($hash) === 0) {
            return $this->getEmptyValue();
        }

        $locationHashes = array_is_list($hash) ? $hash : [$hash];

        $remoteResourceLocations = [];
        foreach ($locationHashes as $locationHash) {
            if (!is_array($locationHash)) {
                continue;
            }

            $remoteResourceLocation = $this->hashConverter->remoteResourceLocationFromHash($locationHash);

            if ($remoteResourceLocation instanceof RemoteResourceLocation) {
                $remoteResourceLocations[] = $remoteResourceLocation;
            }
        }

        return new Value($remoteResourceLocations);
    }

    /**
     * @return list<array<string, string|null>>
     */
    public function toHash(SPIValue $value): array
    {
        /** @var \Netgen\RemoteMediaIbexa\FieldType\Value $value */
        $hash = [];
        foreach ($value->remoteResourceLocations as $remoteResourceLocation) {
            $hash[] = $this->hashConverter->remoteResourceLocationToHash($remoteResourceLocation);
        }

        return $hash;
    }

    public function toPersistenceValue(SPIValue $value): FieldValue
    {
        return new FieldValue(
            [
                'data' => null,
                'externalData' => $this->toHash($value),
                'sortKey' => $this->getSortInfo($value),
            ],
        );
    }

    public function fromPersistenceValue(FieldValue $fieldValue): Value
    {
        if ($fieldValue->externalData === null) {
            return $this->getEmptyValue();
        }

        return $this->fromHash($fieldValue->externalData);
    }

    public function validateFieldSettings($fieldSettings): array
    {
        $validationErrors = [];

        foreach ($fieldSettings as $name => $value) {
            if (!isset($this->settingsSchema[$name])) {
                $validationErrors[] = new ValidationError(
                    "Setting '%setting%' is unknown",
                    null,
                    [
                        '%setting%' => $name,
                    ],
                    "[{$name}]",
                );

                continue;
            }

            switch ($name) {
                case 'allowedTypes':
                    $supportedTypes = $this->remoteMediaProvider->getSupportedTypes();

                    if (!is_array($value) || count(array_diff($value, $supportedTypes)) > 0) {
                        $validationErrors[] = new ValidationError(
                            "Setting '%setting%' must be an array and contain valid supported Remote Media types.",
                            null,
                            [
                                '%setting%' => $name,
                            ],
                            "[{$name}]",
                        );
                    }

                    break;

                case 'allowedVisibilities':
                    $supportedVisibilities = $this->remoteMediaProvider->getSupportedVisibilities();

                    if (!is_array($value) || count(array_diff($value, $supportedVisibilities)) > 0) {
                        $validationErrors[] = new ValidationError(
                            "Setting '%setting%' must be an array and contain valid supported Remote Media visibilities.",
                            null,
                            [
                                '%setting%' => $name,
                            ],
                            "[{$name}]",
                        );
                    }

                    break;

                case 'allowedTags':
                    $tags = $this->remoteMediaProvider->listTags();

                    if (!is_array($value) || count(array_diff($value, $tags)) > 0) {
                        $validationErrors[] = new ValidationError(
                            "Setting '%setting%' must be an array and contain valid tags that are available.",
                            null,
                            [
                                '%setting%' => $name,
                            ],
                            "[{$name}]",
                        );
                    }

                    break;

                case 'allowedVariations':
                    if (!is_array($value)) {
                        $validationErrors[] = new ValidationError(
                            "Setting '%setting%' must be an array and contain valid variations.",
                            null,
                            [
                                '%setting%' => $name,
                            ],
                            "[{$name}]",
                        );
                    }

                    break;

                case 'uploadLimit':
                    if ($value !== null && (!is_int($value) || $value < 1)) {
                        $validationErrors[] = new ValidationError(
                            "Setting '%setting%' must be a positive integer or null for no limit.",
                            null,
                            [
                                '%setting%' => $name,
                            ],
                            "[{$name}]",
                        );
                    }

                    break;
            }
        }

        return $validationErrors;
    }

    public function validate(FieldDefinition $fieldDefinition, SPIValue $value)
    {
        /** @var Value $value */
        $validationErrors = [];

        if ($this->isEmptyValue($value)) {
            return $validationErrors;
        }

        $fieldSettings = $fieldDefinition->getFieldSettings();
        $uploadLimit = $fieldSettings['uploadLimit'] ?? null;

        if (is_int($uploadLimit) && count($value->remoteResourceLocations) > $uploadLimit) {
            $validationErrors[] = new ValidationError(
                'The field can contain at most %limit% remote resources.',
                null,
                [
                    '%limit%' => $uploadLimit,
                ],
                'uploadLimit',
            );
        }

        $allowedTypes = $fieldSettings['allowedTypes'] ?? [];
        $allowedVisibilities = $fieldSettings['allowedVisibilities'] ?? [];
        $allowedTags = $fieldSettings['allowedTags'] ?? [];

        foreach ($value->remoteResourceLocations as $remoteResourceLocation) {
            $remoteResource = $remoteResourceLocation->getRemoteResource();

            if (count($allowedTypes) > 0 && !in_array($remoteResource->getType(), $allowedTypes, true)) {
                $validationErrors[] = new ValidationError(
                    'Remote resource type "%type%" is not allowed. Must be one of the allowed types: "%types%"',
                    null,
                    [
                        '%type%' => $remoteResource->getType(),
                        '%types%' => implode('", "', $allowedTypes),
                    ],
                    'allowedTypes',
                );
            }

            if (count($allowedVisibilities) > 0 && !in_array($remoteResource->getVisibility(), $allowedVisibilities, true)) {
                $validationErrors[] = new ValidationError(
                    'Remote resource visibility "%visibility%" is not allowed. Must be one of the allowed visibilities: "%visibilities%"',
                    null,
                    [
                        '%visibility%' => $remoteResource->getVisibility(),
                        '%visibilities%' => implode('", "', $allowedVisibilities),
                    ],
                    'allowedVisibilities',
                );
            }

            if (count($allowedTags) > 0 && count(array_intersect($remoteResource->getTags(), $allowedTags)) === 0) {
                $validationErrors[] = new ValidationError(
                    'Remote resource "%remoteId%" is not allowed because it doesn\'t contain any of the allowed tags: "%tags%"',
                    null,
                    [
                        '%remoteId%' => $remoteResource->getRemoteId(),
                        '%tags%' => implode('", "', $allowedTags),
                    ],
                    'allowedTags',
                );
            }
        }

        return $validationErrors;
    }

    public function isSearchable(): bool
    {
        return true;
    }

    protected function createValueFromInput(mixed $inputValue): Value
    {
        return match (true) {
            $inputValue instanceof Value => $inputValue,
            $inputValue instanceof RemoteResourceLocation => new Value([$inputValue]),
            is_iterable($inputValue) => new Value($this->filterLocations($inputValue)),
            default => $this->getEmptyValue(),
        };
    }

    protected function checkValueStructure(SPIValue $value): void {}

    /**
     * @param iterable<mixed> $inputValue
     *
     * @return list<RemoteResourceLocation>
     */
    private function filterLocations(iterable $inputValue): array
    {
        $remoteResourceLocations = [];
        foreach ($inputValue as $item) {
            if ($item instanceof RemoteResourceLocation) {
                $remoteResourceLocations[] = $item;
            }
        }

        return $remoteResourceLocations;
    }
}
