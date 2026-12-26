<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Command;

use OCA\MemoriesPowerTools\Service\LensfunDb;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class LensfunUpdate extends Command {
    public function __construct(private LensfunDb $lensfun) {
        parent::__construct();
    }

    protected function configure(): void {
        $this->setName('memories_power_tools:lensfun:update')
            ->setDescription('Download the Lensfun lens database from GitHub (names and focal / aperture ranges)')
            ->addOption('diagnose', null, \Symfony\Component\Console\Input\InputOption::VALUE_NONE, 'only show what each file contributes; stores nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        if ($input->getOption('diagnose')) {
            try {
                $d = $this->lensfun->diagnose();
            } catch (\Throwable $e) {
                $output->writeln('<error>' . $e->getMessage() . '</error>');
                return Command::FAILURE;
            }
            foreach ($d['files'] as $f) {
                $output->writeln(sprintf('%-28s xml %-3s <lens> elements %4d, usable %4d', $f['file'], $f['xml'] ? 'ok' : 'BAD', $f['elements'], $f['lenses']));
            }
            $output->writeln('usable lenses in total: ' . $d['lenses']);
            return Command::SUCCESS;
        }
        try {
            $n = $this->lensfun->update();
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $output->writeln('Lensfun: ' . $n . ' lenses stored.');
        return Command::SUCCESS;
    }
}
