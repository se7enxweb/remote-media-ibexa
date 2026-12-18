<?php

declare(strict_types=1);

namespace Netgen\Bundle\RemoteMediaIbexaBundle\Form\Field;

use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Ibexa\Contracts\ContentForms\FieldType\FieldValueFormMapperInterface;
use Ibexa\Contracts\Core\Repository\FieldTypeService;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Netgen\RemoteMedia\Form\Type\RemoteMediaType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

use function array_key_exists;
use function array_values;

class FieldValueFormMapper implements FieldValueFormMapperInterface
{
    public function __construct(
        private readonly FieldTypeService $fieldTypeService,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {}

    public function mapFieldValueForm(FormInterface $fieldForm, FieldData $data): void
    {
        $fieldDefinition = $data->fieldDefinition;
        $formConfig = $fieldForm->getConfig();
        $fieldSettings = $fieldDefinition->getFieldSettings();

        /** @var \Ibexa\Core\Repository\Values\Content\Content|null $content */
        $content = $fieldForm->getConfig()->getOption('content');
        $contentTypeIdentifier = $content?->getContentType()->identifier ?? 'default';

        $locationSource = $fieldSettings['locationSource'] ?? 'ibexa_content_' . $contentTypeIdentifier . '_' . $fieldDefinition->identifier;
        $disableUpload = !$this->authorizationChecker->isGranted(new Attribute('ngrm', 'upload')) || $fieldSettings['disableUpload'];

        $fieldForm->add(
            $formConfig->getFormFactory()->createBuilder()
                ->create(
                    'value',
                    RemoteMediaType::class,
                    [
                        'required' => $fieldDefinition->isRequired,
                        'label' => $fieldDefinition->getName(),
                        'variation_group' => $contentTypeIdentifier,
                        'location_source' => $locationSource,
                        'allowed_types' => array_values($fieldSettings['allowedTypes']),
                        'allowed_visibilities' => array_values($fieldSettings['allowedVisibilities']),
                        'allowed_variations' => array_values($fieldSettings['allowedVariations']),
                        'allowed_tags' => array_values($fieldSettings['allowedTags']),
                        'disable_upload' => $disableUpload,
                        'parent_folder' => $fieldSettings['parentFolder'],
                        'folder' => $fieldSettings['folder'],
                        // null is no limit, field definitions without the setting accept one resource
                        'upload_limit' => array_key_exists('uploadLimit', $fieldSettings) ? $fieldSettings['uploadLimit'] : 1,
                    ],
                )
                ->setAutoInitialize(false)
                ->addModelTransformer(
                    new FieldValueTransformer(
                        $this->fieldTypeService->getFieldType('ngremotemedia'),
                    ),
                )
                ->getForm(),
        );
    }
}
