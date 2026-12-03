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

## Without access to the real API, then with it

A definition written from a documentation repeats its mistakes, and yours. Say how each rule is known:

```php
$api->fact(Source::Documented, 'A new token revokes the previous one', 'https://docs.example.com/auth');
$api->fact(Source::Assumed, 'Two contacts may have the same email');
```

`vendor/bin/testtrack facts loopline` lists them, the assumed ones first: the questions to ask the partner.

Once there is an access, the same calls run on both sides and their answers are compared:

```php
$api->addScenario('create and read', static function (Calls $calls): void {
    $id = $calls->request('POST', 'contacts', ['json' => ['Email' => 'testtrack@example.com']])->value('id');
    $calls->after('DELETE', 'contacts/'.$id);       // once the scenario is over, even when it fails
    $calls->request('GET', 'contacts/'.$id);
});
```

```php
// testtrack.php
$testtrack->real('loopline', (string) getenv('LOOPLINE_URL'), ['auth_bearer' => (string) getenv('LOOPLINE_TOKEN')]);
```

```
vendor/bin/testtrack verify loopline                # exits with 1 when the answers differ
```

It compares the statuses, the content types, and the names and types of the fields, never their values. The scenarios
write to the real API: give it a sandbox or a test account. The command asks before it starts, unless `--yes`. It needs
`symfony/http-client`. The simulated side does not check credentials here, so a scenario says nothing about them.

## Developing

```
docker compose run --rm php composer install
docker compose run --rm php composer qa
```

## In the Switchyard back office

Optional, for development: with `sevj/switchyard-kit` 1.8, `Testtrack\Bridge\TesttrackBundle` shows the same screens as a
product of the suite, under `/switchyard/testtrack`. The simulated APIs stay in their own process; the bundle asks it for
the pages.

```php
// config/bundles.php: never "all", the bundle refuses the prod environment
Testtrack\Bridge\TesttrackBundle::class => ['dev' => true, 'test' => true],
```

```yaml
# config/packages/testtrack.yaml
when@dev:
    testtrack:
        url: 'http://testtrack:8100'

# config/routes/testtrack.yaml
when@dev:
    testtrack:
        resource: '@TesttrackBundle/routes.php'
```

Protect `/switchyard/testtrack` like the other products (`ROLE_TESTTRACK_VIEWER`), its assets being public. Changing the
data takes `ROLE_TESTTRACK_OPERATOR` or `ROLE_SWITCHYARD_ADMIN`.
