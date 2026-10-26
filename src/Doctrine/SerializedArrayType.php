<?php

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Remplacement du type "array" de DBAL 3, supprimé en DBAL 4.
 *
 * DBAL 3 stockait ces colonnes avec serialize() PHP (format vérifié en base :
 * « a:1:{s:7:"created";b:1;} »). Réutiliser le type "json" casserait les
 * données existantes, d'où ce type dédié qui conserve exactement le même
 * encodage.
 */
class SerializedArrayType extends Type
{
    public const NAME = 'serialized_array';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getClobTypeDeclarationSQL($column);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?array
    {
        if (null === $value || '' === $value) {
            return null;
        }

        $decoded = @unserialize($value, ['allowed_classes' => false]);

        return \is_array($decoded) ? $decoded : null;
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        return serialize($value);
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function requiresSQLCommentHint(AbstractPlatform $platform): bool
    {
        return true;
    }
}
