<?php

declare(strict_types=1);

namespace AlexandreBulete\DddDoctrineBridge\Tests\Integration\Fixture;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class Byline
{
    public function __construct(
        #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
        public ?string $author = null,
    ) {}
}
