<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Command;

use OCA\MemoriesPowerTools\Service\ExifIndexService;
use OCP\IUser;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class IndexExif extends Command {
    public function __construct(
        private ExifIndexService $index,
        private IUserManager $users,
    ) {
        parent::__construct();
    }

    protected function configure(): void {
        $this->setName('memories_power_tools:index')
            ->setDescription('Read lens names / 35mm values that Memories does not keep from the files (exiftool) into the optional EXIF index')
            ->addArgument('user', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'User ids (default: all users)')
            ->addOption('mode', 'm', InputOption::VALUE_REQUIRED, 'gaps = only photos where Memories has no lens name, all = every photo (also fills 35mm values)', 'gaps')
            ->addOption('scope', 's', InputOption::VALUE_REQUIRED, 'timeline = Memories folder(s), all = all files', 'timeline')
            ->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'maximum number of files read per user and run', '2000')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'also read again files whose row counts as up to date (e.g. after a larger exiftool update)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'only count what would be read');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $mode = $input->getOption('mode') === 'all' ? 'all' : 'gaps';
        $scope = $input->getOption('scope') === 'all' ? 'all' : 'timeline';
        $limit = max(1, (int)$input->getOption('limit'));
        $dry = (bool)$input->getOption('dry-run');
        $force = (bool)$input->getOption('force');

        $uids = array_values(array_filter((array)$input->getArgument('user'), 'is_string'));
        if ($uids === []) {
            $this->users->callForSeenUsers(static function (IUser $user) use (&$uids): void {
                $uids[] = $user->getUID();
            });
        }

        $failed = false;
        foreach ($uids as $uid) {
            try {
                $r = $this->index->indexUser($uid, $mode, $scope, $limit, $dry, $force);
            } catch (\Throwable $e) {
                $output->writeln('<error>' . $uid . ': ' . $e->getMessage() . '</error>');
                $failed = true;
                continue;
            }
            $output->writeln(sprintf(
                '%s: scanned %d, up to date %d, refresh %d, to read %d%s | read %d (data %d, none %d), failed %d, skipped: not local %d, no access %d',
                $uid, $r['scanned'], $r['up_to_date'], $r['refresh'], $r['candidates'],
                $dry ? ' (dry run)' : '',
                $r['processed'], $r['indexed'], $r['empty'], $r['failed'], $r['skipped_not_local'], $r['skipped_no_access'],
            ));
            if (!$dry && $r['candidates'] > $r['processed'] + $r['skipped_not_local'] + $r['skipped_no_access']) {
                $output->writeln('  more files are waiting: run the command again (limit ' . $limit . ' per run)');
            }
        }
        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
