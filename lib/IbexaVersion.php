<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa;

use Ibexa\Contracts\Core\Ibexa;

use function version_compare;

/**
 * Differences between the supported Ibexa DXP versions, 4.6 and 5.0.
 *
 * @internal
 */
final class IbexaVersion
{
    /**
     * Identifiers RichText fields are stored with. Ibexa 5 renamed "ezrichtext" to "ibexa_richtext", but its
     * database migration doesn't rename it in the stored data: fields of existing field definitions keep the
     * legacy identifier, field definitions created on Ibexa 5 get the new one.
     */
    public const RICHTEXT_FIELD_TYPES = ['ezrichtext', 'ibexa_richtext'];

    public static function isIbexa5(): bool
    {
        return version_compare(Ibexa::VERSION, '5.0', '>=');
    }

    /**
     * Identifier of the RichText field type in the semantic configuration ("system.<scope>.fieldtypes.<identifier>").
     */
    public static function getRichTextFieldTypeIdentifier(): string
    {
        return self::isIbexa5() ? 'ibexa_richtext' : 'ezrichtext';
    }
}
