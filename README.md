# Testtrack

Plays the APIs an application calls, in development and in tests, and remembers what it is sent: a contact created by
one call is found by the next. Design: `docs/design/testtrack.md` in the switchyard repository.

Status: spike. The server, the storage, OAuth2 tokens and the faults work. Snapshots, comparison, seeds, the screens and
the PHPUnit helper are not built yet.

A project names its simulated APIs in `testtrack.php`:

```php
return static function (Testtrack $testtrack): void {
    $testtrack->api('loopline', new LooplineApi());
};
```

`tests/Api/` has a complete definition, `LooplineApi` with its format.

```
vendor/bin/testtrack serve                                     # http://loopline.localhost:8100 or http://localhost:8100/loopline
vendor/bin/testtrack show loopline                             # the records
vendor/bin/testtrack calls loopline                            # the last calls, and how many records each changed
vendor/bin/testtrack fail loopline 503 --times=3
vendor/bin/testtrack fail loopline lost-answer --on="POST /contacts"
vendor/bin/testtrack reset loopline
```

A call the definition does not cover gets a 501 that says so.

## Developing

```
docker compose run --rm php composer install
docker compose run --rm php composer qa
```
