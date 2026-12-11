<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\App;

use ArchIM\Messaging\MessageHeaders;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\SecuritySymfonyBundle\Ecotone\AccessEvents;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use ArchIM\SecuritySymfonyBundle\User\AccountIdentity;
use ArchIM\Testing\Token\TestIssuer;
use Ecotone\Messaging\Config\ConfiguredMessagingSystem;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\EventBus;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * What Access tells Party's kernel of the callers of its tests: Access's public events, published in the kernel and
 * projected by the security bundle's consumer, as they arrive from Access. Each fact gets a later version than the one
 * before, so that a later call changes what an earlier one set.
 */
final class AccessKnows
{
    /** A subject holding every permission of Party everywhere. */
    public const string ADMINISTRATOR = 'party-administrator';

    private static int $version = 0;

    /** The administrator, known and holding Party's permissions everywhere; the `Authorization` header of its requests. */
    public static function administrator(KernelInterface $kernel): string
    {
        self::role($kernel, 'party-administrator', [PartyPermissions::VIEW, PartyPermissions::REGISTER, PartyPermissions::CHANGE, PartyPermissions::PERSONAL_DATA]);
        self::account($kernel, self::ADMINISTRATOR);
        self::grant($kernel, self::ADMINISTRATOR, 'party-administrator');

        return self::bearer(self::ADMINISTRATOR);
    }

    /** An account registered with the status, at the test issuer. */
    public static function account(KernelInterface $kernel, string $subject, string $status = 'active'): void
    {
        self::publish($kernel, AccessEvents::ACCOUNT_REGISTERED, [
            'id' => self::accountId($subject),
            'kind' => 'person',
            'issuer' => TestIssuer::DEFAULT_ISSUER,
            'subject' => $subject,
            'status' => $status,
            'party' => null,
        ]);
    }

    public static function suspended(KernelInterface $kernel, string $subject): void
    {
        self::publish($kernel, AccessEvents::ACCOUNT_SUSPENDED, ['id' => self::accountId($subject)]);
    }

    /** @param list<string> $permissions */
    public static function role(KernelInterface $kernel, string $role, array $permissions): void
    {
        self::publish($kernel, AccessEvents::ROLE_DEFINED, ['id' => $role, 'permissions' => $permissions]);
    }

    /** A role granted everywhere, or on one party. */
    public static function grant(KernelInterface $kernel, string $subject, string $role, ?string $party = null): void
    {
        self::publish($kernel, AccessEvents::ROLE_GRANTED, [
            'id' => self::accountId($subject),
            'role' => $role,
            'resource' => $party === null ? null : ['kind' => PartyPermissions::RESOURCE_KIND, 'id' => $party],
        ]);
    }

    public static function bearer(string $subject): string
    {
        return 'Bearer ' . new TestIssuer(new NativeClock())->accessToken($subject, PartyKernel::AUDIENCE);
    }

    private static function accountId(string $subject): string
    {
        return AccountIdentity::of(TestIssuer::DEFAULT_ISSUER, $subject);
    }

    /** @param array<string, mixed> $payload */
    private static function publish(KernelInterface $kernel, string $name, array $payload): void
    {
        $container = $kernel->getContainer()->get('test.service_container');
        $eventBus = $container->get(EventBus::class);
        \assert($eventBus instanceof EventBus);
        $eventBus->publishWithRouting($name, ['version' => ++self::$version, ...$payload], MediaType::APPLICATION_X_PHP, [MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString()]);
        $messaging = $container->get(ConfiguredMessagingSystem::class);
        \assert($messaging instanceof ConfiguredMessagingSystem);
        $messaging->run(SecurityContext::ACCESS_EVENTS, ExecutionPollingMetadata::createWithTestingSetup(amountOfMessagesToHandle: 1, maxExecutionTimeInMilliseconds: 10000, failAtError: true));
    }
}
