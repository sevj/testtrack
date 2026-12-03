<?php

declare(strict_types=1);

namespace Testtrack\Command;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Testtrack\Fault\Fault;
use Testtrack\Storage\Database;
use Testtrack\Testtrack;

/**
 * @internal
 */
final readonly class Commands
{
    public function __construct(private string $autoload, private string $config, private string $directory)
    {
    }

    public function register(Application $application): void
    {
        $api = new InputArgument('api', InputArgument::REQUIRED, 'The API, as testtrack.php names it');

        $name = new InputArgument('name', InputArgument::REQUIRED, 'The name of the snapshot');
        $only = new InputOption('api', null, InputOption::VALUE_REQUIRED, 'Only this API');

        foreach ([
            new Command('serve')->setDescription('Answer the calls')
                ->addOption('host', null, InputOption::VALUE_REQUIRED, 'Address to listen on (0.0.0.0 in a container)', '127.0.0.1')
                ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Port', '8100')
                ->addOption('workers', null, InputOption::VALUE_REQUIRED, 'Calls answered at the same time', '8')
                ->setCode($this->serve(...)),
            new Command('show')->setDescription('Show the records')->setDefinition([$api, new InputArgument('resource', InputArgument::OPTIONAL)])->setCode($this->show(...)),
            new Command('calls')->setDescription('Show the last calls')->setDefinition([$api, new InputOption('limit', null, InputOption::VALUE_REQUIRED, '', '20')])->setCode($this->calls(...)),
            new Command('reset')->setDescription('Forget the records, the calls, the tokens and the faults')->setDefinition([$api])->setCode($this->reset(...)),
            new Command('seed')->setDescription('Load a named data set')->setDefinition([$api, new InputArgument('seed', InputArgument::REQUIRED)])->setCode($this->seed(...)),
            new Command('snapshot')->setDescription('Remember the records as they are now')->setDefinition([$name, $only])->setCode($this->snapshot(...)),
            new Command('diff')->setDescription('Show what changed since a snapshot')->setDefinition([$name, $only, new InputOption('exit-code', null, InputOption::VALUE_NONE, 'Exit with 1 when something changed')])->setCode($this->diff(...)),
            new Command('restore')->setDescription('Put the records back as a snapshot has them')->setDefinition([$name, $only])->setCode($this->restore(...)),
            new Command('fail')->setDescription('Make the next calls fail')->setDefinition([
                $api,
                new InputArgument('fault', InputArgument::OPTIONAL, 'A 4xx or 5xx status, or: '.implode(', ', Fault::KINDS)),
                new InputOption('times', null, InputOption::VALUE_REQUIRED, 'How many calls', '1'),
                new InputOption('on', null, InputOption::VALUE_REQUIRED, 'Only this route: "POST /contacts"'),
                new InputOption('seconds', null, InputOption::VALUE_REQUIRED, 'Delay of "slow", Retry-After of "rate-limited"', '5'),
                new InputOption('clear', null, InputOption::VALUE_NONE, 'Remove the faults that remain'),
            ])->setCode($this->fail(...)),
        ] as $command) {
            $application->addCommand($command);
        }
    }

    private function serve(InputInterface $input, OutputInterface $output): int
    {
        $testtrack = $this->testtrack();
        [$host, $port, $workers] = [self::text($input, 'host'), self::text($input, 'port'), self::text($input, 'workers')];

        foreach ($testtrack->names() as $name) {
            $testtrack->database($name);
            $output->writeln(\sprintf('<info>%s</info>  http://%s.localhost:%s  or  http://localhost:%s/%s', $name, $name, $port, $port, $name));
        }
        $output->writeln(\sprintf('screens  http://localhost:%s/_testtrack', $port));

        $process = new Process([new PhpExecutableFinder()->find() ?: 'php', '-S', $host.':'.$port, \dirname(__DIR__).'/server.php'], env: [
            'PHP_CLI_SERVER_WORKERS' => $workers,
            'TESTTRACK_AUTOLOAD' => $this->autoload,
            'TESTTRACK_CONFIG' => $this->config,
            'TESTTRACK_DIR' => $this->directory,
        ], timeout: null);

        return $process->run(static fn (string $type, string $data) => $output->write($data, options: OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_VERBOSE));
    }

    private function show(InputInterface $input, OutputInterface $output): int
    {
        $db = $this->testtrack()->database(self::text($input, 'api'));
        $resource = self::text($input, 'resource');

        foreach ('' === $resource ? array_keys($db->counts()) : [$resource] as $name) {
            $output->writeln('<comment>'.$name.'</comment>');
            foreach ($db->all($name) as $record) {
                $output->writeln(\sprintf('  %s  %s', $record->id, json_encode($record->fields, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)), OutputInterface::OUTPUT_RAW);
            }
        }

        return Command::SUCCESS;
    }

    private function calls(InputInterface $input, OutputInterface $output): int
    {
        $rows = [];
        foreach (array_reverse($this->testtrack()->database(self::text($input, 'api'))->calls((int) self::text($input, 'limit'))) as $call) {
            $rows[] = ['#'.$call['id'], $call['at'], $call['method'].' '.$call['path'], $call['status'] ?? '…', $call['changes'], $call['simulated'] ? $call['fault'] : 'NOT SIMULATED'];
        }
        new SymfonyStyle($input, $output)->table(['call', 'at', 'request', 'status', 'changes', 'fault'], $rows);

        return Command::SUCCESS;
    }

    private function reset(InputInterface $input, OutputInterface $output): int
    {
        $this->testtrack()->database(self::text($input, 'api'))->reset();

        return Command::SUCCESS;
    }

    private function seed(InputInterface $input, OutputInterface $output): int
    {
        $testtrack = $this->testtrack();
        $api = $testtrack->get(self::text($input, 'api'));
        $api->load(self::text($input, 'seed'), $testtrack->database($api->name));

        return Command::SUCCESS;
    }

    private function snapshot(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->databases($input) as $db) {
            $db->snapshot(self::text($input, 'name'));
        }

        return Command::SUCCESS;
    }

    private function diff(InputInterface $input, OutputInterface $output): int
    {
        $changed = false;
        foreach ($this->withSnapshot($input) as $api => $db) {
            $diff = $db->diff(self::text($input, 'name'));
            $changed = $changed || !$diff->isEmpty();
            $output->writeln(\sprintf('%s · since "%s" · %d calls · %d differences', $api, $diff->snapshot, $diff->calls, \count($diff->differences)), OutputInterface::OUTPUT_RAW);
            foreach ($diff->differences as $difference) {
                $output->writeln($difference->describe(), OutputInterface::OUTPUT_RAW);
            }
        }

        return $changed && $input->getOption('exit-code') ? Command::FAILURE : Command::SUCCESS;
    }

    private function restore(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->withSnapshot($input) as $db) {
            $db->restore(self::text($input, 'name'));
        }

        return Command::SUCCESS;
    }

    /**
     * @return array<string, Database>
     */
    private function databases(InputInterface $input): array
    {
        $testtrack = $this->testtrack();
        $only = self::text($input, 'api');
        $databases = [];
        foreach ('' === $only ? $testtrack->names() : [$only] as $name) {
            $databases[$name] = $testtrack->database($name);
        }

        return $databases;
    }

    /**
     * @return array<string, Database> the APIs that have the snapshot: one added since does not
     */
    private function withSnapshot(InputInterface $input): array
    {
        $name = self::text($input, 'name');
        $databases = array_filter($this->databases($input), static fn (Database $db): bool => isset($db->snapshots()[$name]));

        return [] !== $databases ? $databases : throw new \InvalidArgumentException(\sprintf('No snapshot "%s".', $name));
    }

    private function fail(InputInterface $input, OutputInterface $output): int
    {
        $testtrack = $this->testtrack();
        $api = $testtrack->get(self::text($input, 'api'));
        $db = $testtrack->database($api->name);

        if ($input->getOption('clear')) {
            $db->clearFaults();

            return Command::SUCCESS;
        }

        $on = self::text($input, 'on');
        $api->addFault($db, new Fault(self::text($input, 'fault'), (int) self::text($input, 'seconds')), (int) self::text($input, 'times'), '' === $on ? null : $on);

        return Command::SUCCESS;
    }

    private function testtrack(): Testtrack
    {
        return Testtrack::load($this->config, $this->directory);
    }

    private static function text(InputInterface $input, string $name): string
    {
        $value = $input->hasArgument($name) ? $input->getArgument($name) : $input->getOption($name);

        return \is_scalar($value) ? (string) $value : '';
    }
}
