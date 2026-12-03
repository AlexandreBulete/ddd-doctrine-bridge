<?php

declare(strict_types=1);

namespace AlexandreBulete\DddDoctrineBridge\Tests\Locale;

use AlexandreBulete\DddDoctrineBridge\Locale\LocaleColumnDefault;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LocaleColumnDefaultTest extends TestCase
{
    #[Test]
    public function theLocaleOfAListedClassDefaultsToTheSiteLanguage(): void
    {
        $metadata = self::metadata(LocalizedRecord::class);

        new LocaleColumnDefault('fr', [LocalizedRecord::class])->loadClassMetadata(self::event($metadata));

        self::assertSame(['default' => 'fr'], $metadata->fieldMappings['locale']->options);
    }

    #[Test]
    public function anotherClassIsLeftAlone(): void
    {
        $metadata = self::metadata(\stdClass::class);

        new LocaleColumnDefault('fr', [LocalizedRecord::class])->loadClassMetadata(self::event($metadata));

        self::assertNull($metadata->fieldMappings['locale']->options);
    }

    /**
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private static function metadata(string $class): ClassMetadata
    {
        $metadata = new ClassMetadata($class);
        $metadata->mapField(['fieldName' => 'locale', 'type' => 'string', 'length' => 12]);

        return $metadata;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private static function event(ClassMetadata $metadata): LoadClassMetadataEventArgs
    {
        return new LoadClassMetadataEventArgs($metadata, self::createStub(EntityManagerInterface::class));
    }
}

/**
 * @internal
 */
final class LocalizedRecord
{
}
