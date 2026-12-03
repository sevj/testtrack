<?php

declare(strict_types=1);

namespace Testtrack\Verify;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Testtrack\Api;
use Testtrack\Testing\SimulatedApi;

/**
 * Runs a scenario on both APIs, then compares each call's status, content type, and the names and types of the fields
 * answered. Never their values: ids and dates differ, and the report can be shared.
 */
final class Verifier
{
    public static function verify(Api $api, string $scenario, HttpClientInterface $real): Verification
    {
        $run = $api->scenario($scenario);
        [$simulated, $simulatedError] = self::run($run, new SimulatedApi($api->definition, checkCredentials: false)->client());
        [$actual, $actualError, $leftovers] = self::run($run, $real);

        $differences = [];
        foreach ($actual as $i => $exchange) {
            if (isset($simulated[$i])) {
                foreach (self::compare($simulated[$i], $exchange) as $difference) {
                    $differences[] = \sprintf('call %d, %s: %s', $i + 1, $exchange->request, $difference);
                }
            }
        }
        foreach (['simulated' => $simulatedError, 'real' => $actualError] as $side => $error) {
            if (null !== $error) {
                $differences[] = \sprintf('stopped on the %s API: %s', $side, $error);
            }
        }
        if (\count($simulated) !== \count($actual)) {
            $differences[] = \sprintf('%d calls on the simulated API, %d on the real one', \count($simulated), \count($actual));
        }

        return new Verification($scenario, \count($actual), $differences, $leftovers);
    }

    /**
     * @param \Closure(Calls): void $scenario
     *
     * @return array{list<Exchange>, ?string, list<string>}
     */
    private static function run(\Closure $scenario, HttpClientInterface $client): array
    {
        $calls = new Calls($client);
        $error = null;
        try {
            $scenario($calls);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return [$calls->exchanges, $error, $calls->cleanUp()];
    }

    /**
     * @return list<string>
     */
    private static function compare(Exchange $simulated, Exchange $real): array
    {
        if ($simulated->status !== $real->status) {
            // The bodies of a success and of an error have nothing to compare.
            return [\sprintf('the real API answers %d, the simulated one %d', $real->status, $simulated->status)];
        }

        $differences = [];
        if ($simulated->type !== $real->type) {
            $differences[] = \sprintf('the real content type is "%s", not "%s"', $real->type, $simulated->type);
        }
        $expected = $real->shape();
        $given = $simulated->shape();
        foreach (array_diff_key($expected, $given) as $field => $type) {
            $differences[] = \sprintf('"%s" (%s) is missing from the simulation', $field, $type);
        }
        foreach (array_diff_key($given, $expected) as $field => $type) {
            $differences[] = \sprintf('"%s" (%s) is only in the simulation', $field, $type);
        }
        foreach (array_intersect_key($expected, $given) as $field => $type) {
            if ($type !== $given[$field]) {
                $differences[] = \sprintf('"%s" is really %s, not %s', $field, $type, $given[$field]);
            }
        }

        return $differences;
    }
}
