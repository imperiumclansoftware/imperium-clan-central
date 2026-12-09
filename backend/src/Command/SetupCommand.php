<?php

declare(strict_types=1);

namespace App\Command;

use App\Access\Setup;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:setup', description: 'Crée ou met à jour les droits, rôles système, menus par défaut et réglages (idempotent).')]
final class SetupCommand extends Command
{
    public function __construct(
        private readonly Setup $setup,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->setup->run();
        (new SymfonyStyle($input, $output))->success('Droits, rôles, menus et réglages à jour.');

        return Command::SUCCESS;
    }
}
