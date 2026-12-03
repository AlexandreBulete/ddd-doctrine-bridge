<?php

declare(strict_types=1);

namespace AlexandreBulete\DddDoctrineBridge\Locale;

use Doctrine\ORM\Event\LoadClassMetadataEventArgs;

/**
 * Gives the `locale` column of records written one per language the site's
 * language as its default, as the migration that adds it does: a row written
 * before (or by code that does not know languages yet) is in that language.
 * The mapping cannot say it, the language belongs to the application.
 *
 * A `loadClassMetadata` listener, registered by each bundle for its classes:
 *
 *     $services->set('app.locale_column_default', LocaleColumnDefault::class)
 *         ->args(['%kernel.default_locale%', [Page::class]])
 *         ->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
 */
final readonly class LocaleColumnDefault
{
    /**
     * @param list<class-string> $classes
     */
    public function __construct(
        private string $defaultLocale,
        private array $classes,
        private string $field = 'locale',
    ) {}

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        if (!in_array($metadata->getName(), $this->classes, true) || !isset($metadata->fieldMappings[$this->field])) {
            return;
        }

        $mapping = $metadata->fieldMappings[$this->field];
        $mapping->options = ['default' => $this->defaultLocale] + ($mapping->options ?? []);
    }
}
