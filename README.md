# archim/party-symfony-bundle

The Party module of [ArchIM](https://github.com/ByDomain/ArchIM) (`archim/party`) in a Symfony kernel, alone or next
to other modules and the application's own code.

## What it provides

- Party's services, wired from its assembly (`ArchIM\Party\Infrastructure\PartyAssembly`).
- Party's ports with their defaults (no duplicate addresses; any capability and relationship), each replaceable by the
  application's own service.
- Its keys of personal data under its own service id (`party.personal_data_keys`), in its own table.
- Its channels, its history to re-publish to a consumer deployed later, and its Doctrine migrations.
- Its HTTP API, `/party/v1`: registering people and organizations, reading and finding parties, their roles and
  registered identifiers. The definition is `api/openapi.yaml` in `archim/party-contract`.

## Configuration

```yaml
archim_party:
    ports:
        ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy: App\Party\OneAddressPerType
```

```yaml
# config/routes.yaml
archim_party:
    resource: '@ArchIMPartyBundle/config/routes.php'
```

Requires `archim/runtime-symfony-bundle`, enabled before it. Its migrations run with
`doctrine/doctrine-migrations-bundle`. Until the application puts a firewall over `/party/v1` (phase 11c of the
roadmap), the API runs only locally.

## Tests

The HTTP API's Behat scenarios (`features/`) run through a test kernel on a database of their own, emptied before every
scenario (`BEHAT_DATABASE_DSN`, by default `archim_behat` next to `DATABASE_DSN`):

```
bin/behat -c packages/party-symfony-bundle/behat.dist.php --strict
```

## Documentation

- [Using a module][using-a-module]: installing a module's bundle.
- [Deploying a module][deploying-a-module]: what to run on every deployment, and once when it joins a running system.
- [Party][party]: the module's model.
- [Changing the HTTP API][http-api-changes].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/using-a-module.md
[deploying-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/deploying-a-module.md
[party]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/party.md
[http-api-changes]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/http-api-changes.md
