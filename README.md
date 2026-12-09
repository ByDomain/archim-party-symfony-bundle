# archim/party-symfony-bundle

The Party module of [ArchIM](https://github.com/ByDomain/ArchIM) (`archim/party`) in a Symfony kernel, alone or next
to other modules and the application's own code.

## What it provides

- Party's services, wired from its assembly (`ArchIM\Party\Infrastructure\PartyAssembly`).
- Party's ports with their defaults (no duplicate addresses; any capability and relationship), each replaceable by the
  application's own service.
- Its keys of personal data under its own service id (`party.personal_data_keys`), in its own table.
- Its channels, its history to re-publish to a consumer deployed later, and its Doctrine migrations.

The HTTP API follows (phase 11a of the roadmap).

## Configuration

```yaml
archim_party:
    ports:
        ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy: App\Party\OneAddressPerType
```

Requires `archim/runtime-symfony-bundle`, enabled before it. Its migrations run with
`doctrine/doctrine-migrations-bundle`.

## Documentation

- [Using a module][using-a-module]: installing a module's bundle, and what to run on every deployment.
- [Party][party]: the module's model.

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[party]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/party.md
