<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodRector;
use Rector\Doctrine\Set\DoctrineSetList;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Symfony\Set\SymfonySetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
    ])
    ->withSets([
        LevelSetList::UP_TO_PHP_85,
        // COMPOSER_BASED applique les sets de montée de version correspondant à
        // la version de symfony/* installée (ici 7.4) : c'est ce qui traite les
        // dépréciations introduites entre 7.3 et 7.4.
        SymfonySetList::COMPOSER_BASED,
        SymfonySetList::SYMFONY_CODE_QUALITY,
        SymfonySetList::SYMFONY_CONSTRUCTOR_INJECTION,
        SymfonySetList::CONFIGS,
        DoctrineSetList::DOCTRINE_CODE_QUALITY,
    ])
    ->withRules([
        RemoveUnusedPrivateMethodRector::class,
        RemoveEmptyClassMethodRector::class,
    ]);
