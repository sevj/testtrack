# Testtrack

Plays the APIs an application calls, in development and in tests, and remembers what it is sent: a contact created by
one call is found by the next. Design: `docs/design/testtrack.md` in the switchyard repository.

Status: not released yet. It is a development tool: install it with `require-dev`, never expose it. The screens have no
login, and the server listens on 127.0.0.1 unless `--host` says otherwise.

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

## Before, after, again

The screens are at http://localhost:8100/_testtrack: the records and their history, what changed since a snapshot, the
calls with their bodies, the faults. The same from the command line:

```
vendor/bin/testtrack seed loopline customers
vendor/bin/testtrack snapshot "before import"
bin/console app:import                              # your script
vendor/bin/testtrack diff "before import"           # --exit-code exits with 1 when something changed
vendor/bin/testtrack restore "before import"        # and run the script again
```

## In PHPUnit

`SimulatedApi` runs a definition inside the test, on a database in memory (it needs `symfony/http-client`):

```php
$crm = new SimulatedApi(new LooplineApi())->seed('customers');
$import = new ContactImport($crm->client());

$import->run();
$crm->snapshot();
$import->run();

self::assertTrue($crm->diff()->isEmpty(), $crm->diff()->describe());
```

`$crm->fail(Fault::LOST_ANSWER, on: 'POST /contacts')` makes the next creation fail for the client, although it is saved.
A call that is not simulated throws a `LogicException`.

## Developing

```
docker compose run --rm php composer install
docker compose run --rm php composer qa
```
