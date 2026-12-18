<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\FieldType;

use Ibexa\Contracts\Core\FieldType\Indexable;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\Type\FieldDefinition;
use Ibexa\Contracts\Core\Search;
use Ibexa\Contracts\Core\Search\FieldType;
use Ibexa\Contracts\Core\Search\FieldType\IntegerField;
use Ibexa\Contracts\Core\Search\FieldType\MultipleIntegerField;
use Ibexa\Contracts\Core\Search\FieldType\MultipleStringField;
use Netgen\RemoteMedia\API\ProviderInterface;
use Netgen\RemoteMedia\API\Values\Folder;
use Netgen\RemoteMedia\API\Values\RemoteResource;
use Netgen\RemoteMedia\Exception\RemoteResourceNotFoundException;

use function array_unique;
use function array_values;
use function count;
use function is_array;
use function is_string;
use function mb_substr;
use function mb_trim;

/**
 * Indexes all remote resources of the field. The fields are multi-valued, except `value`, the ID of the first
 * location, which is the default match and sort field, as search engines can't sort by a multi-valued field.
 */
final class SearchFields implements Indexable
{
    private const MULTIPLE_STRING_FIELDS = [
        'remoteid',
        'type',
        'watermarktext',
        'name',
        'folder',
        'originalfilename',
        'visibility',
        'alttext',
        'caption',
        'tags',
    ];

    public function __construct(
        private ProviderInterface $provider,
    ) {}

    /**
     * @return Search\Field[]
     */
    public function getIndexData(Field $field, FieldDefinition $fieldDefinition): array
    {
        $locationHashes = $field->value->externalData;

        if (!is_array($locationHashes) || count($locationHashes) === 0) {
            return [];
        }

        $remoteResourceIds = [];
        $stringValues = [];
        foreach (self::MULTIPLE_STRING_FIELDS as $name) {
            $stringValues[$name] = [];
        }

        foreach ($locationHashes as $locationHash) {
            $resource = $this->loadResource($locationHash['remote_id']);

            if ($resource instanceof RemoteResource && $resource->getId() !== null) {
                $remoteResourceIds[] = $resource->getId();
            }

            $folder = $resource?->getFolder();

            $locationValues = [
                'remoteid' => $locationHash['remote_id'],
                'type' => $resource?->getType(),
                'watermarktext' => $locationHash['watermark_text'] ?? null,
                'name' => $resource?->getName(),
                'folder' => $folder instanceof Folder ? (string) $folder : null,
                'originalfilename' => $resource?->getOriginalFilename(),
                'visibility' => $resource?->getVisibility(),
                'alttext' => $locationHash['alt_text_override'] ?? $resource?->getAltText(),
                'caption' => $locationHash['caption_override'] ?? $resource?->getCaption(),
            ];

            foreach ($locationValues as $name => $value) {
                $value = $this->prepareStringValue($value);

                if ($value !== null) {
                    $stringValues[$name][] = $value;
                }
            }

            foreach ($resource?->getTags() ?? [] as $tag) {
                $stringValues['tags'][] = (string) $this->prepareStringValue($tag);
            }
        }

        $searchFields = [
            new Search\Field(
                'value',
                $locationHashes[0]['remote_resource_location_id'] ?? null,
                new IntegerField(),
            ),
            new Search\Field(
                'remoteresourceid',
                array_values(array_unique($remoteResourceIds)),
                new MultipleIntegerField(),
            ),
        ];

        foreach ($stringValues as $name => $values) {
            $searchFields[] = new Search\Field(
                $name,
                $name === 'tags' ? array_values(array_unique($values)) : $values,
                new MultipleStringField(),
            );
        }

        return $searchFields;
    }

    /**
     * @return array<string, FieldType>
     */
    public function getIndexDefinition(): array
    {
        $definition = [
            'value' => new IntegerField(),
            'remoteresourceid' => new MultipleIntegerField(),
        ];

        foreach (self::MULTIPLE_STRING_FIELDS as $name) {
            $definition[$name] = new MultipleStringField();
        }

        return $definition;
    }

    public function getDefaultMatchField(): ?string
    {
        return 'value';
    }

    public function getDefaultSortField(): ?string
    {
        return $this->getDefaultMatchField();
    }

    private function loadResource(mixed $remoteId): ?RemoteResource
    {
        if (!is_string($remoteId)) {
            return null;
        }

        try {
            return $this->provider->loadByRemoteId($remoteId);
        } catch (RemoteResourceNotFoundException) {
            return null;
        }
    }

    private function prepareStringValue(?string $value): ?string
    {
        return $value !== null ? mb_trim(mb_substr($value, 0, 255)) : null;
    }
}
