<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Ecotone;

use ArchIM\Party\Infrastructure\PartyAssembly;
use Ecotone\Messaging\Attribute\ServiceContext;

/** Party's own channels in the kernel (`PartyAssembly::extensionObjects()`). */
final class PartyContext
{
    /** @return list<object> */
    #[ServiceContext]
    public function channels(): array
    {
        return new PartyAssembly()->extensionObjects();
    }
}
